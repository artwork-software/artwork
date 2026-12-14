<?php

namespace Tests\Feature\Modules\Budget;

use Artwork\Modules\Budget\Services\BudgetCacheService;
use Artwork\Modules\Project\Events\UpdateBudget;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectService;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Das Gruppenbudget enthält die Beträge der Unterprojekte und liegt im Zwischenspeicher. Ändert sich die
 * Gruppenzugehörigkeit, muss er geleert werden; vorher blieben die Beträge eines entfernten Projekts stehen,
 * bis in einem Unterprojekt eine Zelle geändert wurde.
 */
final class ProjectGroupBudgetRefreshTest extends FeatureTestCase
{
    private Project $group;

    private Project $member;

    private BudgetCacheService $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->group = Project::factory()->create(['is_group' => true]);
        $this->member = Project::factory()->create();
        $this->cache = app(BudgetCacheService::class);
        $this->actingAsAdmin();
    }

    private function warmCaches(): void
    {
        $this->cache->setBudgetPayload($this->group->id, ['table' => 'alt']);
        $this->cache->setBudgetPayload($this->member->id, ['table' => 'alt']);
    }

    #[Test]
    public function adding_a_project_to_a_group_drops_the_cached_group_budget(): void
    {
        $this->warmCaches();
        Event::fake([UpdateBudget::class]);

        $this->post(route('project-group.add-projects', $this->group), [
            'projectIdsToAdd' => [['id' => $this->member->id]],
        ])->assertSuccessful();

        $this->assertNull($this->cache->getBudgetPayload($this->group->id));
        $this->assertNull($this->cache->getBudgetPayload($this->member->id));
        Event::assertDispatched(UpdateBudget::class, fn (UpdateBudget $event) => $event->projectId === $this->group->id);
    }

    #[Test]
    public function removing_a_project_from_a_group_drops_the_cached_group_budget(): void
    {
        $this->group->projectsOfGroup()->attach($this->member->id);
        $this->warmCaches();

        $this->post(route('project-group.add-projects', $this->group), [
            'projectIdsToAdd' => [],
        ])->assertSuccessful();

        $this->assertSame(0, $this->group->projectsOfGroup()->count());
        $this->assertNull($this->cache->getBudgetPayload($this->group->id));
    }

    #[Test]
    public function an_unchanged_group_keeps_its_cached_budget_untouched_members_too(): void
    {
        $other = Project::factory()->create();
        $this->group->projectsOfGroup()->attach([$this->member->id, $other->id]);
        $this->warmCaches();
        $this->cache->setBudgetPayload($other->id, ['table' => 'alt']);

        // Nur $other wird entfernt: der Zwischenspeicher des verbleibenden Mitglieds bleibt bestehen
        $this->post(route('project-group.add-projects', $this->group), [
            'projectIdsToAdd' => [['id' => $this->member->id]],
        ])->assertSuccessful();

        $this->assertNull($this->cache->getBudgetPayload($this->group->id));
        $this->assertNull($this->cache->getBudgetPayload($other->id));
        $this->assertNotNull($this->cache->getBudgetPayload($this->member->id));
    }

    #[Test]
    public function associating_a_project_with_a_group_drops_the_cached_group_budget(): void
    {
        $this->warmCaches();

        app(ProjectService::class)->associateProjectWithGroup($this->member, $this->group);

        $this->assertNull($this->cache->getBudgetPayload($this->group->id));
    }

    #[Test]
    public function the_group_resolution_is_not_served_from_a_stale_memo_after_a_membership_change(): void
    {
        // Merkt sich: das Projekt gehört zu keiner Gruppe
        $this->cache->forgetForProjectAndRelated($this->member->id);

        $this->post(route('project-group.add-projects', $this->group), [
            'projectIdsToAdd' => [['id' => $this->member->id]],
        ])->assertSuccessful();
        $this->cache->setBudgetPayload($this->group->id, ['table' => 'alt']);

        // Eine Budgetänderung im Unterprojekt muss jetzt auch die Gruppe erreichen
        $this->cache->forgetForProjectAndRelated($this->member->id);

        $this->assertNull($this->cache->getBudgetPayload($this->group->id));
    }
}
