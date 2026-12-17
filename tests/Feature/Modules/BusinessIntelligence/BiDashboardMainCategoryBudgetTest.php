<?php

namespace Tests\Feature\Modules\BusinessIntelligence;

use Artwork\Modules\BusinessIntelligence\Models\BiProjectData;
use Artwork\Modules\BusinessIntelligence\Services\BiDashboardService;
use Artwork\Modules\Category\Models\Category;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Project\Models\Project;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * BI-Dashboard: Budget (Einnahmen, Kosten, Plan) aufgeteilt nach Hauptkategorie des Projekts,
 * und Filter der gesamten Ansicht auf eine Hauptkategorie.
 */
final class BiDashboardMainCategoryBudgetTest extends FeatureTestCase
{
    private Category $performance;

    private Category $workshop;

    protected function setUp(): void
    {
        parent::setUp();

        Project::query()->delete();

        $this->performance = Category::factory()->create(['name' => 'Aufführung']);
        $this->workshop = Category::factory()->create(['name' => 'Workshop']);
    }

    #[Test]
    public function cost_coverage_and_figures_per_visitor_are_given_per_main_category(): void
    {
        $this->project('Stück A', $this->performance, revenue: 1000, costs: 400, visitors: 150);
        $this->project('Stück B', $this->performance, revenue: 500, costs: 1600, visitors: 50);
        $this->project('Kurs', $this->workshop, revenue: 300);

        $byCategory = $this->byCategory($this->dashboard());

        $this->assertSame(200, $byCategory['Aufführung']['visitors']);
        $this->assertEqualsWithDelta(75.0, $byCategory['Aufführung']['cost_coverage'], 0.001);
        $this->assertEqualsWithDelta(7.5, $byCategory['Aufführung']['revenue_per_visitor'], 0.001);
        $this->assertEqualsWithDelta(10.0, $byCategory['Aufführung']['costs_per_visitor'], 0.001);
        // Ohne Kosten und ohne Besuchszahlen bleiben die Kennzahlen leer statt 0
        $this->assertNull($byCategory['Workshop']['cost_coverage']);
        $this->assertNull($byCategory['Workshop']['revenue_per_visitor']);
        $this->assertNull($byCategory['Workshop']['costs_per_visitor']);
    }

    #[Test]
    public function budget_figures_are_split_by_main_category(): void
    {
        $this->project('Stück A', $this->performance, revenue: 1000, costs: 400, planRevenue: 1200, planCosts: 500);
        $this->project('Stück B', $this->performance, revenue: 500, costs: 900, planRevenue: 800, planCosts: 600);
        $this->project('Kurs', $this->workshop, revenue: 300, costs: 100);
        $this->project('Offen', null, revenue: 50);

        $byCategory = $this->byCategory($this->dashboard());

        $this->assertSame(2, $byCategory['Aufführung']['project_count']);
        $this->assertEqualsWithDelta(1500.0, $byCategory['Aufführung']['revenue'], 0.001);
        $this->assertEqualsWithDelta(1300.0, $byCategory['Aufführung']['costs'], 0.001);
        $this->assertEqualsWithDelta(2000.0, $byCategory['Aufführung']['plan_revenue'], 0.001);
        $this->assertEqualsWithDelta(1100.0, $byCategory['Aufführung']['plan_costs'], 0.001);
        $this->assertEqualsWithDelta(200.0, $byCategory['Aufführung']['result'], 0.001);
        $this->assertEqualsWithDelta(900.0, $byCategory['Aufführung']['plan_result'], 0.001);
        $this->assertEqualsWithDelta(118.2, $byCategory['Aufführung']['costs_attainment'], 0.001);

        $this->assertEqualsWithDelta(300.0, $byCategory['Workshop']['revenue'], 0.001);
        $this->assertEqualsWithDelta(100.0, $byCategory['Workshop']['costs'], 0.001);
        $this->assertEqualsWithDelta(200.0, $byCategory['Workshop']['result'], 0.001);
        // Kein Plan erfasst: bleibt leer statt 0
        $this->assertNull($byCategory['Workshop']['plan_costs']);
        $this->assertNull($byCategory['Workshop']['plan_result']);
        $this->assertNull($byCategory['Workshop']['costs_attainment']);
    }

    #[Test]
    public function categories_without_recorded_costs_show_no_costs_and_no_result(): void
    {
        $this->project('Offen', null, revenue: 50);

        $byCategory = $this->byCategory($this->dashboard());

        $this->assertEqualsWithDelta(50.0, $byCategory['—']['revenue'], 0.001);
        $this->assertNull($byCategory['—']['costs']);
        $this->assertNull($byCategory['—']['result']);
    }

    #[Test]
    public function the_main_category_counts_and_not_a_further_category(): void
    {
        $project = $this->project('Stück A', $this->performance, revenue: 1000, costs: 400);
        $project->categories()->attach($this->workshop->id, ['is_main' => false]);

        $byCategory = $this->byCategory($this->dashboard());

        $this->assertArrayHasKey('Aufführung', $byCategory);
        $this->assertArrayNotHasKey('Workshop', $byCategory);
    }

    #[Test]
    public function the_dashboard_can_be_filtered_by_main_category(): void
    {
        $this->project('Stück A', $this->performance, revenue: 1000, costs: 400, planCosts: 500);
        $this->project('Kurs', $this->workshop, revenue: 300, costs: 100);

        $filtered = $this->dashboard('Workshop');

        $this->assertSame(['Kurs'], array_column($filtered['projects'], 'project_name'));
        $this->assertEqualsWithDelta(300.0, $filtered['kpis']['revenue'], 0.001);
        $this->assertEqualsWithDelta(100.0, $filtered['kpis']['costs'], 0.001);
        $this->assertSame(['Workshop'], array_keys($this->byCategory($filtered)));
        // Auswahl bleibt vollständig, damit sich die Kategorie wechseln lässt
        $this->assertSame(['Aufführung', 'Workshop'], array_column($filtered['categories'], 'category'));
    }

    private function project(
        string $name,
        ?Category $mainCategory,
        ?float $revenue = null,
        ?float $costs = null,
        ?float $planRevenue = null,
        ?float $planCosts = null,
        ?int $visitors = null,
    ): Project {
        $project = Project::factory()->create(['name' => $name, 'is_group' => false]);
        Event::factory()->create([
            'project_id' => $project->id,
            'start_time' => '2026-05-10 19:00:00',
            'end_time' => '2026-05-10 22:00:00',
        ]);

        if ($mainCategory !== null) {
            $project->categories()->attach($mainCategory->id, ['is_main' => true]);
        }

        BiProjectData::create([
            'project_id' => $project->id,
            'scope' => 'actual',
            'revenue_mode' => 'total',
            'revenue_total' => $revenue,
            'costs_total' => $costs,
            'visitor_mode' => 'total',
            'visitors_total' => $visitors,
        ]);

        if ($planRevenue !== null || $planCosts !== null) {
            BiProjectData::create([
                'project_id' => $project->id,
                'scope' => 'plan',
                'revenue_mode' => 'total',
                'revenue_total' => $planRevenue,
                'costs_total' => $planCosts,
            ]);
        }

        return $project;
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboard(?string $category = null): array
    {
        return app(BiDashboardService::class)
            ->getDashboardData('2026-05-01', '2026-05-31', noCompare: true, category: $category);
    }

    /**
     * @param array<string, mixed> $dashboard
     * @return array<string, array<string, mixed>>
     */
    private function byCategory(array $dashboard): array
    {
        return collect($dashboard['by_category'])->keyBy('category')->all();
    }
}
