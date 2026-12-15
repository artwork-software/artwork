<?php

namespace Tests\Feature\Modules\Budget;

use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\SageNotAssignedDataService;
use Artwork\Modules\CostCenter\Models\CostCenter;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectTabSageInvoiceOverviewService;
use Artwork\Modules\Sage100\Clients\SageClient;
use Artwork\Modules\Sage100\Clients\SageClientFactory;
use Artwork\Modules\Sage100\Services\Sage100Service;
use Artwork\Modules\SageApiSettings\Models\SageApiSettings;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Kundenmeldung 12/2026: Die Einzelbuchungen einer Sammelbuchung müssen mit ihr verbunden bleiben,
 * egal ob die Sammelbuchung von Hand oder vom Import einer Budgetzeile zugeordnet wurde.
 */
final class SageCollectiveBookingImportTest extends FeatureTestCase
{
    private const string KST_TRAEGER = 'KTR-4711';

    private Project $project;

    private Table $table;

    private SubPosition $subPosition;

    /** @var array<int, Column> */
    private array $columns = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();

        config(['services.sage.enabled' => true]);
        SageApiSettings::query()->create([
            'host' => 'https://sage.example',
            'endpoint' => '/api',
            'user' => 'sage',
            'password' => 'secret',
            'enabled' => true,
        ]);

        $this->project = Project::factory()->create([
            'cost_center_id' => CostCenter::factory()->create(['name' => self::KST_TRAEGER])->id,
        ]);
        $this->table = Table::factory()->create(['project_id' => $this->project->id, 'is_template' => false]);
        $mainPosition = MainPosition::factory()->create(['table_id' => $this->table->id]);
        $this->subPosition = SubPosition::factory()->create(['main_position_id' => $mainPosition->id]);

