<?php

namespace Tests\Feature\Modules\Budget;

use Artwork\Modules\Budget\Models\CellCalculation;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\BudgetService;
use Artwork\Modules\Project\Models\Project;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Kundenmeldungen 12/2026: Kalkulationen verloren ihre Nachkommastellen, Summen- und Differenzspalten
 * zogen nach einer Kalkulation nicht mit, neue Spalten und Hauptpositionen hießen "empty", "difference"
 * bzw. "Hauptpostion".
 */
final class BudgetCalculationAndDefaultsTest extends FeatureTestCase
{
    private Table $table;

    protected function setUp(): void
    {
        parent::setUp();

        $project = Project::factory()->create();
        app(BudgetService::class)->generateBasicBudgetValues($project);
        $this->table = Table::query()->where('project_id', $project->id)->sole();
        $this->actingAsAdmin();
    }

    private function firstValueColumn(): Column
    {
        return $this->table->columns()->where('position', 3)->firstOrFail();
    }

    private function firstCellOf(Column $column): ColumnCell
    {
        return ColumnCell::query()->where('column_id', $column->id)->orderBy('id')->firstOrFail();
    }

    private function addColumn(string $type, ?Column $first = null, ?Column $second = null): Column
    {
        $this->post(route('project.budget.column.add'), [
            'table_id' => $this->table->id,
            'column_type' => $type,
            'first_column_id' => $first?->id,
            'second_column_id' => $second?->id,
        ])->assertSuccessful();

        return $this->table->columns()->orderByDesc('id')->firstOrFail();
    }

    #[Test]
    public function a_calculation_keeps_its_decimal_places(): void
    {
        $cell = $this->firstCellOf($this->firstValueColumn());

        $this->patchJson(route('project.budget.cell-calculation.update'), [
            'cell_id' => $cell->id,
            'calculations' => [
                ['name' => 'Gage', 'value' => 10000, 'position' => 0],
                ['name' => 'Reise', 'value' => 2000.50, 'position' => 1],
            ],
        ])->assertOk()->assertJsonPath('cell_value', '12000.50');

        $this->assertSame('12000.50', $cell->fresh()->value);
        $this->assertEqualsWithDelta(
            2000.50,
            (float) CellCalculation::query()->where('cell_id', $cell->id)->where('name', 'Reise')->value('value'),
            0.0001
        );
    }

    #[Test]
    public function a_calculation_updates_sum_and_difference_columns_of_the_row(): void
    {
        $planned = $this->firstValueColumn();
        $actual = $this->addColumn('empty');
        $difference = $this->addColumn('difference', $planned, $actual);
        $sum = $this->addColumn('sum', $planned, $actual);

        $plannedCell = $this->firstCellOf($planned);
        ColumnCell::query()
            ->where('column_id', $actual->id)
            ->where('sub_position_row_id', $plannedCell->sub_position_row_id)
            ->update(['value' => '400']);

        $this->patchJson(route('project.budget.cell-calculation.update'), [
            'cell_id' => $plannedCell->id,
            'calculations' => [['name' => 'Gage', 'value' => 1000.25, 'position' => 0]],
        ])->assertOk();

        $rowCell = fn (Column $column): string => ColumnCell::query()
            ->where('column_id', $column->id)
            ->where('sub_position_row_id', $plannedCell->sub_position_row_id)
            ->value('value');

        $this->assertSame('600.25', $rowCell($difference));
        $this->assertSame('1400.25', $rowCell($sum));
    }

    #[Test]
    public function removing_all_calculations_resets_dependent_columns(): void
    {
        $planned = $this->firstValueColumn();
        $actual = $this->addColumn('empty');
        $difference = $this->addColumn('difference', $planned, $actual);
        $plannedCell = $this->firstCellOf($planned);
        $plannedCell->calculations()->create(['name' => 'Alt', 'value' => 80, 'description' => '', 'position' => 0]);
        $plannedCell->update(['value' => '80']);

        $this->patchJson(route('project.budget.cell-calculation.update'), [
            'cell_id' => $plannedCell->id,
            'calculations' => [],
        ])->assertOk();

        $this->assertSame('0.00', $plannedCell->fresh()->value);
        $this->assertSame('0.00', ColumnCell::query()
            ->where('column_id', $difference->id)
            ->where('sub_position_row_id', $plannedCell->sub_position_row_id)
            ->value('value'));
    }

    #[Test]
    public function a_calculation_value_must_be_numeric(): void
    {
        $cell = $this->firstCellOf($this->firstValueColumn());

        $this->patchJson(route('project.budget.cell-calculation.update'), [
            'cell_id' => $cell->id,
            'calculations' => [['name' => 'Gage', 'value' => 'viel', 'position' => 0]],
        ])->assertUnprocessable()->assertJsonValidationErrors('calculations.0.value');

        $this->assertSame(0, $cell->calculations()->count());
    }

    #[Test]
    public function new_columns_get_a_translated_default_name(): void
    {
        // Die Sprache kommt je Anfrage aus dem Profil der handelnden Person
        auth()->user()->update(['language' => 'de']);
        $planned = $this->firstValueColumn();

        $empty = $this->addColumn('empty');
        $difference = $this->addColumn('difference', $planned, $empty);
        $sum = $this->addColumn('sum', $planned, $empty);

        $this->assertSame('Leer', $empty->name);
        $this->assertSame('Differenz', $difference->name);
        $this->assertSame('Summe', $sum->name);
        // Der Typ bleibt technisch und unübersetzt
        $this->assertSame(['empty', 'difference', 'sum'], [$empty->type, $difference->type, $sum->type]);
    }

    #[Test]
    public function a_new_budget_spells_its_main_positions_correctly(): void
    {
        $this->assertSame(
            ['Hauptposition'],
            $this->table->mainPositions()->pluck('name')->unique()->values()->all()
        );
    }
}
