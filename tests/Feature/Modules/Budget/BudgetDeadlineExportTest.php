<?php

namespace Tests\Feature\Modules\Budget;

use Artwork\Modules\Budget\Enums\BudgetTypeEnum;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Project\Exports\BudgetsByBudgetDeadlineExport;
use Artwork\Modules\Project\Exports\DetailedBudgetsByBudgetDeadlineExport;
use Artwork\Modules\Project\Models\Project;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class BudgetDeadlineExportTest extends FeatureTestCase
{
    private function exportRoute(array $query): string
    {
        return route('projects.export.budgetByBudgetDeadline', array_merge([
            'startBudgetDeadline' => '2026-01-01',
            'endBudgetDeadline' => '2026-12-31',
        ], $query));
    }

    #[Test]
    public function aggregated_export_rejects_unknown_columns(): void
    {
        $this->actingAsAdmin();

        $this->get($this->exportRoute(['type' => 0, 'desiredColumns' => ['bogus_column']]))
            ->assertSessionHasErrors('desiredColumns.0');
    }

    #[Test]
    public function detailed_export_rejects_unknown_columns(): void
    {
        $this->actingAsAdmin();

        $this->get($this->exportRoute(['type' => 1, 'desiredColumns' => ['bogus_column']]))
            ->assertSessionHasErrors('desiredColumns.0');
    }

    #[Test]
    public function aggregated_export_accepts_a_column_subset(): void
    {
        $this->actingAsAdmin();

        $this->get($this->exportRoute([
            'type' => 0,
            'desiredColumns' => ['project_name', 'forecast_costs'],
        ]))->assertOk();
    }

    #[Test]
    public function detailed_export_accepts_a_column_subset(): void
    {
        $this->actingAsAdmin();

        $this->get($this->exportRoute([
            'type' => 1,
            'desiredColumns' => ['project_name', 'forecast_costs', 'source'],
        ]))->assertOk();
    }

    #[Test]
    public function aggregated_export_works_without_column_selection(): void
    {
        $this->actingAsAdmin();

        $project = Project::factory()->create(['budget_deadline' => '2026-06-15']);
        $table = Table::factory()->create(['project_id' => $project->id, 'is_template' => false]);
        foreach ([0, 1, 2] as $position) {
            Column::factory()->create(['table_id' => $table->id, 'position' => $position]);
        }
        Column::factory()->create([
            'table_id' => $table->id,
            'position' => 3,
            'relevant_for_project_groups' => true,
        ]);

        $this->get($this->exportRoute(['type' => 0]))->assertOk();
    }

    /**
     * Projekt mit Stichtag 15.06.2026 und einer Kostenzeile: Vorschau 1000, eine Sage-Buchung über 250,50.
     */
    private function makeBudgetProject(): Project
    {
        $project = Project::factory()->create(['budget_deadline' => '2026-06-15', 'name' => 'Hamlet']);
        $table = Table::factory()->create(['project_id' => $project->id, 'is_template' => false]);

        $columns = [];
        foreach ([0 => 'empty', 1 => 'empty', 2 => 'empty', 3 => 'empty', 4 => 'sage'] as $position => $type) {
            $columns[$position] = Column::factory()->create([
                'table_id' => $table->id,
                'position' => $position,
                'type' => $type,
                'relevant_for_project_groups' => $position === 3,
            ]);
        }

        $mainPosition = MainPosition::factory()->create([
            'table_id' => $table->id,
            'type' => BudgetTypeEnum::BUDGET_TYPE_COST->value,
        ]);
        $subPosition = SubPosition::factory()->create(['main_position_id' => $mainPosition->id]);
        $row = SubPositionRow::factory()->create(['sub_position_id' => $subPosition->id]);

        foreach ([0 => '5400', 1 => '201', 2 => 'Bühnenbild', 3 => '1000'] as $position => $value) {
            ColumnCell::factory()->create([
                'column_id' => $columns[$position]->id,
                'sub_position_row_id' => $row->id,
                'value' => $value,
            ]);
        }
        $sageCell = ColumnCell::factory()->create([
            'column_id' => $columns[4]->id,
            'sub_position_row_id' => $row->id,
            'value' => '0,00',
        ]);

        SageAssignedData::create([
            'column_cell_id' => $sageCell->id,
            'sage_id' => 1,
            'tan' => 1,
            'periode' => 202606,
            'kto_haben' => '5400',
            'kreditor' => 'Tischlerei',
            'buchungstext' => 'Rechnung Tischlerei Nord',
            'buchungsbetrag' => 250.5,
            'belegnummer' => 'B-1',
            'belegdatum' => '2026-06-11',
            'kto_soll' => '',
            'sa_kto' => '5400',
            'kst_traeger' => 'KT1',
            'kst_stelle' => '201',
            'buchungsdatum' => '2026-06-12',
            'is_collective_booking' => false,
        ]);

        return $project;
    }

    /**
     * @return array<int, string>
     */
    private function cells(string $html, string $tag, int $rowIndex = 0): array
    {
        preg_match_all('/<tr>(.*?)<\/tr>/s', $html, $rows);
        $matchingRows = array_values(array_filter($rows[1], static fn (string $row) => str_contains($row, '<' . $tag)));
        preg_match_all('/<' . $tag . '>(.*?)<\/' . $tag . '>/s', $matchingRows[$rowIndex] ?? '', $cells);

        return array_map(static fn (string $cell): string => html_entity_decode(trim($cell)), $cells[1]);
    }

    #[Test]
    public function aggregated_export_starts_with_ktr_and_uses_the_new_headings_and_variances(): void
    {
        $this->makeBudgetProject();

        $html = (new BudgetsByBudgetDeadlineExport('2026-01-01', '2026-12-31'))->view()->render();

        $this->assertSame([
            'KTR',
            'Premiere',
            'Projektname Originalsprache',
            'Künstler*innen',
            'Projektstatus',
            'Vorschau Kosten',
            'Vorschau Erlöse',
            'Vorschau Ergebnis',
            'Ist Kosten',
            'Ist Erlöse',
            'Ist Ergebnis',
            'Varianz Kosten',
            'Varianz Erlöse',
            'Varianz Ergebnis',
        ], $this->cells($html, 'th'));

        $row = array_combine(
            array_keys(BudgetsByBudgetDeadlineExport::availableColumns()),
            $this->cells($html, 'td')
        );
        $this->assertSame('15.06.2026', $row['premiere']);
        $this->assertEquals(1000, $row['forecast_costs']);
        $this->assertEquals(250.5, $row['sage']);
        // Varianz = Ist − Vorschau
        $this->assertEquals(-749.5, $row['variance_costs']);
        $this->assertEquals(0, $row['variance_earnings']);
        $this->assertEquals(749.5, $row['variance_outcome']);
    }

    #[Test]
    public function exports_follow_the_requested_column_order(): void
    {
        $this->makeBudgetProject();

        $aggregated = (new BudgetsByBudgetDeadlineExport(
            '2026-01-01',
            '2026-12-31',
            ['sage', 'project_name', 'cost_center']
        ))->view()->render();
        $this->assertSame(['Ist Kosten', 'Projektname Originalsprache', 'KTR'], $this->cells($aggregated, 'th'));
        $this->assertSame('Hamlet', $this->cells($aggregated, 'td')[1]);

        $detailed = (new DetailedBudgetsByBudgetDeadlineExport(
            '2026-01-01',
            '2026-12-31',
            false,
            null,
            ['booking_text', 'project_name']
        ))->view()->render();
        $this->assertSame(['Buchungstext', 'Projektname Originalsprache'], $this->cells($detailed, 'th'));
    }

    #[Test]
    public function detailed_export_shows_the_booking_text_only_on_sage_rows(): void
    {
        $this->makeBudgetProject();

        $html = (new DetailedBudgetsByBudgetDeadlineExport('2026-01-01', '2026-12-31'))->view()->render();

        $headings = $this->cells($html, 'th');
        $this->assertSame('KTR', $headings[0]);
        $this->assertSame('Buchungstext', end($headings));
        $this->assertContains('Ist Kosten', $headings);
        $this->assertContains('Ist Ergebnis', $headings);
        $this->assertContains('Vorschau Ergebnis', $headings);
        $this->assertContains('Varianz Kosten', $headings);

        $forecastRow = array_combine($headings, $this->cells($html, 'td', 0));
        $sageRow = array_combine($headings, $this->cells($html, 'td', 1));
        $this->assertSame('', $forecastRow['Buchungstext']);
        $this->assertSame('Rechnung Tischlerei Nord', $sageRow['Buchungstext']);
        $this->assertEquals(250.5, $sageRow['Ist Kosten']);
        // Varianz = Ist − Vorschau steht auf der Budgetzeile, wie im aggregierten Export; die
        // Buchungszeile bleibt leer, damit die Spaltensumme stimmt
        $this->assertEquals(-749.5, $forecastRow['Varianz Kosten']);
        $this->assertEquals(0, $forecastRow['Varianz Erlöse']);
        $this->assertEquals(749.5, $forecastRow['Varianz Ergebnis']);
        $this->assertSame('', $sageRow['Varianz Kosten']);
        $this->assertSame('', $sageRow['Varianz Ergebnis']);
    }

    #[Test]
    public function projects_without_a_budget_table_are_skipped(): void
    {
        $this->actingAsAdmin();
        Project::factory()->create(['budget_deadline' => '2026-06-15']);

        $this->get($this->exportRoute(['type' => 0]))->assertOk();
        $this->get($this->exportRoute(['type' => 1]))->assertOk();
    }
}