        foreach (['KTO', 'KST', 'Beschreibung'] as $position => $name) {
            $this->columns[] = Column::factory()->create([
                'table_id' => $this->table->id,
                'name' => $name,
                'position' => $position,
            ]);
        }
        $this->columns[] = Column::factory()->create([
            'table_id' => $this->table->id,
            'name' => 'Sage Abgleich',
            'type' => 'sage',
            'position' => 3,
        ]);
    }

    #[Test]
    public function first_import_assigns_the_collective_booking_as_a_whole_to_the_matching_budget_row(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');

        $this->import($this->collectiveItems());

        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());

        $parent = SageAssignedData::query()->where('is_collective_booking', true)->sole();
        $this->assertSame($sageCell->id, $parent->column_cell_id);
        $this->assertEqualsWithDelta(15.74, (float) $parent->buchungsbetrag, 0.001);
        $this->assertChildren($parent, [3.24, 12.50]);

        // Die Zelle trägt die Sammelbuchung genau einmal, nicht zusätzlich die Einzelbuchungen
        $this->assertSame(1, $sageCell->sageAssignedData()->count());

        $row = $this->overviewRows()[0];
        $this->assertSame(ProjectTabSageInvoiceOverviewService::SOURCE_ASSIGNED, $row['source']);
        $this->assertCount(2, $row['find_children']);
    }

    #[Test]
    public function first_import_without_matching_budget_row_keeps_children_below_the_unassigned_parent(): void
    {
        $this->import($this->collectiveItems());

        $this->assertSame(0, SageAssignedData::query()->count());

        $parent = SageNotAssignedData::query()->where('is_collective_booking', true)->sole();
        $this->assertSame($this->project->id, $parent->project_id);
        $this->assertEqualsWithDelta(15.74, (float) $parent->buchungsbetrag, 0.001);
        $this->assertChildren($parent, [3.24, 12.50]);
    }

    #[Test]
    public function children_stay_visible_after_dragging_onto_a_budget_row_and_importing_again(): void
    {
        $this->import($this->collectiveItems());

        // Die Zeile entsteht erst nach dem ersten Import, die Sammelbuchung wird von Hand darauf gezogen
        $sageCell = $this->createBudgetRow('4000', '100');
        app(SageNotAssignedDataService::class)->moveSageData(
            SageNotAssignedData::query()->where('is_collective_booking', true)->sole(),
            $sageCell
        );

        $parent = SageAssignedData::query()->whereNull('parent_booking_id')->sole();
        $this->assertTrue((bool) $parent->is_collective_booking);
        $this->assertChildren($parent, [3.24, 12.50]);
        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());

        $this->import($this->collectiveItems());
        $this->import($this->collectiveItems());

        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
        $this->assertSame(3, SageAssignedData::query()->count());

        $parent = SageAssignedData::query()->whereNull('parent_booking_id')->sole();
        $this->assertSame($sageCell->id, $parent->column_cell_id);
        $this->assertEqualsWithDelta(15.74, (float) $parent->buchungsbetrag, 0.001);
        $this->assertChildren($parent, [3.24, 12.50]);
        $this->assertSame(1, $sageCell->sageAssignedData()->count());

        $rows = $this->overviewRows();
        $this->assertCount(1, $rows);
        $this->assertSame(ProjectTabSageInvoiceOverviewService::SOURCE_ASSIGNED, $rows[0]['source']);
        $this->assertCount(2, $rows[0]['find_children']);
    }

    #[Test]
    public function import_takes_over_changed_single_bookings_of_an_assigned_collective_booking(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');
        $this->import($this->collectiveItems());

        $items = $this->collectiveItems();
        $items[1]['Buchungsbetrag'] = 20.00;
        $items[] = $this->item(['Buchungsbetrag' => 1.00, 'Buchungstext' => 'Einzelbuchung 3']);
        $this->import($items);

        $parent = SageAssignedData::query()->whereNull('parent_booking_id')->sole();
        $this->assertSame($sageCell->id, $parent->column_cell_id);
        $this->assertEqualsWithDelta(24.24, (float) $parent->buchungsbetrag, 0.001);
        $this->assertChildren($parent, [3.24, 20.00, 1.00]);
    }

    #[Test]
    public function import_repairs_bookings_that_older_versions_split_across_both_tables(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');

        // Altzustand Fall 2: Sammelbuchung nicht zugeordnet, Einzelbuchungen einzeln in der Budgetzeile
        $staleParent = SageNotAssignedData::query()->create($this->bookingAttributes([
            'project_id' => $this->project->id,
            'buchungsbetrag' => 15.74,
            'is_collective_booking' => true,
        ]));
        foreach ([3.24, 12.50] as $amount) {
            SageAssignedData::query()->create($this->bookingAttributes([
                'column_cell_id' => $sageCell->id,
                'buchungsbetrag' => $amount,
                'parent_booking_id' => $staleParent->id,
            ]));
        }

        $this->import($this->collectiveItems());

        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
        $parent = SageAssignedData::query()->whereNull('parent_booking_id')->sole();
        $this->assertTrue((bool) $parent->is_collective_booking);
        $this->assertSame($sageCell->id, $parent->column_cell_id);
        $this->assertChildren($parent, [3.24, 12.50]);
        $this->assertSame(1, $sageCell->sageAssignedData()->count());
    }

    #[Test]
    public function import_repairs_a_dragged_collective_booking_that_lost_its_flag(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');

        // Altzustand Fall 1: beim Ziehen ging das Kennzeichen verloren, der nächste Import legte die
        // Sammelbuchung neu als "nicht zugeordnet" an und hängte die Einzelbuchungen in die Zeile
        SageAssignedData::query()->create($this->bookingAttributes([
            'column_cell_id' => $sageCell->id,
            'buchungsbetrag' => 15.74,
        ]));
        $staleParent = SageNotAssignedData::query()->create($this->bookingAttributes([
            'project_id' => $this->project->id,
            'buchungsbetrag' => 15.74,
            'is_collective_booking' => true,
        ]));
        foreach ([3.24, 12.50] as $amount) {
            SageAssignedData::query()->create($this->bookingAttributes([
                'column_cell_id' => $sageCell->id,
                'buchungsbetrag' => $amount,
                'parent_booking_id' => $staleParent->id,
            ]));
        }

        $this->import($this->collectiveItems());

        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
        $this->assertSame(3, SageAssignedData::query()->count());
        $parent = SageAssignedData::query()->whereNull('parent_booking_id')->sole();
        $this->assertTrue((bool) $parent->is_collective_booking);
        $this->assertChildren($parent, [3.24, 12.50]);
        $this->assertSame(1, $sageCell->sageAssignedData()->count());
    }

    #[Test]
    public function repair_merges_single_bookings_of_one_budget_row_with_their_unassigned_parent(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');
        $this->createSplitLegacyState($sageCell, $sageCell);

        $this->artisan('artwork:repair-sage-collective-bookings', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(1, SageNotAssignedData::query()->count());
        $this->assertSame(2, $sageCell->sageAssignedData()->count());

        $this->artisan('artwork:repair-sage-collective-bookings')->assertSuccessful();

        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
        $parent = SageAssignedData::query()->whereNull('parent_booking_id')->sole();
        $this->assertTrue((bool) $parent->is_collective_booking);
        $this->assertSame($sageCell->id, $parent->column_cell_id);
        $this->assertEqualsWithDelta(15.74, (float) $parent->buchungsbetrag, 0.001);
        $this->assertChildren($parent, [3.24, 12.50]);
        $this->assertSame(1, $sageCell->sageAssignedData()->count());

        // Ein zweiter Lauf und ein späterer Import lassen den reparierten Stand unverändert
        $this->artisan('artwork:repair-sage-collective-bookings')->assertSuccessful();
        $this->import($this->collectiveItems());
        $this->assertSame(3, SageAssignedData::query()->count());
        $this->assertSame($parent->id, SageAssignedData::query()->whereNull('parent_booking_id')->sole()->id);
    }

    #[Test]
    public function repair_restores_a_dragged_collective_booking_that_lost_its_flag(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');
        $formerParent = SageAssignedData::query()->create($this->bookingAttributes([
            'column_cell_id' => $sageCell->id,
            'buchungsbetrag' => 15.74,
        ]));
        $this->createSplitLegacyState($sageCell, $sageCell);

        $this->artisan('artwork:repair-sage-collective-bookings')->assertSuccessful();

        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
        $this->assertSame(3, SageAssignedData::query()->count());
        $this->assertTrue((bool) $formerParent->refresh()->is_collective_booking);
        $this->assertChildren($formerParent, [3.24, 12.50]);
        $this->assertSame(1, $sageCell->sageAssignedData()->count());
    }

    #[Test]
    public function repair_reattaches_orphaned_single_bookings_after_dragging_without_a_later_import(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');

        // Altes Ziehen: Sammelbuchung ohne Kennzeichen in der Zeile, Einzelbuchungen verwaist zurückgelassen
        $formerParent = SageAssignedData::query()->create($this->bookingAttributes([
            'column_cell_id' => $sageCell->id,
            'buchungsbetrag' => 15.74,
        ]));
        foreach ([3.24, 12.50] as $amount) {
            SageNotAssignedData::query()->create($this->bookingAttributes([
                'project_id' => $this->project->id,
                'buchungsbetrag' => $amount,
                'parent_booking_id' => 999999,
            ]));
        }

        $this->artisan('artwork:repair-sage-collective-bookings')->assertSuccessful();

        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
        $this->assertTrue((bool) $formerParent->refresh()->is_collective_booking);
        $this->assertChildren($formerParent, [3.24, 12.50]);
    }

    #[Test]
    public function repair_leaves_single_bookings_in_different_budget_rows_untouched(): void
    {
        $firstCell = $this->createBudgetRow('4000', '100');
        $secondCell = $this->createBudgetRow('4000', '200');
        $this->createSplitLegacyState($firstCell, $secondCell);

        $this->artisan('artwork:repair-sage-collective-bookings')
            ->expectsOutputToContain('Skipped')
            ->assertSuccessful();

        $this->assertSame(1, SageNotAssignedData::query()->count());
        $this->assertSame(1, $firstCell->sageAssignedData()->count());
        $this->assertSame(1, $secondCell->sageAssignedData()->count());
    }

    #[Test]
    public function repair_does_not_change_intact_collective_bookings(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');
        $this->import($this->collectiveItems());
        $this->import(array_map(
            fn (array $item): array => array_merge($item, ['ID' => 701, 'KstStelle' => '999']),
            $this->collectiveItems()
        ));
        $before = [
            SageAssignedData::query()->orderBy('id')->get()->toArray(),
            SageNotAssignedData::query()->orderBy('id')->get()->toArray(),
        ];

        $this->artisan('artwork:repair-sage-collective-bookings')
            ->expectsOutputToContain('2 collective booking(s) checked, 0 repaired, 0 skipped.')
            ->assertSuccessful();

        $this->assertSame($before, [
            SageAssignedData::query()->orderBy('id')->get()->toArray(),
            SageNotAssignedData::query()->orderBy('id')->get()->toArray(),
        ]);
        $this->assertSame(1, $sageCell->sageAssignedData()->count());
    }

    #[Test]
    public function children_of_another_booking_with_the_same_parent_id_are_not_touched(): void
    {
        // IDs der beiden Tabellen können kollidieren: fremde Einzelbuchungen dürfen nicht verschwinden
        $otherCell = $this->createBudgetRow('5000', '200');
        $otherParent = SageAssignedData::query()->create($this->bookingAttributes([
            'column_cell_id' => $otherCell->id,
            'sage_id' => 555,
            'is_collective_booking' => true,
        ]));
        SageAssignedData::query()->create($this->bookingAttributes([
            'sage_id' => 555,
            'parent_booking_id' => $otherParent->id,
        ]));

        $this->import($this->collectiveItems());
        $this->import($this->collectiveItems());

        $this->assertSame(1, $otherParent->findChildren()->count());
    }

    #[Test]
    public function regular_bookings_are_still_assigned_to_the_matching_budget_row(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');

        $this->import([$this->item(['ID' => 800, 'Buchungsbetrag' => 9.99])]);

        $booking = SageAssignedData::query()->sole();
        $this->assertSame($sageCell->id, $booking->column_cell_id);
        $this->assertFalse((bool) $booking->is_collective_booking);
        $this->assertNull($booking->parent_booking_id);
    }

    /**
     * Altzustand: Sammelbuchung nicht zugeordnet, ihre beiden Einzelbuchungen einzeln in Budgetzeilen.
     */
    private function createSplitLegacyState(ColumnCell $firstCell, ColumnCell $secondCell): void
    {
        $staleParent = SageNotAssignedData::query()->create($this->bookingAttributes([
            'project_id' => $this->project->id,
            'buchungsbetrag' => 15.74,
            'is_collective_booking' => true,
        ]));
        foreach ([[3.24, $firstCell], [12.50, $secondCell]] as [$amount, $cell]) {
            SageAssignedData::query()->create($this->bookingAttributes([
                'column_cell_id' => $cell->id,
                'buchungsbetrag' => $amount,
                'parent_booking_id' => $staleParent->id,
            ]));
        }
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private function import(array $items): void
    {
        $client = $this->createMock(SageClient::class);
        $client->method('getData')->willReturn($items);
        $factory = $this->createMock(SageClientFactory::class);
        $factory->method('createClient')->willReturn($client);
        $this->app->instance(SageClientFactory::class, $factory);
        $this->app->forgetInstance(Sage100Service::class);

        $this->app->make(Sage100Service::class)->importDataToBudget(null, null);
    }

    /**
     * Sammelbuchung über 15,74 € aus zwei Einzelbuchungen auf demselben Konto und derselben Kostenstelle.
     *
     * @return array<int, array<string, mixed>>
     */
    private function collectiveItems(): array
    {
        return [
            $this->item(['Buchungsbetrag' => 3.24, 'Buchungstext' => 'Einzelbuchung 1']),
            $this->item(['Buchungsbetrag' => 12.50, 'Buchungstext' => 'Einzelbuchung 2']),
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function item(array $overrides = []): array
    {
        return array_merge([
            'ID' => 700,
            'Tan' => 1,
            'Periode' => 202612,
            'KtoHaben' => '1600',
            'Kreditor' => 'Kreditor',
            'Buchungstext' => 'Rechnung',
            'Buchungsbetrag' => 10.00,
            'Belegnummer' => 'RE-700',
            'Belegdatum' => '2026-12-01',
            'KtoSoll' => '4000',
            'SaKto' => '',
            'KstTraeger' => self::KST_TRAEGER,
            'KstStelle' => '100',
            'Buchungsdatum' => '2026-12-02',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function bookingAttributes(array $overrides = []): array
    {
        return array_merge([
            'sage_id' => 700,
            'tan' => 1,
            'periode' => 202612,
            'kto_haben' => '1600',
            'kreditor' => 'Kreditor',
            'buchungstext' => 'Rechnung',
            'buchungsbetrag' => 10,
            'belegnummer' => 'RE-700',
            'belegdatum' => '2026-12-01',
            'kto_soll' => '4000',
            'sa_kto' => '',
            'kst_traeger' => self::KST_TRAEGER,
            'kst_stelle' => '100',
            'buchungsdatum' => '2026-12-02',
            'is_collective_booking' => false,
            'parent_booking_id' => null,
        ], $overrides);
    }

    /**
     * Budgetzeile mit KTO und KST in den ersten beiden Spalten; liefert die Sage-Zelle der Zeile.
     */
    private function createBudgetRow(string $kto, string $kst): ColumnCell
    {
        $row = SubPositionRow::factory()->create(['sub_position_id' => $this->subPosition->id]);

        $sageCell = null;
        foreach ($this->columns as $index => $column) {
            $cell = ColumnCell::factory()->create([
                'column_id' => $column->id,
                'sub_position_row_id' => $row->id,
                'value' => match ($index) {
                    0 => $kto,
                    1 => $kst,
                    default => '0,00',
                },
            ]);
            if ($column->type === 'sage') {
                $sageCell = $cell;
            }
        }

        return $sageCell;
    }

    /**
     * @param array<int, float> $expectedAmounts
     */
    private function assertChildren(SageAssignedData|SageNotAssignedData $parent, array $expectedAmounts): void
    {
        $children = $parent->findChildren()->orderBy('id')->get();

        $this->assertEqualsWithDelta(
            $expectedAmounts,
            $children->map(static fn ($child): float => (float) $child->buchungsbetrag)->all(),
            0.001
        );
        // Einzelbuchungen hängen an der Sammelbuchung, nie selbst an einer Budgetzeile
        $this->assertSame([], $children->pluck('column_cell_id')->filter()->all());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function overviewRows(): array
    {
        return app(ProjectTabSageInvoiceOverviewService::class)
            ->buildPayload($this->project->fresh(), auth()->user())['rows'];
    }
}
