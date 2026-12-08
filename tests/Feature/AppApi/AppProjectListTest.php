<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\Event\Models\Event as EventModel;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentPermissionEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectComponentValue;
use Artwork\Modules\Project\Models\ProjectManagementBuilder;
use Artwork\Modules\Project\Models\SidebarTabComponent;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AppProjectListTest extends TestCase
{
    private function column(string $type, int $order, ?Component $component = null): ProjectManagementBuilder
    {
        $component ??= Component::create(['name' => $type, 'type' => $type, 'data' => [], 'special' => true]);

        return ProjectManagementBuilder::factory()->create([
            'name' => $component->name,
            'type' => $type,
            'order' => $order,
            'component_id' => $component->id,
        ]);
    }

    #[Test]
    public function listCarriesTheColumnsOfCoresProjectListInTheirOrder(): void
    {
        ProjectManagementBuilder::query()->delete();
        $user = User::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']);
        $group = Project::factory()->create(['name' => 'Spielzeit', 'is_group' => true]);
        $project = Project::factory()->create(['name' => 'Faust', 'budget_deadline' => '2027-03-01']);
        $project->users()->attach($user);
        $project->groups()->attach($group->id);
        $eventType = EventType::factory()->create(['relevant_for_project_period' => true]);
        EventModel::factory()->create([
            'project_id' => $project->id,
            'event_type_id' => $eventType->id,
            'start_time' => Carbon::parse('2027-01-10 19:00'),
            'end_time' => Carbon::parse('2027-01-10 22:00'),
        ]);
        EventModel::factory()->create([
            'project_id' => $project->id,
            'event_type_id' => $eventType->id,
            'start_time' => Carbon::parse('2027-02-20 19:00'),
            'end_time' => Carbon::parse('2027-02-20 22:00'),
        ]);
        $note = Component::create(['name' => 'Besetzungshinweis', 'type' => 'TextField', 'data' => []]);
        ProjectComponentValue::create([
            'project_id' => $project->id,
            'component_id' => $note->id,
            'data' => ['text' => 'Doppelbesetzung'],
        ]);

        ProjectManagementBuilder::factory()->create([
            'name' => 'Project Title',
            'type' => 'ProjectTitleComponent',
            'order' => 1,
        ]);
        $period = $this->column('ProjectPeriodComponent', 2);
        $groups = $this->column('ProjectGroupComponent', 3);
        $team = $this->column('ProjectTeamComponent', 4);
        $deadline = $this->column('ProjectBudgetDeadlineComponent', 5);
        $noteColumn = $this->column('TextField', 6, $note);
        ProjectManagementBuilder::factory()->create(['name' => 'Actions', 'type' => 'ActionsComponent', 'order' => 7]);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects'))
            ->assertOk()
            ->assertJsonPath('columns', [
                ['id' => $period->id, 'label' => __('ProjectPeriodComponent'), 'kind' => 'period'],
                ['id' => $groups->id, 'label' => __('ProjectGroupComponent'), 'kind' => 'names'],
                ['id' => $team->id, 'label' => __('ProjectTeamComponent'), 'kind' => 'people'],
                ['id' => $deadline->id, 'label' => __('ProjectBudgetDeadlineComponent'), 'kind' => 'date'],
                ['id' => $noteColumn->id, 'label' => 'Besetzungshinweis', 'kind' => 'text'],
            ])
            ->assertJsonPath('projects.0.name', 'Faust')
            ->assertJsonPath('projects.0.fields', [
                ['column_id' => $period->id, 'kind' => 'period', 'start' => '2027-01-10', 'end' => '2027-02-20'],
                ['column_id' => $groups->id, 'kind' => 'names', 'names' => ['Spielzeit']],
                ['column_id' => $team->id, 'kind' => 'people', 'names' => ['Ada Lovelace']],
                ['column_id' => $deadline->id, 'kind' => 'date', 'date' => '2027-03-01'],
                ['column_id' => $noteColumn->id, 'kind' => 'text', 'text' => 'Doppelbesetzung'],
            ]);
    }

    /**
     * Budget information is visible to everyone who sees a budget component in one of their tabs
     * (the seeded one sits in a sidebar for all); without such a placement only editors see it.
     */
    private function withoutBudgetComponentInTabs(): void
    {
        $budgetComponents = Component::query()->where('type', 'BudgetInformations')->select('id');
        ComponentInTab::query()->whereIn('component_id', $budgetComponents)->delete();
        SidebarTabComponent::query()->whereIn('component_id', $budgetComponents)->delete();
    }

    #[Test]
    public function fieldsTheUserMayNotSeeInCoreAreLeftOut(): void
    {
        ProjectManagementBuilder::query()->delete();
        $this->withoutBudgetComponentInTabs();
        $user = User::factory()->create();
        $project = Project::factory()->create(['gema' => true]);
        $project->users()->attach($user, ['can_write' => false]);
        $restricted = Component::create([
            'name' => 'Gage',
            'type' => 'TextField',
            'data' => [],
            'permission_type' => ProjectTabComponentPermissionEnum::PERMISSION_TYPE_SOME_SEE_SOME_EDIT->value,
        ]);
        ProjectComponentValue::create([
            'project_id' => $project->id,
            'component_id' => $restricted->id,
            'data' => ['text' => '4.000 €'],
        ]);
        $this->column('TextField', 1, $restricted);
        $this->column('BudgetInformations', 2);
        $deadline = $this->column('ProjectBudgetDeadlineComponent', 3);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects'))
            ->assertOk()
            ->assertJsonCount(3, 'columns')
            ->assertJsonPath('projects.0.fields', [
                ['column_id' => $deadline->id, 'kind' => 'date', 'date' => null],
            ]);
    }

    #[Test]
    public function budgetInformationShowsForPeopleWhoMayEditTheProject(): void
    {
        ProjectManagementBuilder::query()->delete();
        $this->withoutBudgetComponentInTabs();
        $user = User::factory()->create();
        $project = Project::factory()->create(['gema' => true, 'cost_center_description' => 'Eigenproduktion']);
        $project->users()->attach($user, ['can_write' => true]);
        $budget = $this->column('BudgetInformations', 1);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects'))
            ->assertOk()
            ->assertJsonPath('projects.0.fields', [[
                'column_id' => $budget->id,
                'kind' => 'budget',
                'cost_center' => null,
                'gema' => true,
                'description' => 'Eigenproduktion',
            ]]);
    }

    #[Test]
    public function mineKeepsOnlyProjectsWithTheUserInTheTeamLikeTheWebFilter(): void
    {
        $user = $this->actingAsApiUserWith(PermissionEnum::PROJECT_VIEW->value);
        $own = Project::factory()->create(['name' => 'Im Team']);
        $own->users()->attach($user);
        Project::factory()->create(['name' => 'Selbst angelegt', 'user_id' => $user->id]);

        $this->getJson(route('app.v1.projects'))->assertOk()->assertJsonCount(2, 'projects');
        $this->getJson(route('app.v1.projects', ['mine' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'projects')
            ->assertJsonPath('projects.0.name', 'Im Team');
    }

    #[Test]
    public function pickerSearchesOnlyProjectsTheUserMayViewAndCapsAtThirty(): void
    {
        $user = User::factory()->create();
        $visible = Project::factory()->create(['name' => 'Faust I']);
        $visible->users()->attach($user);
        Project::factory()->create(['name' => 'Faust II']);
        $other = Project::factory()->create(['name' => 'Woyzeck']);
        $other->users()->attach($user);

        Passport::actingAs($user, ['app']);

        $this->getJson(route('app.v1.projects.picker', ['q' => 'faust']))
            ->assertOk()
            ->assertJsonPath('projects', [['id' => $visible->id, 'name' => 'Faust I', 'is_group' => false]])
            ->assertJsonPath('has_more', false);

        $this->actingAsApiUserWith(PermissionEnum::PROJECT_VIEW->value);
        Project::factory()->count(30)->create();

        $this->getJson(route('app.v1.projects.picker'))
            ->assertOk()
            ->assertJsonCount(30, 'projects')
            ->assertJsonPath('has_more', true);
    }

    #[Test]
    public function listShowsEveryProjectTheUserMayOpenThirtyPerPageSearchedOnTheServer(): void
    {
        // Global "write projects" opens every project (ProjectPolicy::view), so the list holds them all
        $this->actingAsApiUserWith(PermissionEnum::WRITE_PROJECTS->value);
        Project::factory()->count(30)->create(['name' => 'Woyzeck']);
        Project::factory()->create(['name' => 'Faust']);

        $this->getJson(route('app.v1.projects'))
            ->assertOk()
            ->assertJsonCount(30, 'projects')
            ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 2, 'total' => 31]);
        $this->getJson(route('app.v1.projects', ['page' => 2]))->assertJsonCount(1, 'projects');
        $this->getJson(route('app.v1.projects', ['q' => 'fau']))
            ->assertJsonPath('projects.0.name', 'Faust')
            ->assertJsonPath('meta.total', 1);
    }
}
