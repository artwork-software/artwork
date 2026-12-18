<?php

namespace Tests\Feature\Projects;

use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\DisclosureComponents;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\Services\ProjectComponentEditGrantService;
use Artwork\Modules\User\Models\User;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Bearbeiten-Recht am Reiter und die Option an der Komponente: beide erlauben das Schreiben ohne Schreibrecht
 * im einzelnen Projekt, in jedem Projekt, das die Person sehen darf.
 */
final class ProjectTabEditRightTest extends FeatureTestCase
{
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->create();
    }

    private function tab(bool $visibleForAll = true): ProjectTab
    {
        return ProjectTab::query()->create([
            'name' => 'Technik ' . uniqid(),
            'order' => 900,
            'visible_for_all' => $visibleForAll,
            'default' => false,
        ]);
    }

    private function field(string $permissionType = 'allSeeAndEdit', bool $withoutProjectWrite = false): Component
    {
        return Component::query()->create([
            'name' => 'Feld ' . uniqid(),
            'type' => 'TextField',
            'data' => ['label' => 'Feld'],
            'permission_type' => $permissionType,
            'edit_without_project_write' => $withoutProjectWrite,
        ]);
    }

    private function place(ProjectTab $tab, Component $component): ComponentInTab
    {
        return ComponentInTab::factory()->create([
            'project_tab_id' => $tab->id,
            'component_id' => $component->id,
            'order' => 1,
        ]);
    }

    /**
     * Person, die alle Projekte sehen, aber in keinem schreiben darf.
     */
    private function viewer(): User
    {
        return $this->actingAsUserWith(PermissionEnum::PROJECT_VIEW->value);
    }

    private function patchValue(Component $component, ?Project $project = null): TestResponse
    {
        return $this->patchJson(route('project.tab.component.update', [
            'project' => ($project ?? $this->project)->id,
            'component' => $component->id,
        ]), ['data' => ['text' => 'Neu']]);
    }

    private function forgetGrants(): void
    {
        app()->forgetScopedInstances();
    }

    #[Test]
    public function withoutAnyGrantAViewerCannotWrite(): void
    {
        $this->viewer();
        $component = $this->field();
        $this->place($this->tab(), $component);

        $this->patchValue($component)->assertForbidden();
    }

    #[Test]
    public function personWithEditRightOnTheTabWritesEveryComponentOfTheTabInAnyProject(): void
    {
        $user = $this->viewer();
        $tab = $this->tab();
        $open = $this->field();
        $restricted = $this->field('allSeeSomeEdit');
        $this->place($tab, $open);
        $this->place($tab, $restricted);
        $tab->editingUsers()->attach($user->id);
        $this->forgetGrants();

        $this->patchValue($open)->assertOk();
        $this->patchValue($restricted)->assertOk();
        $this->patchValue($open, Project::factory()->create())->assertOk();
    }

    #[Test]
    public function teamWithEditRightOnTheTabGrantsItToItsMembers(): void
    {
        $user = $this->viewer();
        $team = Department::factory()->create();
        $team->users()->attach($user->id);
        $tab = $this->tab();
        $component = $this->field();
        $this->place($tab, $component);
        $tab->editingDepartments()->attach($team->id);
        $this->forgetGrants();

        $this->patchValue($component)->assertOk();
    }

    #[Test]
    public function editRightOnATabDoesNotReachComponentsOfOtherTabs(): void
    {
        $user = $this->viewer();
        $tab = $this->tab();
        $otherTab = $this->tab();
        $own = $this->field();
        $foreign = $this->field();
        $this->place($tab, $own);
        $this->place($otherTab, $foreign);
        $tab->editingUsers()->attach($user->id);
        $this->forgetGrants();

        $this->patchValue($own)->assertOk();
        $this->patchValue($foreign)->assertForbidden();
    }

    #[Test]
    public function editRightOnATabCoversFolderContents(): void
    {
        $user = $this->viewer();
        $tab = $this->tab();
        $folder = Component::query()->create([
            'name' => 'Ordner',
            'type' => 'DisclosureComponent',
            'data' => [],
            'permission_type' => 'allSeeAndEdit',
        ]);
        $inside = $this->field();
        $this->place($tab, $folder);
        DisclosureComponents::query()->create([
            'disclosure_id' => $folder->id,
            'component_id' => $inside->id,
            'order' => 1,
        ]);
        $tab->editingUsers()->attach($user->id);
        $this->forgetGrants();

        $this->patchValue($inside)->assertOk();
    }

    #[Test]
    public function editRightNeedsAccessToTheProject(): void
    {
        $user = $this->actingAsUserWith([]);
        $tab = $this->tab();
        $component = $this->field();
        $this->place($tab, $component);
        $tab->editingUsers()->attach($user->id);
        $this->forgetGrants();

        $this->patchValue($component)->assertForbidden();
    }

    #[Test]
    public function editRightDoesNotOverrideWhoMaySeeAComponent(): void
    {
        $user = $this->viewer();
        $tab = $this->tab();
        $hidden = $this->field('someSeeSomeEdit');
        $this->place($tab, $hidden);
        $tab->editingUsers()->attach($user->id);
        $this->forgetGrants();

        $this->patchValue($hidden)->assertForbidden();
    }

    #[Test]
    public function namedEditorWritesWithoutProjectWriteOnlyWhenTheOptionIsSet(): void
    {
        $user = $this->viewer();
        $tab = $this->tab();
        $withOption = $this->field('allSeeSomeEdit', true);
        $withoutOption = $this->field('allSeeSomeEdit');
        foreach ([$withOption, $withoutOption] as $component) {
            $this->place($tab, $component);
            $component->users()->attach($user->id);
        }

        $this->patchValue($withOption)->assertOk();
        $this->patchValue($withoutOption)->assertForbidden();
    }

    #[Test]
    public function optionGrantsNothingToPeopleWhoAreNotNamedOrWhenEveryoneMayEdit(): void
    {
        $this->viewer();
        $tab = $this->tab();
        $namesOthers = $this->field('allSeeSomeEdit', true);
        $openToAll = $this->field('allSeeAndEdit', true);
        $this->place($tab, $namesOthers);
        $this->place($tab, $openToAll);

        $this->patchValue($namesOthers)->assertForbidden();
        $this->patchValue($openToAll)->assertForbidden();
    }

    #[Test]
    public function optionRespectsTheWriteFlagOfRestrictedVisibility(): void
    {
        $user = $this->viewer();
        $tab = $this->tab();
        $mayWrite = $this->field('someSeeSomeEdit', true);
        $mayOnlySee = $this->field('someSeeSomeEdit', true);
        $this->place($tab, $mayWrite);
        $this->place($tab, $mayOnlySee);
        $mayWrite->users()->attach($user->id, ['can_write' => true]);
        $mayOnlySee->users()->attach($user->id, ['can_write' => false]);

        $this->patchValue($mayWrite)->assertOk();
        $this->patchValue($mayOnlySee)->assertForbidden();
    }

    #[Test]
    public function projectWriteStillFollowsTheComponentRestriction(): void
    {
        $user = $this->actingAsUserWith([]);
        $this->project->users()->attach($user->id, ['can_write' => true]);
        $tab = $this->tab();
        $open = $this->field();
        $restricted = $this->field('allSeeSomeEdit');
        $this->place($tab, $open);
        $this->place($tab, $restricted);

        $this->patchValue($open)->assertOk();
        $this->patchValue($restricted)->assertForbidden();
    }

    #[Test]
    public function projectPageListsTheDirectlyEditableComponents(): void
    {
        $user = $this->viewer();
        $tab = $this->tab();
        $viaTab = $this->field('allSeeSomeEdit');
        $viaOption = $this->field('allSeeSomeEdit', true);
        $neither = $this->field('allSeeSomeEdit');
        $otherTab = $this->tab();
        $this->place($tab, $viaTab);
        $this->place($otherTab, $viaOption);
        $this->place($otherTab, $neither);
        $viaOption->users()->attach($user->id);
        $tab->editingUsers()->attach($user->id);
        $this->forgetGrants();

        $ids = app(ProjectComponentEditGrantService::class)->directlyEditableComponentIds($user);

        $this->assertContains($viaTab->id, $ids);
        $this->assertContains($viaOption->id, $ids);
        $this->assertNotContains($neither->id, $ids);

        $this->get(route('projects.tab', ['project' => $this->project->id, 'projectTab' => $tab->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('headerObject.canWriteProject', false)
                ->where('headerObject.directEditComponentIds', fn ($list) => collect($list)->contains($viaTab->id)));
    }

    #[Test]
    public function tabSettingsStoreEditorsAndMakeThemViewersOfARestrictedTab(): void
    {
        $this->actingAsAdmin();
        $editor = User::factory()->create();
        $viewer = User::factory()->create();
        $team = Department::factory()->create();
        $tab = $this->tab();

        $this->patch(route('tab.update', $tab), [
            'name' => $tab->name,
            'visible_for_all' => false,
            'visible_user_ids' => [$viewer->id],
            'visible_department_ids' => [],
            'editing_user_ids' => [$editor->id],
            'editing_department_ids' => [$team->id],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$editor->id], $tab->editingUsers()->pluck('users.id')->all());
        $this->assertEqualsCanonicalizing([$team->id], $tab->editingDepartments()->pluck('departments.id')->all());
        $this->assertEqualsCanonicalizing(
            [$viewer->id, $editor->id],
            $tab->visibleUsers()->pluck('users.id')->all()
        );
        $this->assertEqualsCanonicalizing([$team->id], $tab->visibleDepartments()->pluck('departments.id')->all());
    }

    #[Test]
    public function savingATabWithoutEditorFieldsKeepsTheEditors(): void
    {
        $this->actingAsAdmin();
        $editor = User::factory()->create();
        $tab = $this->tab();
        $tab->editingUsers()->attach($editor->id);

        $this->patch(route('tab.update', $tab), [
            'name' => $tab->name . ' neu',
            'visible_for_all' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame([$editor->id], $tab->editingUsers()->pluck('users.id')->all());
    }

    #[Test]
    public function componentSettingsStoreTheOption(): void
    {
        $this->actingAsAdmin();
        $component = $this->field('allSeeSomeEdit');

        $this->patch(route('component.update', $component), [
            'name' => $component->name,
            'data' => $component->data,
            'permission_type' => 'allSeeSomeEdit',
            'edit_without_project_write' => true,
            'users' => [],
            'departments' => [],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($component->fresh()->edit_without_project_write);
    }
}
