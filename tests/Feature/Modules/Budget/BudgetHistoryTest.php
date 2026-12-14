<?php

namespace Tests\Feature\Modules\Budget;

use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\BudgetService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectHistoryService;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\FeatureTestCase;

/**
 * Jede Budgetänderung einer angemeldeten Person schreibt einen Eintrag in den Projektverlauf;
 * Folgeereignisse derselben Aktion schreiben keinen eigenen.
 */
final class BudgetHistoryTest extends FeatureTestCase
{
    private Project $project;

    private Table $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->create();
        app(BudgetService::class)->generateBasicBudgetValues($this->project);
        $this->table = Table::query()->where('project_id', $this->project->id)->sole();
    }

    private function column(int $position): Column
    {
        return $this->table->columns()->where('position', $position)->firstOrFail();
    }

    private function cell(int $columnPosition): ColumnCell
    {
        return ColumnCell::query()->where('column_id', $this->column($columnPosition)->id)->orderBy('id')->firstOrFail();
    }

    private function changeCell(ColumnCell $cell, string $value): \Illuminate\Testing\TestResponse
    {
        return $this->patchJson(route('project.budget.cell.update'), [
            'column_id' => $cell->column_id,
            'sub_position_row_id' => $cell->sub_position_row_id,
            'value' => $value,
            'is_verified' => false,
        ])->assertOk();
    }

    /**
     * @return Collection<int, array{key: string, values: array<int, string>}>
     */
    private function budgetEntries(): Collection
    {
        return $this->project->activities()->orderBy('id')->get()
            ->map(fn (Activity $activity): array => [
                'type' => $activity->properties[0]['type'] ?? null,
                'key' => $activity->properties[0]['translationKey'] ?? null,
                'values' => $activity->properties[0]['translationKeyPlaceholderValues'] ?? [],
            ])
            ->where('type', 'budget')
            ->values();
    }

    #[Test]
    public function a_cell_change_writes_one_entry_naming_column_row_and_values(): void
    {
        $admin = $this->actingAsAdmin();
        $valueCell = $this->cell(3);
        $this->changeCell($this->cell(2), 'Technik');
        $response = $this->changeCell($valueCell, '250');

        $entries = $this->budgetEntries();
        $this->assertCount(2, $entries);
        $this->assertSame('Budget cell {0} in row {1} changed from {2} to {3}', $entries[1]['key']);
        $this->assertSame([$this->column(3)->name, 'Technik', '0,00', '250'], $entries[1]['values']);

        // Der Zell-Patch ersetzt das Nachladen: "zuletzt geändert" für den Projektkopf reist mit
        $response->assertJsonPath('latestChange.changer.id', $admin->id)
            ->assertJsonPath('latestChange.changes.0.translationKey', $entries[1]['key']);
    }

    #[Test]
    public function automatic_columns_and_unchanged_values_write_nothing(): void
    {
        $this->actingAsAdmin();
        $first = $this->column(3);
        $this->postJson(route('project.budget.column.add'), ['table_id' => $this->table->id, 'column_type' => 'empty']);
        $second = $this->table->columns()->where('type', 'empty')->orderByDesc('id')->firstOrFail();
        $this->postJson(route('project.budget.column.add'), [
            'table_id' => $this->table->id,
            'column_type' => 'sum',
            'first_column_id' => $first->id,
            'second_column_id' => $second->id,
        ]);
        $before = $this->budgetEntries()->count();
        $this->assertSame(
            ['Budget column {0} added', 'Budget column {0} added'],
            $this->budgetEntries()->pluck('key')->all()
        );

        // Die Summenspalte rechnet mit: das ist Folge, keine Eingabe
        $this->changeCell($this->cell(3), '100');
        $this->changeCell($this->cell(3), '100');

        $this->assertSame($before + 1, $this->budgetEntries()->count());
    }

    #[Test]
    public function creating_the_budget_without_a_person_and_reading_it_write_nothing(): void
    {
        // setUp hat das Budget ohne angemeldete Person angelegt (wie Import und Hintergrund-Jobs)
        $this->assertCount(0, $this->budgetEntries());

        $this->actingAsAdmin();
        $this->getJson(route('projects.tabs.budget', ['project' => $this->project->id]))->assertOk();

        $this->assertCount(0, $this->budgetEntries());
    }

    #[Test]
    public function saving_a_calculation_writes_the_calculation_once_and_the_new_cell_value(): void
    {
        $this->actingAsAdmin();
        $cell = $this->cell(3);
        $before = $this->budgetEntries()->count();

        $this->patchJson(route('project.budget.cell-calculation.update'), [
            'cell_id' => $cell->id,
            'calculations' => [
                ['name' => 'Gage', 'value' => 10000, 'position' => 0],
                ['name' => 'Reise', 'value' => 2000.5, 'position' => 1],
            ],
        ])->assertOk();

        $this->assertSame([
            'Calculation of budget cell {0} in row {1} edited',
            'Budget cell {0} in row {1} changed from {2} to {3}',
        ], $this->budgetEntries()->slice($before)->pluck('key')->sort()->reverse()->values()->all());
        $this->assertSame('12000.50', $this->budgetEntries()->last()['values'][3]);
    }

    #[Test]
    public function adding_a_row_writes_one_entry_not_one_per_cell(): void
    {
        $this->actingAsAdmin();
        $subPosition = SubPosition::query()
            ->whereIn('main_position_id', $this->table->mainPositions()->pluck('id'))
            ->orderBy('id')
            ->firstOrFail();

        $this->post(route('project.budget.sub-position-row.add'), [
            'table_id' => $this->table->id,
            'sub_position_id' => $subPosition->id,
            'positionBefore' => 1,
        ])->assertSuccessful();

        $this->assertSame([[
            'type' => 'budget',
            'key' => 'Budget row added to sub position {0}',
            'values' => [$subPosition->name],
        ]], $this->budgetEntries()->all());
    }

    #[Test]
    public function deleting_a_main_position_writes_one_entry_for_everything_below_it(): void
    {
        $this->actingAsAdmin();
        $mainPosition = MainPosition::query()->where('table_id', $this->table->id)->orderBy('id')->firstOrFail();

        $this->delete(route('project.budget.main-position.delete', ['mainPosition' => $mainPosition->id]))
            ->assertRedirect();

        $this->assertSame(['Main position {0} deleted'], $this->budgetEntries()->pluck('key')->all());
    }

    #[Test]
    public function renaming_and_reordering_are_written(): void
    {
        $this->actingAsAdmin();
        $column = $this->column(3);
        $this->patch(route('project.budget.column.update-name'), [
            'column_id' => $column->id,
            'columnName' => 'Plan 2027',
        ]);
        $costPosition = MainPosition::query()
            ->where('table_id', $this->table->id)
            ->where('type', 'BUDGET_TYPE_COST')
            ->firstOrFail();
        $this->patch(route('project.budget.main-position.reorder'), [
            'table_id' => $this->table->id,
            'type' => 'BUDGET_TYPE_COST',
            'main_position_ids' => [$costPosition->id],
        ])->assertSessionHasNoErrors();

        $entries = $this->budgetEntries();
        $this->assertSame('Budget column {0} renamed to {1}', $entries[0]['key']);
        $this->assertSame([$column->name, 'Plan 2027'], $entries[0]['values']);
        $this->assertSame('Main positions reordered', $entries[1]['key'] ?? null);
    }

    #[Test]
    public function people_without_budget_access_see_neither_the_entries_nor_the_change_in_the_header(): void
    {
        $this->actingAsAdmin();
        $this->changeCell($this->cell(3), '250');
        $outsider = User::factory()->create();
        $service = app(ProjectHistoryService::class);

        // Ohne Budgetzugriff bleibt es beim jüngsten sichtbaren Eintrag (hier: Projekt angelegt)
        $this->assertNotSame('budget', $service->latestChange($this->project, $outsider)['changes'][0]['type'] ?? null);
        $this->assertSame(
            'budget',
            $service->latestChange($this->project, auth()->user())['changes'][0]['type'] ?? null
        );
        $page = $service->page($this->project, $outsider, ProjectHistoryService::TAB_BUDGET);
        $this->assertSame(ProjectHistoryService::TAB_PROJECT, $page['tab']);
        $this->assertFalse($page['can_see_budget']);
        $this->assertArrayNotHasKey('budget', $page['counts']);
        $this->assertSame([], $page['groups']);
    }
}
