<?php

namespace Tests\Feature\Projects;

use Artwork\Modules\Project\Enum\ProjectSortEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Services\UserProjectManagementSettingService;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Pfeile im Projektkopf: vorheriges und nächstes Projekt in der Reihenfolge der Projektübersicht
 * der angemeldeten Person (Pins zuerst, dann gespeicherte Sortierung und Filter).
 */
final class ProjectNeighborNavigationTest extends FeatureTestCase
{
    private Project $alpha;

    private Project $bravo;

    private Project $charlie;

    protected function setUp(): void
    {
        parent::setUp();

        Project::query()->delete();

        $this->alpha = Project::factory()->create(['name' => 'Alpha']);
        $this->charlie = Project::factory()->create(['name' => 'Charlie']);
        $this->bravo = Project::factory()->create(['name' => 'Bravo']);
    }

    #[Test]
    public function without_sorting_the_list_runs_from_newest_to_oldest(): void
    {
        $this->actingAsAdmin();

        $this->assertNeighbors($this->charlie, $this->bravo->id, $this->alpha->id);
        $this->assertNeighbors($this->bravo, null, $this->charlie->id);
        $this->assertNeighbors($this->alpha, $this->charlie->id, null);
    }

    #[Test]
    public function saved_sorting_of_the_overview_is_used(): void
    {
        $this->saveOverviewSettings($this->actingAsAdmin(), [
            'sort_by' => ProjectSortEnum::ALPHABETICALLY_ASCENDING->value,
        ]);

        $this->assertNeighbors($this->alpha, null, $this->bravo->id);
        $this->assertNeighbors($this->bravo, $this->alpha->id, $this->charlie->id);
        $this->assertNeighbors($this->charlie, $this->bravo->id, null);
    }

    #[Test]
    public function pinned_projects_come_first(): void
    {
        $admin = $this->actingAsAdmin();
        $this->saveOverviewSettings($admin, [
            'sort_by' => ProjectSortEnum::ALPHABETICALLY_ASCENDING->value,
        ]);
        $this->charlie->update(['pinned_by_users' => [$admin->id]]);

        $this->assertNeighbors($this->charlie, null, $this->alpha->id);
        $this->assertNeighbors($this->alpha, $this->charlie->id, $this->bravo->id);
        $this->assertNeighbors($this->bravo, $this->alpha->id, null);
    }

    #[Test]
    public function saved_filters_of_the_overview_are_applied(): void
    {
        $this->bravo->update(['is_group' => true]);
        $this->saveOverviewSettings($this->actingAsAdmin(), [
            'sort_by' => ProjectSortEnum::ALPHABETICALLY_ASCENDING->value,
            'project_filters' => ['showProjects' => true, 'showProjectGroups' => false],
        ]);

        $this->assertNeighbors($this->alpha, null, $this->charlie->id);
    }

    #[Test]
    public function a_project_outside_of_the_filtered_list_has_no_neighbors(): void
    {
        $this->bravo->update(['is_group' => true]);
        $this->saveOverviewSettings($this->actingAsAdmin(), [
            'project_filters' => ['showProjects' => true, 'showProjectGroups' => false],
        ]);

        $this->assertNeighbors($this->bravo, null, null);
    }

    #[Test]
    public function projects_the_user_may_not_open_are_skipped(): void
    {
        $member = User::factory()->create();
        $this->alpha->users()->attach($member->id);
        $this->bravo->users()->attach($member->id);
        $this->saveOverviewSettings($member, [
            'sort_by' => ProjectSortEnum::ALPHABETICALLY_DESCENDING->value,
        ]);
        $this->actingAs($member);

        // Charlie steht in der Liste, ist für die Person aber nicht zu öffnen
        $this->assertNeighbors($this->bravo, null, $this->alpha->id);
        $this->assertNeighbors($this->alpha, $this->bravo->id, null);
    }

    #[Test]
    public function neighbors_of_a_project_the_user_may_not_open_are_forbidden(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson(route('projects.neighbors', ['project' => $this->alpha->id]))->assertForbidden();
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function saveOverviewSettings(User $user, array $settings): void
    {
        $service = app(UserProjectManagementSettingService::class);
        $setting = $service->getFromUser($user);
        $setting->update(['settings' => array_merge(
            ['sort_by' => null, 'project_filters' => [], 'project_state_ids' => []],
            $settings
        )]);
    }

    private function assertNeighbors(Project $project, ?int $previous, ?int $next): void
    {
        $this->getJson(route('projects.neighbors', ['project' => $project->id]))
            ->assertOk()
            ->assertExactJson(['previous' => $previous, 'next' => $next]);
    }
}
