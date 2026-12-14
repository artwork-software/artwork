<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Craft\Models\Craft;
use App\Settings\EventSettings;
use Artwork\Modules\Event\Models\Event as EventModel;
use Artwork\Modules\Event\Models\EventProperty;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\Event\Models\SeriesEvents;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Events\UpdateProjectComponentData;
use Artwork\Modules\Project\Models\Comment;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\DisclosureComponents;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectComponentValue;
use App\Settings\ShiftSettings;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\Project\Models\ProjectState;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Room\Services\RoomRequestNotificationService;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Shift\Models\ShiftQualification;
use Artwork\Modules\Shift\Models\ShiftsQualifications;
use Artwork\Modules\Shift\Notifications\ShiftNotification;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Vacation\Models\Vacation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AppProjectTest extends TestCase
{
    use CreatesUserShifts;

    protected function setUp(): void
    {
        parent::setUp();
        // Neutralize the real broadcaster but keep all other events intact.
        Event::fake([UpdateProjectComponentData::class]);
    }

    private function createTabWithComponent(
        string $type = 'TextField',
        array $componentAttributes = [],
    ): array {
        $tab = ProjectTab::factory()->create(['visible_for_all' => true]);
        $component = Component::create(array_merge([
            'name' => 'Field',
            'type' => $type,
            'data' => ['label' => 'Field'],
        ], $componentAttributes));
        ComponentInTab::create([
            'project_tab_id' => $tab->id,
            'component_id' => $component->id,
            'order' => 0,
        ]);

        return [$tab, $component];
    }

    #[Test]
    public function projectEndpointsRequireAuthentication(): void
    {
        $project = Project::factory()->create();
        [$tab, $component] = $this->createTabWithComponent();

        $this->getJson(route('app.v1.projects'))->assertUnauthorized();
        $this->getJson(route('app.v1.projects.show', $project))->assertUnauthorized();
        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))->assertUnauthorized();
        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $component]),
            ['data' => ['text' => 'x']],
        )->assertUnauthorized();
    }

    #[Test]
    public function aProjectNamesItsGroupAndAGroupItsProjectsTheUserMayOpen(): void
    {
        $user = User::factory()->create();
        $group = Project::factory()->create(['name' => 'Festival', 'is_group' => true]);
        $opening = Project::factory()->create(['name' => 'Eröffnung']);
        $dance = Project::factory()->create(['name' => 'Tanz']);
        $hidden = Project::factory()->create(['name' => 'Intern']);
        foreach ([$opening, $dance, $hidden] as $project) {
            $project->groups()->attach($group->id);
        }
        foreach ([$group, $opening, $dance] as $project) {
            $project->users()->attach($user->id);
        }
        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.show', $group))
            ->assertOk()
            ->assertJsonPath('project.groups', [])
            ->assertJsonPath('project.group_projects', [
                ['id' => $opening->id, 'name' => 'Eröffnung'],
                ['id' => $dance->id, 'name' => 'Tanz'],
            ]);
        $this->getJson(route('app.v1.projects.show', $dance))
            ->assertOk()
            ->assertJsonPath('project.groups', [['id' => $group->id, 'name' => 'Festival']])
            ->assertJsonPath('project.group_projects', []);
    }

    #[Test]
    public function projectListOnlyContainsProjectsTheUserIsAMemberOf(): void
    {
        $user = User::factory()->create();
        $memberProject = Project::factory()->create(['name' => 'Member project']);
        $memberProject->users()->attach($user->id);
        Project::factory()->create(['name' => 'Foreign project']);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects'))
            ->assertOk()
            ->assertJsonCount(1, 'projects')
            ->assertJsonPath('projects.0.id', $memberProject->id)
            ->assertJsonPath('projects.0.name', 'Member project')
            ->assertJsonPath('projects.0.team_count', 1);
    }

    #[Test]
    public function projectListContainsAllProjectsWithTheViewProjectsPermission(): void
    {
        Project::factory()->create(['name' => 'A project']);
        Project::factory()->create(['name' => 'B project']);

        $this->actingAsApiUserWith(PermissionEnum::PROJECT_VIEW->value);

        $this->getJson(route('app.v1.projects'))
            ->assertOk()
            ->assertJsonCount(2, 'projects')
            ->assertJsonPath('projects.0.name', 'A project')
            ->assertJsonPath('projects.1.name', 'B project');
    }

    #[Test]
    public function projectListIncludesTheState(): void
    {
        $user = User::factory()->create();
        $state = ProjectState::factory()->create(['name' => 'Running', 'color' => '#3E8E6D']);
        $project = Project::factory()->create(['state' => $state->id]);
        $project->users()->attach($user->id);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects'))
            ->assertOk()
            ->assertJsonPath('projects.0.state.name', 'Running')
            ->assertJsonPath('projects.0.state.color', '#3E8E6D');
    }

    #[Test]
    public function projectDetailIsForbiddenForNonMembers(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $this->getJson(route('app.v1.projects.show', Project::factory()->create()))
            ->assertForbidden();
    }

    #[Test]
    public function projectDetailContainsTeamAndOmitsWebOnlyTabs(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id, ['is_manager' => true]);

        [$customTab] = $this->createTabWithComponent();

        // A tab containing only a web-only component (the budget spreadsheet)
        // is omitted entirely — the strip shows only renderable tabs.
        $budgetTab = ProjectTab::factory()->create(['visible_for_all' => true]);
        $budgetComponent = Component::create(['name' => 'Budget', 'type' => 'BudgetTab', 'data' => []]);
        ComponentInTab::create([
            'project_tab_id' => $budgetTab->id,
            'component_id' => $budgetComponent->id,
            'order' => 0,
        ]);

        Passport::actingAs($user, ['app']);

        $response = $this->getJson(route('app.v1.projects.show', $project))->assertOk();

        $response->assertJsonPath('project.id', $project->id)
            ->assertJsonPath('project.team.0.id', $user->id)
            ->assertJsonPath('project.team.0.is_manager', true);
        // The suite runs on a seeded database — assert relative to it instead
        // of expecting an exact tab list.
        $tabIds = array_column($response->json('project.tabs'), 'id');
        $this->assertContains($customTab->id, $tabIds);
        $this->assertNotContains($budgetTab->id, $tabIds);
    }

    #[Test]
    public function tabPayloadContainsComponentsWithValuesAndWritability(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab, $component] = $this->createTabWithComponent();
        ProjectComponentValue::create([
            'project_id' => $project->id,
            'component_id' => $component->id,
            'data' => ['text' => 'Stored value'],
        ]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonPath('tab.id', $tab->id)
            ->assertJsonCount(1, 'components')
            ->assertJsonPath('components.0.component_id', $component->id)
            ->assertJsonPath('components.0.type', 'text-field')
            ->assertJsonPath('components.0.value.text', 'Stored value')
            ->assertJsonPath('components.0.is_writable', true);
    }

    #[Test]
    public function tabPayloadHidesComponentsTheUserMayNotSee(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab] = $this->createTabWithComponent('TextField', ['permission_type' => 'someSeeSomeEdit']);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonCount(0, 'components');
    }

    #[Test]
    public function writeProjectsPermissionDoesNotRevealComponentsRestrictedToListedViewers(): void
    {
        $project = Project::factory()->create();
        [$tab, $component] = $this->createTabWithComponent('TextField', ['permission_type' => 'someSeeSomeEdit']);
        $user = $this->actingAsApiUserWith(PermissionEnum::WRITE_PROJECTS->value);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonCount(0, 'components');

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $component]),
            ['data' => ['text' => 'x']],
        )->assertForbidden();

        $component->users()->attach($user->id, ['can_write' => false]);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonCount(1, 'components')
            ->assertJsonPath('components.0.is_writable', true);
    }

    #[Test]
    public function tabPayloadMarksAllSeeSomeEditComponentsReadOnlyForNonMembers(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab] = $this->createTabWithComponent('TextField', ['permission_type' => 'allSeeSomeEdit']);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonCount(1, 'components')
            ->assertJsonPath('components.0.is_writable', false);
    }

    #[Test]
    public function tabPayloadContainsDisclosureChildren(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab, $disclosure] = $this->createTabWithComponent('DisclosureComponent');
        $child = Component::create(['name' => 'Child', 'type' => 'Checkbox', 'data' => ['label' => 'Child']]);
        DisclosureComponents::create([
            'disclosure_id' => $disclosure->id,
            'component_id' => $child->id,
            'order' => 0,
        ]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonPath('components.0.type', 'disclosure')
            ->assertJsonPath('components.0.is_writable', false)
            ->assertJsonPath('components.0.children.0.component_id', $child->id)
            ->assertJsonPath('components.0.children.0.is_writable', true);
    }

    #[Test]
    public function tabInvisibleToTheUserIsForbidden(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab] = $this->createTabWithComponent();
        $tab->update(['visible_for_all' => false]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))->assertForbidden();
    }

    #[Test]
    public function componentValueCanBeUpdatedAndTextIsNormalized(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab, $component] = $this->createTabWithComponent();

        Passport::actingAs($user, ['app']);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $component]),
            ['data' => ['text' => "line one\nline two"]],
        )
            ->assertOk()
            ->assertJsonPath('component_id', $component->id);

        $value = ProjectComponentValue::query()
            ->where('project_id', $project->id)
            ->where('component_id', $component->id)
            ->first();
        $this->assertSame("line one\nline two", $value->data['text']);
        Event::assertDispatched(UpdateProjectComponentData::class);
    }

    #[Test]
    public function updatingKeepsASingleValueRowPerProjectAndComponent(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab, $component] = $this->createTabWithComponent('Checkbox');
        $existing = ProjectComponentValue::create([
            'project_id' => $project->id,
            'component_id' => $component->id,
            'data' => ['checked' => false],
        ]);

        Passport::actingAs($user, ['app']);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $component]),
            ['data' => ['checked' => true]],
        )
            ->assertOk()
            ->assertJsonPath('value.checked', true);

        $this->assertSame(1, ProjectComponentValue::query()->count());
        $this->assertTrue((bool) $existing->fresh()->data['checked']);
    }

    #[Test]
    public function multipleSelectionDropdownIsReadOnlyTextInTheAppAndCheckboxListsAreHidden(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab, $dropdown] = $this->createTabWithComponent('DropDown', [
            'data' => ['label' => 'Sparten', 'options' => [['value' => 'Tanz'], ['value' => 'Theater']], 'multiple' => true],
        ]);
        $checkboxList = Component::create([
            'name' => 'Liste',
            'type' => 'CheckboxList',
            'data' => ['label' => 'Liste', 'options' => [['value' => 'A']]],
        ]);
        ComponentInTab::create(['project_tab_id' => $tab->id, 'component_id' => $checkboxList->id, 'order' => 1]);
        ProjectComponentValue::create([
            'project_id' => $project->id,
            'component_id' => $dropdown->id,
            'data' => ['selected' => ['Tanz', 'Theater']],
        ]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonCount(1, 'components')
            ->assertJsonPath('components.0.type', 'dropdown')
            ->assertJsonPath('components.0.value.selected', 'Tanz, Theater')
            ->assertJsonPath('components.0.is_writable', false);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $dropdown]),
            ['data' => ['selected' => 'Tanz']],
        )->assertForbidden();
        $this->assertSame(
            ['Tanz', 'Theater'],
            ProjectComponentValue::query()->where('component_id', $dropdown->id)->first()->data['selected']
        );
    }

    #[Test]
    public function updateRejectsComponentsOfUnwritableTypes(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab, $component] = $this->createTabWithComponent('Title');

        Passport::actingAs($user, ['app']);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $component]),
            ['data' => ['title' => 'x']],
        )->assertForbidden();
    }

    #[Test]
    public function updateRejectsComponentsOutsideTheRequestedTab(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab] = $this->createTabWithComponent();
        [, $foreignComponent] = $this->createTabWithComponent();

        Passport::actingAs($user, ['app']);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $foreignComponent]),
            ['data' => ['text' => 'x']],
        )->assertNotFound();
    }

    #[Test]
    public function updateRejectsUsersWithoutComponentWritePermission(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab, $component] = $this->createTabWithComponent(
            'TextField',
            ['permission_type' => 'someSeeSomeEdit'],
        );
        $component->users()->attach($user->id, ['can_write' => false]);

        Passport::actingAs($user, ['app']);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $component]),
            ['data' => ['text' => 'x']],
        )->assertForbidden();
    }

    #[Test]
    public function updateAllowsComponentMembersWithWritePermission(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab, $component] = $this->createTabWithComponent(
            'TextField',
            ['permission_type' => 'someSeeSomeEdit'],
        );
        $component->users()->attach($user->id, ['can_write' => true]);

        Passport::actingAs($user, ['app']);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $component]),
            ['data' => ['text' => 'allowed']],
        )->assertOk();
    }

    #[Test]
    public function updateCanWriteDisclosureChildValues(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab, $disclosure] = $this->createTabWithComponent('DisclosureComponent');
        $child = Component::create(['name' => 'Child', 'type' => 'Checkbox', 'data' => ['label' => 'Child']]);
        DisclosureComponents::create([
            'disclosure_id' => $disclosure->id,
            'component_id' => $child->id,
            'order' => 0,
        ]);

        Passport::actingAs($user, ['app']);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $child]),
            ['data' => ['checked' => true]],
        )->assertOk();
    }

    #[Test]
    public function updateRejectsChildrenOfFoldersTheUserMayNotSee(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id, ['can_write' => true]);
        [$tab, $folder] = $this->createTabWithComponent('DisclosureComponent', [
            'permission_type' => 'someSeeSomeEdit',
        ]);
        $child = Component::create(['name' => 'Child', 'type' => 'Checkbox', 'data' => ['label' => 'Child']]);
        DisclosureComponents::create([
            'disclosure_id' => $folder->id,
            'component_id' => $child->id,
            'order' => 0,
        ]);

        Passport::actingAs($user, ['app']);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $child]),
            ['data' => ['checked' => true]],
        )->assertNotFound();
        $this->assertSame(0, ProjectComponentValue::query()->where('component_id', $child->id)->count());

        $folder->users()->attach($user->id, ['can_write' => false]);

        $this->patchJson(
            route('app.v1.projects.component.update', [$project, $tab, $child]),
            ['data' => ['checked' => true]],
        )->assertOk();
    }

    #[Test]
    public function calendarTabComponentContainsTheProjectsEvents(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab] = $this->createTabWithComponent('CalendarTab');
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'start_time' => now()->setTime(10, 0),
            'end_time' => now()->setTime(12, 0),
            'is_planning' => false,
        ]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonPath('components.0.type', 'calendar')
            ->assertJsonPath('components.0.is_writable', false)
            ->assertJsonPath('components.0.value.days.0.date', now()->toDateString())
            ->assertJsonPath('components.0.value.days.0.events.0.id', $event->id);
    }

    #[Test]
    public function bulkBodyScheduleComponentContainsEventsAndNormalizesEmptyData(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        // Real instances store system components with data = [] — the app
        // contract requires data to be an object or null, never a JSON array.
        [$tab] = $this->createTabWithComponent('BulkBody', ['data' => []]);
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'start_time' => now()->setTime(10, 0),
            'end_time' => now()->setTime(12, 0),
            'is_planning' => false,
        ]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonPath('components.0.type', 'calendar')
            ->assertJsonPath('components.0.data', null)
            ->assertJsonPath('components.0.value.days.0.events.0.id', $event->id);
    }

    #[Test]
    public function shiftTabComponentContainsTheProjectsShiftsWithStaffing(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab] = $this->createTabWithComponent('ShiftTab');
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonPath('components.0.value.days.0.date', now()->toDateString())
            ->assertJsonPath('components.0.value.days.0.shifts.0.id', $shift->id)
            ->assertJsonPath('components.0.value.days.0.shifts.0.assigned_count', 1)
            ->assertJsonPath('components.0.value.days.0.shifts.0.workers.0.name', $user->full_name)
            ->assertJsonPath('components.0.value.days.0.shifts.0.workers.0.type', 'user');
    }

    #[Test]
    public function checklistTabHidesForeignPrivateChecklists(): void
    {
        // A viewer with the global permission but no project membership sees
        // public checklists, never someone else's private ones.
        $owner = User::factory()->create();
        $project = Project::factory()->create();
        [$tab] = $this->createTabWithComponent('ChecklistComponent');
        Checklist::factory()->create([
            'project_id' => $project->id,
            'user_id' => $owner->id,
            'name' => 'Public list',
            'private' => false,
        ]);
        Checklist::factory()->create([
            'project_id' => $project->id,
            'user_id' => $owner->id,
            'name' => 'Private list',
            'private' => true,
        ]);

        $this->actingAsApiUserWith(PermissionEnum::PROJECT_VIEW->value);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonCount(1, 'components.0.value.checklists')
            ->assertJsonPath('components.0.value.checklists.0.name', 'Public list');
    }

    #[Test]
    public function checklistTabHidesForeignPrivateChecklistsFromTheProjectTeam(): void
    {
        $owner = User::factory()->create();
        $teamMember = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($teamMember->id);
        [$tab] = $this->createTabWithComponent('ChecklistComponent');
        Checklist::factory()->create([
            'project_id' => $project->id,
            'user_id' => $owner->id,
            'name' => 'Private list',
            'private' => true,
        ]);

        Passport::actingAs($teamMember, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonCount(0, 'components.0.value.checklists');
    }

    #[Test]
    public function commentTabComponentContainsProjectCommentsNewestFirst(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab] = $this->createTabWithComponent('CommentTab');
        Comment::create(['project_id' => $project->id, 'user_id' => $user->id, 'text' => 'First']);
        Comment::create(['project_id' => $project->id, 'user_id' => $user->id, 'text' => 'Second']);

        Passport::actingAs($user, ['app']);

        $response = $this->getJson(route('app.v1.projects.tab', [$project, $tab]))->assertOk();

        $this->assertSame(
            ['Second', 'First'],
            array_column($response->json('components.0.value.comments'), 'text'),
        );
        $this->assertSame($user->full_name, $response->json('components.0.value.comments.0.author'));
    }

    #[Test]
    public function eventsCanBeCreatedWithTheProperPermission(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
        $project->users()->attach($user->id);

        $this->postJson(route('app.v1.projects.events.store', $project), [
            'name' => 'Bauprobe',
            'start' => now()->setTime(10, 0)->toIso8601String(),
            'end' => now()->setTime(12, 0)->toIso8601String(),
            'all_day' => false,
            'room_id' => null,
            'event_type_id' => EventModel::factory()->create()->event_type_id,
        ])
            ->assertCreated()
            ->assertJsonPath('event.name', 'Bauprobe')
            ->assertJsonPath('event.can_edit', true);

        $this->assertSame(1, $project->events()->where('eventName', 'Bauprobe')->count());
    }

    #[Test]
    public function eventCreationIsForbiddenWithoutEventPermissions(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);

        Passport::actingAs($user, ['app']);

        $this->postJson(route('app.v1.projects.events.store', $project), [
            'name' => 'Bauprobe',
            'start' => now()->toIso8601String(),
            'end' => now()->addHour()->toIso8601String(),
            'all_day' => false,
            'event_type_id' => EventModel::factory()->create()->event_type_id,
        ])->assertForbidden();
    }

    #[Test]
    public function eventsWithoutRoomNeedTheRightToBookWithoutRoom(): void
    {
        $project = Project::factory()->create();
        // Anfragerecht erlaubt das Anlegen (EventPolicy::create), aber keinen Termin ohne Raum
        $user = $this->actingAsApiUserWith(PermissionEnum::EVENT_REQUEST->value);
        $project->users()->attach($user->id);

        $this->postJson(route('app.v1.projects.events.store', $project), [
            'name' => 'Bauprobe',
            'start' => now()->setTime(10, 0)->toIso8601String(),
            'end' => now()->setTime(12, 0)->toIso8601String(),
            'all_day' => false,
            'room_id' => null,
            'event_type_id' => EventModel::factory()->create()->event_type_id,
        ])->assertForbidden();

        $this->assertSame(0, $project->events()->where('eventName', 'Bauprobe')->count());
    }

    #[Test]
    public function roomChangeWithoutDirectBookingRightBecomesARoomRequest(): void
    {
        // Anfragerecht im Zielraum nötig, wie beim Anlegen dort (Sicherheits-Scan 12/2026, F88)
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionEnum::EVENT_REQUEST->value);
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $oldRoom = Room::factory()->create(['everyone_can_book' => false]);
        $newRoom = Room::factory()->create(['everyone_can_book' => false]);
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'room_id' => $oldRoom->id,
            'occupancy_option' => false,
            'accepted' => true,
            'is_planning' => false,
        ]);
        $this->mock(RoomRequestNotificationService::class)
            ->shouldReceive('notifyRoomAdmins')
            ->once()
            ->withArgs(fn (EventModel $notified): bool => $notified->room?->id === $newRoom->id);

        Passport::actingAs($user, ['app']);

        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            'name' => 'Umzug',
            'start' => now()->setTime(14, 0)->toIso8601String(),
            'end' => now()->setTime(16, 0)->toIso8601String(),
            'all_day' => false,
            'room_id' => $newRoom->id,
            'event_type_id' => $event->event_type_id,
        ])->assertOk();

        $event->refresh();
        $this->assertSame($newRoom->id, $event->room_id);
        $this->assertTrue((bool) $event->occupancy_option);
        $this->assertFalse((bool) $event->accepted);
    }

    #[Test]
    public function roomChangeWithDirectBookingRightStaysABooking(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $newRoom = Room::factory()->create(['everyone_can_book' => false]);
        $newRoom->users()->attach($user->id, ['is_admin' => true]);
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'room_id' => Room::factory()->create()->id,
            'occupancy_option' => false,
            'accepted' => true,
            'is_planning' => false,
        ]);
        $this->mock(RoomRequestNotificationService::class)->shouldNotReceive('notifyRoomAdmins');

        Passport::actingAs($user, ['app']);

        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            'name' => 'Umzug',
            'start' => now()->setTime(14, 0)->toIso8601String(),
            'end' => now()->setTime(16, 0)->toIso8601String(),
            'all_day' => false,
            'room_id' => $newRoom->id,
            'event_type_id' => $event->event_type_id,
        ])->assertOk();

        $event->refresh();
        $this->assertSame($newRoom->id, $event->room_id);
        $this->assertFalse((bool) $event->occupancy_option);
    }

    #[Test]
    public function anUpdateWithoutRoomKeepsTheRoom(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $room = Room::factory()->create();
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'room_id' => $room->id,
        ]);

        Passport::actingAs($user, ['app']);

        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            'name' => 'Umbenannt',
            'start' => $event->start_time->toIso8601String(),
            'end' => $event->end_time->toIso8601String(),
            'all_day' => (bool) $event->allDay,
            'event_type_id' => $event->event_type_id,
        ])->assertOk()->assertJsonPath('event.room.id', $room->id);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function utcTimesAcrossDaylightSaving(): array
    {
        return [
            'winter time' => ['2026-12-07T18:30:00Z', '2026-12-07 19:30:00'],
            'summer time' => ['2026-07-07T18:30:00Z', '2026-07-07 20:30:00'],
        ];
    }

    #[Test]
    #[DataProvider('utcTimesAcrossDaylightSaving')]
    public function eventTimesSentInUtcAreStoredOnTheVenueClock(string $utc, string $venueClock): void
    {
        $this->assertSame('Europe/Berlin', config('app.timezone'));
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
        $project->users()->attach($user->id);
        $event = EventModel::factory()->create(['project_id' => $project->id, 'user_id' => $user->id]);
        $end = Carbon::parse($utc)->addHours(2)->toIso8601ZuluString();
        $body = [
            'name' => 'Vorstellung',
            'start' => $utc,
            'end' => $end,
            'all_day' => false,
            'room_id' => null,
            'event_type_id' => $event->event_type_id,
        ];

        $created = $this->postJson(route('app.v1.projects.events.store', $project), $body)->assertCreated();
        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), $body)->assertOk();

        foreach ([$created->json('event.id'), $event->id] as $id) {
            $this->assertSame(
                $venueClock,
                DB::table('events')->where('id', $id)->value('start_time'),
            );
        }
    }

    #[Test]
    public function eventEditorShowsAndEditsTheFieldsOfTheWebDialog(): void
    {
        app(EventSettings::class)->enable_status = true;
        app(EventSettings::class)->enable_admission = true;
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
        $project->users()->attach($user->id);
        $confirmed = EventStatus::factory()->create(['name' => 'Bestätigt']);
        $premiere = EventProperty::factory()->create(['name' => 'Premiere']);
        $broadcast = EventProperty::factory()->create(['name' => 'Übertragung']);
        $series = SeriesEvents::factory()->create([
            'frequency_id' => SeriesEvents::FREQUENCY_WEEKLY,
            'weekdays' => [1, 4],
            'end_date' => now()->addMonths(2)->toDateString(),
        ]);
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'is_series' => true,
            'series_id' => $series->id,
            'description' => 'Pause ca. 20:45',
        ]);

        $shown = $this->getJson(route('app.v1.projects.events.show', [$project, $event]))
            ->assertOk()
            ->assertJsonPath('event.project', ['id' => $project->id, 'name' => $project->name])
            ->assertJsonPath('details.description', 'Pause ca. 20:45')
            ->assertJsonPath('details.series.frequency', 'weekly')
            ->assertJsonPath('details.series.weekdays', [1, 4])
            ->assertJsonPath('details.ticket_sales', null)
            ->assertJsonPath('status_enabled', true)
            ->assertJsonPath('admission_enabled', true);
        $this->assertContains($confirmed->id, array_column($shown->json('event_statuses'), 'id'));
        $this->assertContains($premiere->id, array_column($shown->json('event_properties'), 'id'));

        $body = [
            'name' => 'Premiere',
            'start' => $event->start_time->toIso8601String(),
            'end' => $event->end_time->toIso8601String(),
            'all_day' => false,
            'room_id' => $event->room_id,
            'event_type_id' => $event->event_type_id,
        ];
        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            ...$body,
            'admission_time' => '19:00',
            'event_status_id' => $confirmed->id,
            'event_property_ids' => [$premiere->id, $broadcast->id],
        ])
            ->assertOk()
            ->assertJsonPath('details.admission_time', '19:00')
            ->assertJsonPath('details.status.id', $confirmed->id)
            ->assertJsonCount(2, 'details.properties')
            // Not sent, so kept — like the web's partial update
            ->assertJsonPath('details.description', 'Pause ca. 20:45');

        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            ...$body,
            'description' => null,
            'event_property_ids' => [$broadcast->id],
        ])->assertOk();

        $event->refresh();
        $this->assertNull($event->description);
        $this->assertSame('19:00:00', $event->admission_time);
        $this->assertSame([$broadcast->id], $event->eventProperties()->pluck('event_properties.id')->all());
        // Untouched time and room: still a regular date of its series
        $this->assertFalse($event->is_series_exception);
    }

    #[Test]
    public function statusAndAdmissionAreOnlyEditableWhereTheInstanceShowsThem(): void
    {
        app(EventSettings::class)->enable_status = false;
        app(EventSettings::class)->enable_admission = false;
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
        $project->users()->attach($user->id);
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'admission_time' => '18:30',
        ]);

        $this->getJson(route('app.v1.projects.events.show', [$project, $event]))
            ->assertOk()
            ->assertJsonPath('details.admission_time', null);

        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            'name' => 'X',
            'start' => now()->toIso8601String(),
            'end' => now()->addHour()->toIso8601String(),
            'all_day' => false,
            'event_type_id' => $event->event_type_id,
            'admission_time' => '19:00',
            'event_status_id' => EventStatus::factory()->create()->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['admission_time', 'event_status_id']);
    }

    #[Test]
    public function eventTypesWithAnIndividualNameRequireOne(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
        $project->users()->attach($user->id);
        $type = EventType::factory()->create(['individual_name' => true]);

        $this->postJson(route('app.v1.projects.events.store', $project), [
            'name' => null,
            'start' => now()->toIso8601String(),
            'end' => now()->addHour()->toIso8601String(),
            'all_day' => false,
            'room_id' => null,
            'event_type_id' => $type->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    #[Test]
    public function eventsCanBeMovedToAnotherProjectTheUserCanView(): void
    {
        $project = Project::factory()->create();
        $target = Project::factory()->create();
        $hidden = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
        $project->users()->attach($user->id);
        $target->users()->attach($user->id);
        $event = EventModel::factory()->create(['project_id' => $project->id, 'user_id' => $user->id]);
        $body = [
            'name' => 'Probe',
            'start' => now()->toIso8601String(),
            'end' => now()->addHour()->toIso8601String(),
            'all_day' => false,
            'room_id' => null,
            'event_type_id' => $event->event_type_id,
        ];

        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            ...$body,
            'project_id' => $hidden->id,
        ])->assertForbidden();
        $this->assertSame($project->id, $event->fresh()->project_id);

        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            ...$body,
            'project_id' => $target->id,
        ])->assertOk()->assertJsonPath('event.project.id', $target->id);
        $this->assertSame($target->id, $event->fresh()->project_id);

        $this->postJson(route('app.v1.projects.events.store', $target), [...$body, 'project_id' => $project->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_id');
    }

    #[Test]
    public function aSeriesDateMovedOnItsOwnBecomesASeriesException(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
        $project->users()->attach($user->id);
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'is_series' => true,
            'series_id' => SeriesEvents::factory()->create()->id,
        ]);

        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            'name' => 'Probe',
            'start' => $event->start_time->copy()->addHour()->toIso8601String(),
            'end' => $event->end_time->copy()->addHour()->toIso8601String(),
            'all_day' => false,
            'room_id' => $event->room_id,
            'event_type_id' => $event->event_type_id,
        ])->assertOk();

        $this->assertTrue($event->fresh()->is_series_exception);
    }

    #[Test]
    public function eventCreatorsCanUpdateTheirEvent(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
        ]);

        Passport::actingAs($user, ['app']);

        $this->patchJson(route('app.v1.projects.events.update', [$project, $event]), [
            'name' => 'Umbenannt',
            'start' => now()->setTime(14, 0)->toIso8601String(),
            'end' => now()->setTime(16, 0)->toIso8601String(),
            'all_day' => false,
            'room_id' => null,
            'event_type_id' => $event->event_type_id,
        ])
            ->assertOk()
            ->assertJsonPath('event.name', 'Umbenannt');

        $this->assertSame('Umbenannt', $event->fresh()->eventName);
    }

    #[Test]
    public function eventUpdateRejectsEventsOfOtherProjects(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $foreignEvent = EventModel::factory()->create(['user_id' => $user->id]);

        Passport::actingAs($user, ['app']);

        $this->patchJson(route('app.v1.projects.events.update', [$project, $foreignEvent]), [
            'name' => 'X',
            'start' => now()->toIso8601String(),
            'end' => now()->addHour()->toIso8601String(),
            'all_day' => false,
            'event_type_id' => $foreignEvent->event_type_id,
        ])->assertNotFound();
    }

    #[Test]
    public function shiftsCanBeUpdatedByShiftPlanners(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);

        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shift]), [
            'day' => now()->toDateString(),
            'start' => '16:00',
            'end' => '22:00',
            'break_minutes' => 45,
            'description' => 'Treffpunkt Bühneneingang',
            'craft_id' => $shift->craft_id,
            'qualifications' => [],
        ])
            ->assertOk()
            ->assertJsonPath('shift.start', '16:00')
            ->assertJsonPath('shift.break_minutes', 45);

        $this->assertSame('16:00', $shift->fresh()->start);
    }

    #[Test]
    public function shiftPlannersCanCreateAShiftWithItsRequirements(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $craft = Craft::factory()->create();
        $qualification = ShiftQualification::factory()->create();
        $craft->qualifications()->attach($qualification->id);

        $response = $this->postJson(route('app.v1.projects.shifts.store', $project), [
            'day' => now()->toDateString(),
            'start' => '22:00',
            // Ends after midnight — end_date must roll over to the next day.
            'end' => '02:00',
            'break_minutes' => 30,
            'description' => 'Nachtschicht',
            'craft_id' => $craft->id,
            'room_id' => Room::factory()->create()->id,
            'qualifications' => [
                ['shift_qualification_id' => $qualification->id, 'value' => 2],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('shift.date', now()->toDateString())
            ->assertJsonPath('shift.end_date', now()->addDay()->toDateString())
            ->assertJsonPath('shift.required_count', 2)
            ->assertJsonPath('shift.qualifications.0.required', 2);

        $this->assertSame(1, $project->shifts()->count());
        $this->assertSame('Nachtschicht', $response->json('shift.description'));
    }

    #[Test]
    public function shiftUpdateChangesDateCraftAndRequirements(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);
        $craft = Craft::factory()->create();
        $qualification = $shift->users->first()->pivot->shift_qualification_id;
        ShiftsQualifications::create([
            'shift_id' => $shift->id,
            'shift_qualification_id' => $qualification,
            'value' => 1,
        ]);
        $newDay = now()->addWeek()->toDateString();

        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shift]), [
            'day' => $newDay,
            'start' => '09:00',
            'end' => '17:00',
            'break_minutes' => 60,
            'description' => null,
            'craft_id' => $craft->id,
            'room_id' => null,
            'qualifications' => [
                ['shift_qualification_id' => $qualification, 'value' => 3],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('shift.date', $newDay)
            ->assertJsonPath('shift.start', '09:00')
            ->assertJsonPath('shift.craft.id', $craft->id)
            ->assertJsonPath('shift.qualifications.0.required', 3);
    }

    #[Test]
    public function requirementsBelowTheBookedPeopleAreClampedToTheBookedCount(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);
        $qualification = $shift->users->first()->pivot->shift_qualification_id;
        ShiftsQualifications::create([
            'shift_id' => $shift->id,
            'shift_qualification_id' => $qualification,
            'value' => 1,
        ]);

        // Same rule as the web: the requirement never drops below the people
        // already booked — the request succeeds and the value is clamped.
        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shift]), [
            'day' => now()->toDateString(),
            'start' => '18:00',
            'end' => '23:00',
            'break_minutes' => 30,
            'craft_id' => $shift->craft_id,
            'qualifications' => [
                ['shift_qualification_id' => $qualification, 'value' => 0],
            ],
        ])->assertOk();

        $this->assertSame(1, $shift->shiftsQualifications()->count());
        $this->assertSame(
            1,
            (int) $shift->shiftsQualifications()->where('shift_qualification_id', $qualification)->value('value'),
        );
    }

    #[Test]
    public function deletingAShiftCascadesItsAssignments(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);

        // Same behaviour as the web delete path: assignments are removed with
        // the shift instead of blocking the deletion.
        $this->deleteJson(route('app.v1.projects.shifts.destroy', [$project, $shift]))
            ->assertNoContent();

        $this->assertSame(0, $project->shifts()->count());
        $this->assertSame(0, $shift->users()->count());
    }

    #[Test]
    public function shiftsWithoutEventNeedARoomLikeInTheWeb(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $payload = [
            'day' => now()->toDateString(),
            'start' => '10:00',
            'end' => '16:00',
            'break_minutes' => 30,
            'craft_id' => Craft::factory()->create()->id,
            'room_id' => null,
            'qualifications' => [],
        ];

        $this->postJson(route('app.v1.projects.shifts.store', $project), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('room_id');
        $this->assertSame(0, $project->shifts()->count());

        $room = Room::factory()->create();
        $shiftId = $this->postJson(
            route('app.v1.projects.shifts.store', $project),
            [...$payload, 'room_id' => $room->id],
        )->assertCreated()->json('shift.id');

        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shiftId]), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('room_id');
        $this->assertSame($room->id, Shift::query()->find($shiftId)->room_id);

        // Schichten am Termin hängen am Raum des Termins — dort bleibt der Raum optional
        $eventShift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);
        $this->patchJson(
            route('app.v1.projects.shifts.update', [$project, $eventShift]),
            [...$payload, 'craft_id' => $eventShift->craft_id],
        )->assertOk();
    }

    #[Test]
    public function shiftMutationsAreLimitedToCraftsTheUserMayPlan(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $foreignCraft = Craft::factory()->create(['assignable_by_all' => false]);
        $ownCraft = Craft::factory()->create(['assignable_by_all' => false]);
        $ownCraft->craftShiftPlaner()->attach($user->id);
        $qualification = ShiftQualification::factory()->create();
        $foreignShift = $this->createShiftForUser($user, now(), [
            'project_id' => $project->id,
            'craft_id' => $foreignCraft->id,
        ]);
        ShiftsQualifications::create([
            'shift_id' => $foreignShift->id,
            'shift_qualification_id' => $qualification->id,
            'value' => 2,
        ]);
        $ownShift = $this->createShiftForUser($user, now(), [
            'project_id' => $project->id,
            'craft_id' => $ownCraft->id,
        ]);
        $payload = [
            'day' => now()->toDateString(),
            'start' => '10:00',
            'end' => '16:00',
            'break_minutes' => 30,
            'room_id' => Room::factory()->create()->id,
            'qualifications' => [],
        ];
        $colleague = User::factory()->create();
        $workerPayload = ['worker_id' => $colleague->id, 'worker_type' => 'user'];

        $this->postJson(route('app.v1.projects.shifts.store', $project), [
            ...$payload,
            'craft_id' => $foreignCraft->id,
        ])->assertForbidden()->assertJsonValidationErrors('craft_id');
        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $foreignShift]), [
            ...$payload,
            'craft_id' => $foreignCraft->id,
        ])->assertForbidden();
        $this->postJson(route('app.v1.projects.shifts.workers.store', [$project, $foreignShift]), [
            ...$workerPayload,
            'shift_qualification_id' => $qualification->id,
        ])->assertForbidden();
        $this->deleteJson(
            route('app.v1.projects.shifts.workers.destroy', [$project, $foreignShift]),
            ['worker_id' => $user->id, 'worker_type' => 'user'],
        )->assertForbidden();
        $this->deleteJson(route('app.v1.projects.shifts.destroy', [$project, $foreignShift]))->assertForbidden();

        // Gewerkwechsel: altes UND neues Gewerk müssen planbar sein
        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $foreignShift]), [
            ...$payload,
            'craft_id' => $ownCraft->id,
        ])->assertForbidden();
        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $ownShift]), [
            ...$payload,
            'craft_id' => $foreignCraft->id,
        ])->assertForbidden();

        $this->assertNotNull($foreignShift->fresh());
        $this->assertSame($foreignCraft->id, $foreignShift->fresh()->craft_id);
        $this->assertSame($ownCraft->id, $ownShift->fresh()->craft_id);
        $this->assertSame(1, $foreignShift->users()->count());
        $this->assertSame(1, $project->shifts()->where('craft_id', $foreignCraft->id)->count());

        // Im eigenen Gewerk ist alles erlaubt
        $this->postJson(route('app.v1.projects.shifts.store', $project), [
            ...$payload,
            'craft_id' => $ownCraft->id,
        ])->assertCreated();
        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $ownShift]), [
            ...$payload,
            'craft_id' => $ownCraft->id,
        ])->assertOk();
        $this->deleteJson(route('app.v1.projects.shifts.destroy', [$project, $ownShift]))->assertNoContent();
    }

    #[Test]
    public function shiftUpdateRunsTheWebFollowUpsForCommittedShifts(): void
    {
        Notification::fake();
        $project = Project::factory()->create();
        $planner = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($planner->id);
        $worker = User::factory()->create();
        // createShiftForUser legt festgeschriebene Schichten an
        $shift = $this->createShiftForUser($worker, now(), ['project_id' => $project->id]);
        $craftPlanner = User::factory()->create();
        $shift->craft->craftShiftPlaner()->attach($craftPlanner->id);
        $payload = [
            'day' => now()->toDateString(),
            'start' => '12:00',
            'end' => '16:00',
            'break_minutes' => 0,
            'craft_id' => $shift->craft_id,
            'qualifications' => [],
        ];

        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shift]), $payload)->assertOk();

        Notification::assertSentTo($worker, ShiftNotification::class);
        Notification::assertSentTo($craftPlanner, ShiftNotification::class);
        $this->assertSame(1, $shift->fresh()->users()->count());

        // Gewerkwechsel entfernt die Besetzung (wie im Web), die Antwort zeigt den neuen Stand
        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shift]), [
            ...$payload,
            'craft_id' => Craft::factory()->create()->id,
        ])
            ->assertOk()
            ->assertJsonPath('shift.assigned_count', 0);
        $this->assertSame(0, $shift->fresh()->users()->count());
    }

    #[Test]
    public function shiftCreationIsForbiddenWithoutThePlannerPermission(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);

        Passport::actingAs($user, ['app']);

        $this->postJson(route('app.v1.projects.shifts.store', $project), [
            'day' => now()->toDateString(),
            'start' => '10:00',
            'end' => '16:00',
            'break_minutes' => 30,
            'craft_id' => Craft::factory()->create()->id,
            'room_id' => Room::factory()->create()->id,
            'qualifications' => [],
        ])->assertForbidden();
    }

    #[Test]
    public function shiftUpdateIsForbiddenWithoutThePlannerPermission(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);

        Passport::actingAs($user, ['app']);

        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shift]), [
            'day' => now()->toDateString(),
            'start' => '16:00',
            'end' => '22:00',
            'break_minutes' => 45,
            'craft_id' => $shift->craft_id,
            'qualifications' => [],
        ])->assertForbidden();
    }

    #[Test]
    public function projectMembersCanAddAndTickChecklistTasks(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $checklist = Checklist::factory()->create([
            'project_id' => $project->id,
            'private' => false,
        ]);

        Passport::actingAs($user, ['app']);

        $response = $this->postJson(
            route('app.v1.projects.tasks.store', [$project, $checklist]),
            ['name' => 'Materialliste prüfen', 'deadline' => now()->addDays(3)->toIso8601String()],
        )
            ->assertCreated()
            ->assertJsonPath('task.name', 'Materialliste prüfen')
            ->assertJsonPath('task.done', false);

        $taskId = $response->json('task.id');
        $this->patchJson(route('app.v1.projects.tasks.toggle-done', [$project, $taskId]))
            ->assertOk()
            ->assertJsonPath('task.done', true);
    }

    #[Test]
    public function nonMembersCannotAddChecklistTasks(): void
    {
        $project = Project::factory()->create();
        $checklist = Checklist::factory()->create(['project_id' => $project->id, 'private' => false]);

        // Global view permission, but no project/checklist involvement.
        $this->actingAsApiUserWith(PermissionEnum::PROJECT_VIEW->value);

        $this->postJson(
            route('app.v1.projects.tasks.store', [$project, $checklist]),
            ['name' => 'X'],
        )->assertForbidden();
    }

    #[Test]
    public function shiftPlannersCanAssignAndRemoveWorkers(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);
        $colleague = User::factory()->create();
        $qualification = \Artwork\Modules\Shift\Models\ShiftQualification::factory()->create();
        ShiftsQualifications::create([
            'shift_id' => $shift->id,
            'shift_qualification_id' => $qualification->id,
            'value' => 2,
        ]);

        $this->postJson(route('app.v1.projects.shifts.workers.store', [$project, $shift]), [
            'worker_id' => $colleague->id,
            'worker_type' => 'user',
            'shift_qualification_id' => $qualification->id,
        ])
            ->assertCreated()
            ->assertJsonPath('shift.assigned_count', 2);

        $this->deleteJson(route('app.v1.projects.shifts.workers.destroy', [$project, $shift]), [
            'worker_id' => $colleague->id,
            'worker_type' => 'user',
        ])
            ->assertOk()
            ->assertJsonPath('shift.assigned_count', 1);
    }

    #[Test]
    public function assigningToAFullFunctionRequiresExplicitOverbookingConfirmation(): void
    {
        app(ShiftSettings::class)->allow_shift_overbooking = true;
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        // One slot, already filled by the shift's own worker.
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);
        $qualification = $shift->users->first()->pivot->shift_qualification_id;
        ShiftsQualifications::create([
            'shift_id' => $shift->id,
            'shift_qualification_id' => $qualification,
            'value' => 1,
        ]);
        $colleague = User::factory()->create();
        $payload = [
            'worker_id' => $colleague->id,
            'worker_type' => 'user',
            'shift_qualification_id' => $qualification,
        ];

        // Unconfirmed → 409, and nothing is booked (no silent requirement bump).
        $this->postJson(route('app.v1.projects.shifts.workers.store', [$project, $shift]), $payload)
            ->assertStatus(409);
        $this->assertSame(1, $shift->fresh()->users()->count());

        $this->postJson(
            route('app.v1.projects.shifts.workers.store', [$project, $shift]),
            [...$payload, 'overbook' => true],
        )->assertCreated();

        $this->assertSame(2, $shift->fresh()->users()->count());
    }

    #[Test]
    public function overbookingIsRejectedWhenTheInstanceDisablesIt(): void
    {
        app(ShiftSettings::class)->allow_shift_overbooking = false;
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);
        $qualification = $shift->users->first()->pivot->shift_qualification_id;
        ShiftsQualifications::create([
            'shift_id' => $shift->id,
            'shift_qualification_id' => $qualification,
            'value' => 1,
        ]);

        $this->postJson(route('app.v1.projects.shifts.workers.store', [$project, $shift]), [
            'worker_id' => User::factory()->create()->id,
            'worker_type' => 'user',
            'shift_qualification_id' => $qualification,
            'overbook' => true,
        ])->assertStatus(422);

        $this->assertSame(1, $shift->fresh()->users()->count());
    }

    #[Test]
    public function teamMembersShowContactDataBehindTheirPrivacySettings(): void
    {
        $project = Project::factory()->create();
        $viewer = $this->actingAsApiUserWith();
        $open = User::factory()->create([
            'email' => 'open@example.org',
            'phone_number' => '+49 30 1234',
            'email_private' => false,
            'phone_private' => false,
        ]);
        $private = User::factory()->create([
            'email' => 'private@example.org',
            'phone_number' => '+49 30 5678',
            'email_private' => true,
            'phone_private' => true,
        ]);
        $project->users()->attach([$viewer->id, $open->id, $private->id]);

        $team = collect($this->getJson(route('app.v1.projects.show', $project))->assertOk()->json('project.team'));

        $this->assertSame('open@example.org', $team->firstWhere('id', $open->id)['email']);
        $this->assertSame('+49 30 1234', $team->firstWhere('id', $open->id)['phone']);
        $this->assertNull($team->firstWhere('id', $private->id)['email']);
        $this->assertNull($team->firstWhere('id', $private->id)['phone']);
    }

    #[Test]
    public function teamMembersCarryRolesAndRightsAndCanBeEdited(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::PROJECT_MANAGEMENT->value);
        $project->users()->attach($user->id);
        $role = ProjectRole::create(['name' => 'Technik']);
        $colleague = User::factory()->create();

        $this->getJson(route('app.v1.projects.show', $project))
            ->assertOk()
            ->assertJsonPath('project.can_edit_team', true);

        $this->postJson(route('app.v1.projects.team.store', $project), [
            'user_id' => $colleague->id,
            'is_manager' => true,
            'roles' => [$role->id, 999999],
        ])->assertCreated();

        $response = $this->patchJson(
            route('app.v1.projects.team.update', [$project, $colleague]),
            ['is_manager' => false, 'can_write' => true, 'roles' => [$role->id]],
        )->assertOk();

        $member = collect($response->json('team'))->firstWhere('id', $colleague->id);
        $this->assertFalse($member['is_manager']);
        $this->assertTrue($member['can_write']);
        // Unknown role ids are dropped, like the web sync does.
        $this->assertSame([['id' => $role->id, 'name' => 'Technik']], $member['roles']);

        $this->deleteJson(route('app.v1.projects.team.destroy', [$project, $colleague]))
            ->assertOk();
        $this->assertFalse($project->users()->whereKey($colleague->id)->exists());
    }

    #[Test]
    public function partialTeamRightsUpdateKeepsTheRightsNotSent(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::PROJECT_MANAGEMENT->value);
        $project->users()->attach($user->id, ['can_write' => true]);
        $role = ProjectRole::create(['name' => 'Technik']);
        $colleague = User::factory()->create();
        // Projektleitung nur für Personen mit „Projekte verwalten“ (Audit 20.10.2026, M4)
        $colleague->givePermissionTo(PermissionEnum::PROJECT_MANAGEMENT->value);
        $project->users()->attach($colleague->id, [
            'can_write' => true,
            'access_budget' => true,
            'roles' => [$role->id],
        ]);

        $response = $this->patchJson(
            route('app.v1.projects.team.update', [$project, $colleague]),
            ['is_manager' => true],
        )->assertOk();

        $member = collect($response->json('team'))->firstWhere('id', $colleague->id);
        $this->assertTrue($member['is_manager']);
        $this->assertTrue($member['can_write']);
        $this->assertTrue($member['access_budget']);
        $this->assertSame([['id' => $role->id, 'name' => 'Technik']], $member['roles']);

        // Ausdrücklich gesendete Werte gelten weiterhin
        $response = $this->patchJson(
            route('app.v1.projects.team.update', [$project, $colleague]),
            ['is_manager' => false, 'access_budget' => false, 'roles' => []],
        )->assertOk();
        $member = collect($response->json('team'))->firstWhere('id', $colleague->id);
        $this->assertFalse($member['access_budget']);
        $this->assertTrue($member['can_write']);
        $this->assertSame([], $member['roles']);
    }

    #[Test]
    public function teamEditingIsForbiddenForPlainMembers(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        // New team members get write access by default; a plain member is one without it.
        $project->users()->attach($user->id, ['can_write' => false]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.show', $project))
            ->assertOk()
            ->assertJsonPath('project.can_edit_team', false);

        $this->postJson(route('app.v1.projects.team.store', $project), [
            'user_id' => User::factory()->create()->id,
        ])->assertForbidden();
    }

    #[Test]
    public function shiftEditorOffersThePlannableCraftsWithTheirOwnFunctions(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);
        $light = Craft::factory()->create(['assignable_by_all' => true]);
        $sound = Craft::factory()->create(['assignable_by_all' => true]);
        $foreign = Craft::factory()->create(['assignable_by_all' => false]);
        $master = ShiftQualification::factory()->create(['available' => true]);
        $operator = ShiftQualification::factory()->create(['available' => true]);
        $retired = ShiftQualification::factory()->create(['available' => false]);
        $light->qualifications()->attach([$master->id, $retired->id]);
        $sound->qualifications()->attach($operator->id);

        $crafts = collect(
            $this->getJson(route('app.v1.projects.shifts.show', [$project, $shift]))->assertOk()->json('crafts'),
        )->keyBy('id');

        $this->assertSame([$master->id], $crafts[$light->id]['qualification_ids']);
        $this->assertSame([$operator->id], $crafts[$sound->id]['qualification_ids']);
        $this->assertFalse($crafts->has($foreign->id));
    }

    #[Test]
    public function requirementsMustBeFunctionsOfTheCraftOrSlotsTheShiftAlreadyHas(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $craft = Craft::factory()->create();
        $own = ShiftQualification::factory()->create();
        $foreign = ShiftQualification::factory()->create();
        $craft->qualifications()->attach($own->id);
        $payload = [
            'day' => now()->toDateString(),
            'start' => '10:00',
            'end' => '16:00',
            'break_minutes' => 30,
            'craft_id' => $craft->id,
            'room_id' => Room::factory()->create()->id,
            'qualifications' => [['shift_qualification_id' => $foreign->id, 'value' => 1]],
        ];

        $this->postJson(route('app.v1.projects.shifts.store', $project), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('qualifications.0.shift_qualification_id');

        $shiftId = $this->postJson(route('app.v1.projects.shifts.store', $project), [
            ...$payload,
            'qualifications' => [['shift_qualification_id' => $own->id, 'value' => 1]],
        ])->assertCreated()->json('shift.id');

        // A slot the shift already has stays editable after its function left the craft, like in the web dialog.
        $craft->qualifications()->detach($own->id);
        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shiftId]), [
            ...$payload,
            'qualifications' => [['shift_qualification_id' => $own->id, 'value' => 2]],
        ])->assertOk()->assertJsonPath('shift.qualifications.0.required', 2);
    }

    #[Test]
    public function shiftEditorTeamCarriesContactsBehindTheirPrivacySettings(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $open = User::factory()->create(['phone_number' => '0151 123456']);
        $private = User::factory()->create(['email_private' => true, 'phone_private' => true]);
        $shift = $this->createShiftForUser($open, now(), ['project_id' => $project->id]);
        $shift->users()->attach(
            $private->id,
            ['shift_qualification_id' => ShiftQualification::factory()->create()->id],
        );

        $workers = collect(
            $this->getJson(route('app.v1.projects.shifts.show', [$project, $shift]))->assertOk()->json('shift.workers'),
        )->keyBy('id');

        $this->assertSame($open->email, $workers[$open->id]['email']);
        $this->assertSame('0151 123456', $workers[$open->id]['phone']);
        $this->assertNull($workers[$private->id]['email']);
        $this->assertNull($workers[$private->id]['phone']);
    }

    #[Test]
    public function shiftsCanBeMovedToAnotherProjectTheUserCanView(): void
    {
        $project = Project::factory()->create();
        $target = Project::factory()->create();
        $hidden = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $target->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);
        $payload = [
            'day' => now()->toDateString(),
            'start' => '18:00',
            'end' => '23:00',
            'break_minutes' => 30,
            'craft_id' => $shift->craft_id,
            'qualifications' => [],
        ];

        $this->getJson(route('app.v1.projects.shifts.show', [$project, $shift]))
            ->assertOk()
            ->assertJsonPath('shift.project', ['id' => $project->id, 'name' => $project->name]);

        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shift]), [
            ...$payload,
            'project_id' => $hidden->id,
        ])->assertForbidden();
        $this->assertSame($project->id, $shift->fresh()->project_id);

        $this->patchJson(route('app.v1.projects.shifts.update', [$project, $shift]), [
            ...$payload,
            'project_id' => $target->id,
        ])->assertOk()->assertJsonPath('shift.project.id', $target->id);
        $this->assertSame($target->id, $shift->fresh()->project_id);

        $this->postJson(route('app.v1.projects.shifts.store', $target), [
            ...$payload,
            'room_id' => Room::factory()->create()->id,
            'project_id' => $project->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('project_id');
    }

    #[Test]
    public function candidatesCanBeFilteredByFunctionLikeTheWebPlanner(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $craft = Craft::factory()->create(['universally_applicable' => false]);
        $universal = Craft::factory()->create(['universally_applicable' => true]);
        $other = Craft::factory()->create(['universally_applicable' => false]);
        $function = ShiftQualification::factory()->create();
        $shift = Shift::factory()->create([
            'project_id' => $project->id,
            'craft_id' => $craft->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'start' => '18:00',
            'end' => '23:00',
        ]);
        $inCraft = $this->worker($craft, $function, $craft);
        $viaUniversal = $this->worker($craft, $function, $universal);
        $anyCraft = $this->worker($craft, $function, null);
        $otherCraftOnly = $this->worker($craft, $function, $other);
        $withoutFunction = User::factory()->create(['can_work_shifts' => true]);
        $withoutFunction->assignedCrafts()->attach($craft->id);
        $freelancer = Freelancer::factory()->create(['can_work_shifts' => true]);
        $freelancer->assignedCrafts()->attach($craft->id);
        $freelancer->shiftQualifications()->attach($function->id, ['craft_id' => $craft->id]);

        $all = $this->getJson(route('app.v1.projects.shifts.workers', [$project, $shift]))
            ->assertOk()
            ->json('workers');
        $this->assertCount(6, $all);

        $filtered = collect($this->getJson(route('app.v1.projects.shifts.workers', [
            $project,
            $shift,
            'shift_qualification_id' => $function->id,
        ]))->assertOk()->json('workers'))
            ->map(static fn (array $worker): string => $worker['type'] . '#' . $worker['id'])
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            collect([
                'user#' . $inCraft->id,
                'user#' . $viaUniversal->id,
                'user#' . $anyCraft->id,
                'freelancer#' . $freelancer->id,
            ])
                ->sort()
                ->values()
                ->all(),
            $filtered,
        );
        $this->assertNotContains('user#' . $otherCraftOnly->id, $filtered);
    }

    #[Test]
    public function candidatesIncludeTheUniversallyApplicableCraftsNamedByAbbreviation(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $craft = Craft::factory()->create(['universally_applicable' => false]);
        $trainees = Craft::factory()->create(['universally_applicable' => true, 'abbreviation' => 'AZ']);
        $other = Craft::factory()->create(['universally_applicable' => false]);
        $function = ShiftQualification::factory()->create();
        $shift = Shift::factory()->create([
            'project_id' => $project->id,
            'craft_id' => $craft->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
        ]);
        $own = $this->worker($craft, $function, $craft);
        $trainee = $this->worker($trainees, $function, $trainees);
        $both = $this->worker($craft, $function, $craft);
        $both->assignedCrafts()->attach($trainees->id);
        $outsider = $this->worker($other, $function, $other);

        $response = $this->getJson(route('app.v1.projects.shifts.workers', [$project, $shift]))->assertOk();
        $workers = collect($response->json('workers'))
            ->mapWithKeys(static fn (array $worker): array => [$worker['id'] => $worker['craft_abbreviation']]);
        $crafts = collect($response->json('crafts'))->pluck('id');

        $this->assertSame($craft->id, $crafts->first());
        $this->assertContains($trainees->id, $crafts);
        $this->assertNotContains($other->id, $crafts);
        $this->assertNull($workers[$own->id]);
        $this->assertNull($workers[$both->id]);
        $this->assertSame('AZ', $workers[$trainee->id]);
        $this->assertArrayNotHasKey($outsider->id, $workers->all());
    }

    #[Test]
    public function candidatesOfAUniversalCraftAreOnlyWhoMayWorkShifts(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $shift = Shift::factory()->create([
            'project_id' => $project->id,
            'craft_id' => Craft::factory()->create(['universally_applicable' => true])->id,
        ]);
        $worker = User::factory()->create(['can_work_shifts' => true]);
        $office = User::factory()->create(['can_work_shifts' => false]);

        $ids = collect($this->getJson(route('app.v1.projects.shifts.workers', [$project, $shift]))
            ->assertOk()
            ->json('workers'))->pluck('id');

        $this->assertContains($worker->id, $ids);
        $this->assertNotContains($office->id, $ids);
    }

    #[Test]
    public function candidatesCarryTheirOtherShiftsOfTheDayAndWhetherTheyAreFree(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $craft = Craft::factory()->create(['universally_applicable' => false]);
        $function = ShiftQualification::factory()->create();
        $room = Room::factory()->create();
        $day = now()->addDays(3)->toDateString();
        $shift = Shift::factory()->create([
            'project_id' => $project->id,
            'craft_id' => $craft->id,
            'start_date' => $day,
            'end_date' => $day,
            'start' => '18:00',
            'end' => '23:00',
        ]);
        $free = $this->worker($craft, $function, $craft);
        $bookedEarlier = $this->worker($craft, $function, $craft);
        $bookedAtTheSameTime = $this->worker($craft, $function, $craft);
        $absent = $this->worker($craft, $function, $craft);
        $this->bookOn($bookedEarlier, $day, '14:00', '17:00', $project, $room);
        $this->bookOn($bookedAtTheSameTime, $day, '20:00', '23:30', null, $room);
        // Yesterday's overnight shift ending 02:00 does not block an evening shift
        $this->bookOn($free, now()->addDays(2)->toDateString(), '22:00', '02:00', $project, $room);
        Vacation::query()->create([
            'vacationer_type' => User::class,
            'vacationer_id' => $absent->id,
            'date' => $day,
            'full_day' => true,
            'type' => 'NOT_AVAILABLE',
        ]);

        $workers = collect($this->getJson(route('app.v1.projects.shifts.workers', [$project, $shift]))
            ->assertOk()
            ->json('workers'))->keyBy('id');

        $this->assertTrue($workers[$free->id]['is_free']);
        $this->assertSame('22:00', $workers[$free->id]['bookings'][0]['start']);
        $this->assertFalse($workers[$free->id]['bookings'][0]['overlaps']);
        $this->assertTrue($workers[$bookedEarlier->id]['is_free']);
        $this->assertSame(
            [
                'start' => '14:00',
                'end' => '17:00',
                'overlaps' => false,
                'room' => ['id' => $room->id, 'name' => $room->name],
                'project' => ['id' => $project->id, 'name' => $project->name],
            ],
            collect($workers[$bookedEarlier->id]['bookings'][0])->except('shift_id')->all(),
        );
        $this->assertFalse($workers[$bookedAtTheSameTime->id]['is_free']);
        $this->assertTrue($workers[$bookedAtTheSameTime->id]['bookings'][0]['overlaps']);
        $this->assertTrue($workers[$absent->id]['is_unavailable']);
        $this->assertFalse($workers[$absent->id]['is_free']);
        $this->assertSame([$function->id], $workers[$absent->id]['qualification_ids']);

        $freeOnly = collect($this->getJson(route('app.v1.projects.shifts.workers', [
            $project,
            $shift,
            'free_only' => 1,
        ]))->assertOk()->json('workers'))->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$free->id, $bookedEarlier->id])->sort()->values()->all(), $freeOnly);
    }

    private function worker(Craft $craft, ShiftQualification $function, ?Craft $functionCraft): User
    {
        $worker = User::factory()->create(['can_work_shifts' => true]);
        $worker->assignedCrafts()->attach($craft->id);
        $worker->shiftQualifications()->attach($function->id, ['craft_id' => $functionCraft?->id]);

        return $worker;
    }

    private function bookOn(User $worker, string $day, string $start, string $end, ?Project $project, Room $room): void
    {
        $function = ShiftQualification::factory()->create();
        Shift::factory()->create([
            'project_id' => $project?->id,
            'room_id' => $room->id,
            'start_date' => $day,
            'end_date' => $end < $start ? Carbon::parse($day)->addDay()->toDateString() : $day,
            'start' => $start,
            'end' => $end,
        ])->users()->attach($worker->id, ['shift_qualification_id' => $function->id, 'shift_count' => 1]);
    }

    #[Test]
    public function assignableWorkersRequireThePlannerPermission(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $shift = $this->createShiftForUser($user, now(), ['project_id' => $project->id]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.shifts.workers', [$project, $shift]))
            ->assertForbidden();
    }

    #[Test]
    public function projectMembersCanAddComments(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);

        Passport::actingAs($user, ['app']);

        $this->postJson(route('app.v1.projects.comments.store', $project), [
            'text' => 'Umbau läuft nach Plan.',
        ])
            ->assertCreated()
            ->assertJsonPath('comment.text', 'Umbau läuft nach Plan.')
            ->assertJsonPath('comment.author', $user->full_name);

        $this->assertSame(1, $project->comments()->count());
    }

    #[Test]
    public function commentingNeedsProjectTeamMembershipLikeInTheWeb(): void
    {
        $project = Project::factory()->create();
        [$tab] = $this->createTabWithComponent('CommentTab');
        // Globales Leserecht öffnet das Projekt, erlaubt aber keine Kommentare
        $this->actingAsApiUserWith(PermissionEnum::PROJECT_VIEW->value);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonPath('components.0.is_writable', false);
        $this->postJson(route('app.v1.projects.comments.store', $project), ['text' => 'Hallo'])
            ->assertForbidden();
        $this->assertSame(0, $project->comments()->count());

        $member = User::factory()->create();
        $project->users()->attach($member->id);
        Passport::actingAs($member, ['app']);

        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonPath('components.0.is_writable', true);
    }

    #[Test]
    public function commentsCannotTargetTabsTheUserMayNotSee(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $hiddenTab = ProjectTab::factory()->create(['visible_for_all' => false]);
        $visibleTab = ProjectTab::factory()->create(['visible_for_all' => true]);

        Passport::actingAs($user, ['app']);

        $this->postJson(route('app.v1.projects.comments.store', $project), [
            'text' => 'Geheim',
            'tab_id' => $hiddenTab->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('tab_id');
        $this->postJson(route('app.v1.projects.comments.store', $project), [
            'text' => 'Gibt es nicht',
            'tab_id' => 999999,
        ])->assertUnprocessable()->assertJsonValidationErrors('tab_id');
        $this->assertSame(0, $project->comments()->count());

        $this->postJson(route('app.v1.projects.comments.store', $project), [
            'text' => 'Sichtbar',
            'tab_id' => $visibleTab->id,
        ])->assertCreated();
    }

    #[Test]
    public function documentsComponentServesSignedDownloadUrls(): void
    {
        Storage::fake();
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        [$tab] = $this->createTabWithComponent('ProjectDocumentsComponent');
        Storage::put('project_files/testfile.pdf', 'pdf-content');
        $file = ProjectFile::create([
            'project_id' => $project->id,
            'name' => 'Bühnenplan.pdf',
            'basename' => 'testfile.pdf',
        ]);

        Passport::actingAs($user, ['app']);

        $response = $this->getJson(route('app.v1.projects.tab', [$project, $tab]))->assertOk();
        $response->assertJsonPath('components.0.value.files.0.name', 'Bühnenplan.pdf');

        // The signed URL must stream the file without any auth token.
        $url = $response->json('components.0.value.files.0.url');
        $this->get($url)->assertOk();
        $this->get(route('app.v1.files.download', $file))->assertForbidden();
    }

    #[Test]
    public function documentsComponentListsBudgetDocumentsOnlyLikeTheWeb(): void
    {
        Storage::fake();
        $project = Project::factory()->create();
        [$tab] = $this->createTabWithComponent('ProjectAllDocumentsComponent');
        $sharedBudgetUser = User::factory()->create();
        $project->users()->attach($sharedBudgetUser->id, ['access_budget' => true]);
        $sharedWithoutBudgetRights = User::factory()->create();
        $project->users()->attach($sharedWithoutBudgetRights->id);
        $budgetFile = $this->createProjectFile($project, 'Budget.pdf', ['is_budget_document' => true]);
        $budgetFile->accessingUsers()->attach([$sharedBudgetUser->id, $sharedWithoutBudgetRights->id]);
        $this->createProjectFile($project, 'Plan.pdf');

        $listedNames = function (User $user) use ($project, $tab): array {
            Passport::actingAs($user, ['app']);

            return collect(
                $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
                    ->assertOk()
                    ->json('components.0.value.files')
            )->pluck('name')->sort()->values()->all();
        };

        $this->assertSame(['Plan.pdf'], $listedNames($sharedWithoutBudgetRights));
        $this->assertSame(['Budget.pdf', 'Plan.pdf'], $listedNames($sharedBudgetUser));
    }

    #[Test]
    public function signedDownloadRechecksTheFileRightsOfTheSignedUser(): void
    {
        Storage::fake();
        $project = Project::factory()->create();
        $member = User::factory()->create();
        $project->users()->attach($member->id);
        $file = $this->createProjectFile($project, 'Plan.pdf');
        $budgetFile = $this->createProjectFile($project, 'Budget.pdf', ['is_budget_document' => true]);
        $hiddenTab = ProjectTab::factory()->create(['visible_for_all' => false]);
        $hiddenTabFile = $this->createProjectFile($project, 'Hidden.pdf', ['tab_id' => $hiddenTab->id]);

        $this->get($this->signedDownloadUrl($file, $member))->assertOk();
        $this->get($this->signedDownloadUrl($budgetFile, $member))->assertForbidden();
        $this->get($this->signedDownloadUrl($hiddenTabFile, $member))->assertForbidden();

        // Ohne Nutzer in der Signatur oder mit nachträglich getauschtem Nutzer kein Download
        $this->get(URL::temporarySignedRoute('app.v1.files.download', now()->addMinutes(5), [
            'projectFile' => $file->id,
        ]))->assertForbidden();
        $admin = $this->adminUser();
        $this->get(str_replace(
            'user=' . $member->id,
            'user=' . $admin->id,
            $this->signedDownloadUrl($file, $member)
        ))->assertForbidden();

        // Rechte werden beim Download geprüft, nicht beim Ausstellen des Links
        $url = $this->signedDownloadUrl($file, $member);
        $project->users()->detach($member->id);
        $this->get($url)->assertForbidden();

        $this->get($this->signedDownloadUrl($budgetFile, $admin))->assertOk();
    }

    #[Test]
    public function signedDownloadOfAMissingStoredFileIsNotFound(): void
    {
        Storage::fake();
        $project = Project::factory()->create();
        $member = User::factory()->create();
        $project->users()->attach($member->id);
        $file = $this->createProjectFile($project, 'Plan.pdf');
        Storage::delete($file->storagePath());

        $this->get($this->signedDownloadUrl($file, $member))->assertNotFound();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createProjectFile(Project $project, string $name, array $attributes = []): ProjectFile
    {
        $file = ProjectFile::query()->forceCreate(array_merge([
            'project_id' => $project->id,
            'name' => $name,
            'basename' => uniqid() . $name,
        ], $attributes));
        Storage::put($file->storagePath(), 'content');

        return $file;
    }

    private function signedDownloadUrl(ProjectFile $file, User $user): string
    {
        return URL::temporarySignedRoute('app.v1.files.download', now()->addMinutes(5), [
            'projectFile' => $file->id,
            'user' => $user->id,
        ]);
    }

    #[Test]
    public function projectEndpointsRejectTokensWithoutTheAppScope(): void
    {
        Passport::actingAs(User::factory()->create());

        $this->getJson(route('app.v1.projects'))->assertForbidden();
    }

    #[Test]
    public function projectCreatorsSeeTheEventsOfTheirProjectAsEditable(): void
    {
        $user = $this->actingAsApiUserWith();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $project->users()->attach($user->id);
        $event = EventModel::factory()->create([
            'project_id' => $project->id,
            'user_id' => User::factory()->create()->id,
            'is_planning' => false,
        ]);
        $this->assertTrue($user->can('update', $event->fresh()));

        $this->getJson(route('app.v1.projects.events.show', [$project, $event]))
            ->assertOk()
            ->assertJsonPath('event.can_edit', true);
    }

    #[Test]
    public function teamCandidatesLeaveOutDeactivatedAccounts(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::PROJECT_MANAGEMENT->value);
        $project->users()->attach($user->id);
        $active = User::factory()->create(['last_name' => 'Kandidatin-Aktiv']);
        $deactivated = User::factory()->create(['last_name' => 'Kandidatin-Inaktiv', 'deactivated_at' => now()]);

        $ids = collect($this->getJson(route('app.v1.projects.team.candidates', [$project, 'q' => 'Kandidatin']))
            ->assertOk()
            ->json('users'))->pluck('id');
        $this->assertContains($active->id, $ids);
        $this->assertNotContains($deactivated->id, $ids);

        $this->postJson(route('app.v1.projects.team.store', $project), ['user_id' => $deactivated->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
        $this->assertFalse($project->users()->whereKey($deactivated->id)->exists());

        // Ein Suchbegriff als Liste ist ein Eingabefehler, kein Serverfehler
        $this->getJson(route('app.v1.projects.team.candidates', [$project, 'q' => ['x']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    #[Test]
    public function shiftCandidatesLeaveOutDeactivatedAccounts(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $universal = Shift::factory()->create([
            'project_id' => $project->id,
            'craft_id' => Craft::factory()->create(['universally_applicable' => true])->id,
        ]);
        $craft = Craft::factory()->create(['universally_applicable' => false]);
        $ofCraft = Shift::factory()->create(['project_id' => $project->id, 'craft_id' => $craft->id]);
        $worker = User::factory()->create(['can_work_shifts' => true]);
        $deactivated = User::factory()->create(['can_work_shifts' => true, 'deactivated_at' => now()]);
        $craft->users()->attach([$worker->id, $deactivated->id]);

        foreach ([$universal, $ofCraft] as $shift) {
            $ids = collect($this->getJson(route('app.v1.projects.shifts.workers', [$project, $shift]))
                ->assertOk()
                ->json('workers'))->pluck('id');

            $this->assertContains($worker->id, $ids);
            $this->assertNotContains($deactivated->id, $ids);
        }
    }

    #[Test]
    public function aCraftSentAsListIsAValidationErrorForShifts(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $project->users()->attach($user->id);
        $craft = Craft::factory()->create();

        $this->postJson(route('app.v1.projects.shifts.store', $project), [
            'day' => now()->toDateString(),
            'start' => '10:00',
            'end' => '12:00',
            'break_minutes' => 0,
            'craft_id' => [$craft->id],
            'room_id' => Room::factory()->create()->id,
            'qualifications' => [
                ['shift_qualification_id' => ShiftQualification::factory()->create()->id, 'value' => 1],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('craft_id');
    }
}
