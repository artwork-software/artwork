<?php

namespace Tests\Feature\Modules\Budget;

use Artwork\Modules\Budget\Models\BudgetManagementAccount;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\SageAssignedDataService;
use Artwork\Modules\Budget\Services\SageCollectiveBookingRepairService;
use Artwork\Modules\Budget\Services\SageNotAssignedDataService;
use Artwork\Modules\CostCenter\Models\CostCenter;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectTabSageInvoiceOverviewService;
use Artwork\Modules\Sage100\Clients\SageClient;
use Artwork\Modules\Sage100\Clients\SageClientFactory;
use Artwork\Modules\Sage100\Services\Sage100Service;
use Artwork\Modules\SageApiSettings\Models\SageApiSettings;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Kundenmeldung 12/2026: Eine in Sage aufgeteilte Rechnung (Sammelbuchung, mehrere Zeilen mit derselben
 * Sage-ID) erscheint im Budget nur mit ihren Einzelbuchungen. Jede Einzelbuchung wird einzeln zugeordnet,
 * behält beim erneuten Import ihren Betrag und ihre Zuordnung, und Soll oder Haben ergibt sich aus der
 * Kontenpflege.
 */
final class SageCollectiveBookingImportTest extends FeatureTestCase
{
    private const string KST_TRAEGER = 'KTR-4711';

    private Project $project;

    private Table $table;

    private SubPosition $subPosition;

    private SubPosition $earningsSubPosition;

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
        $earningsPosition = MainPosition::factory()->create([
            'table_id' => $this->table->id,
            'type' => 'BUDGET_TYPE_EARNING',
        ]);
        $this->earningsSubPosition = SubPosition::factory()->create(['main_position_id' => $earningsPosition->id]);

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
    public function regular_bookings_are_still_assigned_to_the_matching_budget_row(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');

        $this->import([$this->item(['ID' => 800, 'Buchungsbetrag' => 9.99])]);

        $booking = SageAssignedData::query()->sole();
        $this->assertSame($sageCell->id, $booking->column_cell_id);
        $this->assertFalse($booking->part_of_collective_booking);
        $this->assertSame('debit', $booking->booking_type);
        $this->assertSame(0, SageNotAssignedData::query()->count());
    }

    #[Test]
    public function every_part_of_a_split_invoice_is_assigned_to_its_own_budget_row_without_a_parent(): void
    {
        $firstCell = $this->createBudgetRow('4000', '100');
        $secondCell = $this->createBudgetRow('4100', '200');

        $this->import($this->splitInvoice());

        $bookings = SageAssignedData::query()->orderBy('id')->get();
        $this->assertCount(2, $bookings);
        $this->assertSame([$firstCell->id, $secondCell->id], $bookings->pluck('column_cell_id')->all());
        $this->assertEqualsWithDelta([5950.52, 700.00], $this->amounts($bookings), 0.001);
        $this->assertTrue($bookings->every(fn (SageAssignedData $booking): bool =>
            $booking->part_of_collective_booking
            && !$booking->is_collective_booking
            && $booking->parent_booking_id === null));
        // Die Sammelbuchung selbst erscheint nicht mehr unter „Projektbezogene Sage-Daten“
        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
    }

    #[Test]
    public function parts_with_the_same_account_and_cost_center_are_assigned_one_by_one_to_the_same_row(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');

        $this->import([
            $this->item(['Buchungsbetrag' => 3.24, 'Buchungstext' => 'Einzelbuchung 1']),
            $this->item(['Buchungsbetrag' => 12.50, 'Buchungstext' => 'Einzelbuchung 2']),
        ]);

        $bookings = SageAssignedData::query()->orderBy('id')->get();
        $this->assertEqualsWithDelta([3.24, 12.50], $this->amounts($bookings), 0.001);
        $this->assertSame([$sageCell->id], $bookings->pluck('column_cell_id')->unique()->all());
        $this->assertEqualsWithDelta(15.74, (float) $sageCell->fresh()->sage_value, 0.001);
        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
    }

    #[Test]
    public function only_parts_without_a_matching_row_stay_in_the_project_related_sage_data(): void
    {
        $firstCell = $this->createBudgetRow('4000', '100');

        $this->import($this->splitInvoice());

        $assigned = SageAssignedData::query()->sole();
        $this->assertSame($firstCell->id, $assigned->column_cell_id);
        $unassigned = SageNotAssignedData::query()->sole();
        $this->assertSame($this->project->id, $unassigned->project_id);
        $this->assertEqualsWithDelta(700.00, (float) $unassigned->buchungsbetrag, 0.001);
        $this->assertTrue($unassigned->part_of_collective_booking);
        $this->assertFalse((bool) $unassigned->is_collective_booking);
    }

    /**
     * Kundenmeldung: Nach dem zweiten Import hatten beide Teile einer aufgeteilten Rechnung 700,00 €.
     */
    #[Test]
    public function importing_again_keeps_the_amount_of_every_part(): void
    {
        $this->createBudgetRow('4000', '100');
        $this->createBudgetRow('4100', '200');

        $this->import($this->splitInvoice());
        $this->import($this->splitInvoice());
        $this->import(array_reverse($this->splitInvoice()));

        $bookings = SageAssignedData::query()->orderBy('id')->get();
        $this->assertEqualsWithDelta([5950.52, 700.00], $this->amounts($bookings), 0.001);
        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
    }

    #[Test]
    public function importing_again_keeps_a_manual_assignment(): void
    {
        $this->createBudgetRow('4000', '100');
        $otherCell = $this->createBudgetRow('9999', '999');
        $this->import($this->splitInvoice());
        $manual = SageNotAssignedData::query()->sole();
        $manual = app(SageAssignedDataService::class)
            ->createFromSageNotAssignedData($otherCell->id, $manual);

        $this->import($this->splitInvoice());

        $this->assertSame($otherCell->id, $manual->fresh()->column_cell_id);
        $this->assertSame(2, SageAssignedData::query()->count());
        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
    }

    #[Test]
    public function a_changed_amount_updates_the_part_in_place(): void
    {
        $this->createBudgetRow('4000', '100');
        $this->createBudgetRow('4100', '200');
        $this->import($this->splitInvoice());
        $ids = SageAssignedData::query()->orderBy('id')->pluck('id')->all();

        $items = $this->splitInvoice();
        $items[1]['Buchungsbetrag'] = 750.00;
        $this->import($items);

        $bookings = SageAssignedData::query()->orderBy('id')->get();
        $this->assertSame($ids, $bookings->pluck('id')->all());
        $this->assertEqualsWithDelta([5950.52, 750.00], $this->amounts($bookings), 0.001);
    }

    #[Test]
    public function parts_that_sage_no_longer_delivers_are_removed_and_new_ones_added(): void
    {
        $firstCell = $this->createBudgetRow('4000', '100');
        $this->import([
            $this->item(['Buchungsbetrag' => 3.24]),
            $this->item(['Buchungsbetrag' => 12.50]),
        ]);

        // In Sage neu aufgeteilt: statt 3,24 + 12,50 jetzt 10,00 + 5,00 + 0,74
        $this->import([
            $this->item(['Buchungsbetrag' => 10.00]),
            $this->item(['Buchungsbetrag' => 5.00]),
            $this->item(['Buchungsbetrag' => 0.74]),
        ]);

        $bookings = SageAssignedData::query()->orderBy('buchungsbetrag')->get();
        $this->assertEqualsWithDelta([0.74, 5.00, 10.00], $this->amounts($bookings), 0.001);
        $this->assertEqualsWithDelta(15.74, (float) $firstCell->fresh()->sage_value, 0.001);
    }

    #[Test]
    public function parts_of_another_cost_bearer_are_not_removed_by_an_import_that_does_not_contain_them(): void
    {
        $this->import([
            $this->item(['Buchungsbetrag' => 10.00]),
            $this->item(['Buchungsbetrag' => 20.00, 'KstTraeger' => 'KTR-OTHER']),
        ]);

        $this->import([$this->item(['Buchungsbetrag' => 10.00])]);

        $this->assertEqualsWithDelta(
            [10.00, 20.00],
            $this->amounts(SageNotAssignedData::query()->orderBy('buchungsbetrag')->get()),
            0.001
        );
    }

    #[Test]
    public function a_possibly_truncated_last_invoice_of_a_limited_import_removes_nothing(): void
    {
        $this->createBudgetRow('4000', '100');
        $this->createBudgetRow('4100', '200');
        $this->import($this->splitInvoice());

        $this->import([$this->splitInvoice()[0]], 1);

        $this->assertSame(2, SageAssignedData::query()->count());
    }

    #[Test]
    public function a_booking_whose_credit_account_is_in_the_account_management_is_a_credit_booking(): void
    {
        BudgetManagementAccount::factory()->create(['account_number' => '8400']);
        $costCell = $this->createBudgetRow('8400', '100');
        $earningsCell = $this->createBudgetRow('8400', '100', $this->earningsSubPosition);

        $this->import([$this->item(['KtoSoll' => '10001', 'KtoHaben' => '8400', 'Buchungsbetrag' => 250.00])]);

        $booking = SageAssignedData::query()->sole();
        $this->assertSame('credit', $booking->booking_type);
        $this->assertSame('8400', $booking->booking_account);
        $this->assertSame('8400', $booking->kto);
        // Haben-Buchungen gehören in die Einnahmen-Tabelle, auch wenn eine Ausgabenzeile dasselbe KTO hat
        $this->assertSame($earningsCell->id, $booking->column_cell_id);
        $this->assertNotSame($costCell->id, $booking->column_cell_id);
        $this->assertEqualsWithDelta(-250.00, $booking->signed_amount, 0.001);
    }

    #[Test]
    public function a_credit_booking_without_earnings_row_stays_unassigned(): void
    {
        BudgetManagementAccount::factory()->create(['account_number' => '8400']);
        $this->createBudgetRow('8400', '100');

        $this->import([$this->item(['KtoSoll' => '10001', 'KtoHaben' => '8400'])]);

        $this->assertSame(0, SageAssignedData::query()->count());
        $this->assertSame('credit', SageNotAssignedData::query()->sole()->booking_type);
    }

    /**
     * Kundenmeldung 12/2026: dasselbe Konto als Ausgabenzeile und als Einnahmenzeile (Erstattungen).
     * Soll-Buchungen blieben unzugeordnet, weil zwei Zeilen passten.
     */
    #[Test]
    public function a_debit_booking_goes_to_the_cost_row_when_an_earnings_row_has_the_same_account(): void
    {
        BudgetManagementAccount::factory()->create(['account_number' => '4000']);
        $costCell = $this->createBudgetRow('4000', '100');
        $earningsCell = $this->createBudgetRow('4000', '100', $this->earningsSubPosition);

        $this->import([
            $this->item(['ID' => 811, 'Buchungsbetrag' => 90.00]),
            $this->item(['ID' => 812, 'KtoSoll' => '10001', 'KtoHaben' => '4000', 'Buchungsbetrag' => 30.00]),
        ]);

        $this->assertSame(0, SageNotAssignedData::query()->count());
        $debit = SageAssignedData::query()->where('sage_id', 811)->sole();
        $this->assertSame('debit', $debit->booking_type);
        $this->assertSame($costCell->id, $debit->column_cell_id);
        $credit = SageAssignedData::query()->where('sage_id', 812)->sole();
        $this->assertSame('credit', $credit->booking_type);
        $this->assertSame($earningsCell->id, $credit->column_cell_id);
    }

    #[Test]
    public function a_debit_booking_without_recognized_account_also_prefers_the_cost_row(): void
    {
        $costCell = $this->createBudgetRow('4000', '100');
        $this->createBudgetRow('4000', '100', $this->earningsSubPosition);

        $this->import([$this->item()]);

        $this->assertSame($costCell->id, SageAssignedData::query()->sole()->column_cell_id);
    }

    #[Test]
    public function a_debit_booking_with_two_matching_cost_rows_stays_unassigned(): void
    {
        $this->createBudgetRow('4000', '100');
        $this->createBudgetRow('4000', '100');
        $this->createBudgetRow('4000', '100', $this->earningsSubPosition);

        $this->import([$this->item()]);

        $this->assertSame(0, SageAssignedData::query()->count());
        $this->assertSame(1, SageNotAssignedData::query()->count());
    }

    #[Test]
    public function a_debit_booking_without_cost_row_is_still_assigned_to_a_single_earnings_row(): void
    {
        $earningsCell = $this->createBudgetRow('4000', '100', $this->earningsSubPosition);

        $this->import([$this->item()]);

        $this->assertSame($earningsCell->id, SageAssignedData::query()->sole()->column_cell_id);
    }

    #[Test]
    public function a_booking_whose_debit_account_is_in_the_account_management_uses_it_as_booking_account(): void
    {
        BudgetManagementAccount::factory()->create(['account_number' => '4000']);
        $sageCell = $this->createBudgetRow('4000', '100');

        $this->import([$this->item(['SaKto' => '7777'])]);

        $booking = SageAssignedData::query()->sole();
        $this->assertSame('debit', $booking->booking_type);
        $this->assertSame('4000', $booking->booking_account);
        // Das erkannte Buchungskonto gilt vor dem Sachkonto
        $this->assertSame('4000', $booking->kto);
        $this->assertSame($sageCell->id, $booking->column_cell_id);
    }

    #[Test]
    public function leading_zeros_are_ignored_for_account_management_and_budget_row(): void
    {
        BudgetManagementAccount::factory()->create(['account_number' => '03002']);
        $earningsCell = $this->createBudgetRow('03002', '100', $this->earningsSubPosition);

        $this->import([$this->item(['KtoSoll' => '10001', 'KtoHaben' => '3002'])]);

        $booking = SageAssignedData::query()->sole();
        $this->assertSame('credit', $booking->booking_type);
        $this->assertSame($earningsCell->id, $booking->column_cell_id);
    }

    #[Test]
    public function with_both_or_none_of_the_accounts_in_the_account_management_nothing_changes(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');

        $this->import([$this->item(['ID' => 801])]);
        BudgetManagementAccount::factory()->create(['account_number' => '4000']);
        BudgetManagementAccount::factory()->create(['account_number' => '1600']);
        $this->import([$this->item(['ID' => 802])]);

        $bookings = SageAssignedData::query()->orderBy('id')->get();
        $this->assertCount(2, $bookings);
        foreach ($bookings as $booking) {
            $this->assertSame('debit', $booking->booking_type);
            $this->assertNull($booking->booking_account);
            $this->assertSame('4000', $booking->kto);
            $this->assertSame($sageCell->id, $booking->column_cell_id);
        }
    }

    /**
     * Stand beim Kunden: Sammelbuchung unter „Projektbezogene Sage-Daten“, Einzelbuchungen einzeln in
     * Budgetzeilen.
     */
    #[Test]
    public function import_dissolves_a_parent_that_older_versions_kept_next_to_its_assigned_parts(): void
    {
        $firstCell = $this->createBudgetRow('4000', '100');
        $secondCell = $this->createBudgetRow('4000', '200');
        $this->createSplitLegacyState($firstCell, $secondCell);

        $this->import([
            $this->item(['Buchungsbetrag' => 3.24]),
            $this->item(['Buchungsbetrag' => 12.50, 'KstStelle' => '200']),
        ]);

        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
        $bookings = SageAssignedData::query()->orderBy('id')->get();
        $this->assertEqualsWithDelta([3.24, 12.50], $this->amounts($bookings), 0.001);
        $this->assertSame([$firstCell->id, $secondCell->id], $bookings->pluck('column_cell_id')->all());
        $this->assertTrue($bookings->every(fn (SageAssignedData $booking): bool =>
            $booking->parent_booking_id === null && $booking->part_of_collective_booking));
    }

    #[Test]
    public function repair_dissolves_a_parent_that_older_versions_kept_next_to_its_assigned_parts(): void
    {
        $firstCell = $this->createBudgetRow('4000', '100');
        $secondCell = $this->createBudgetRow('4000', '200');
        $this->createSplitLegacyState($firstCell, $secondCell);

        $report = app(SageCollectiveBookingRepairService::class)->repair();

        $this->assertSame(1, $report['dissolved']);
        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
        $bookings = SageAssignedData::query()->orderBy('id')->get();
        $this->assertSame([$firstCell->id, $secondCell->id], $bookings->pluck('column_cell_id')->all());
        $this->assertTrue($bookings->every(fn (SageAssignedData $booking): bool =>
            $booking->parent_booking_id === null && $booking->part_of_collective_booking));
    }

    #[Test]
    public function an_undissolved_parent_cannot_be_assigned_to_a_budget_row(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');
        $parent = SageNotAssignedData::query()->create($this->bookingAttributes([
            'project_id' => $this->project->id,
            'is_collective_booking' => true,
        ]));

        $this->app->make(SageNotAssignedDataService::class)->moveSageData($parent, $sageCell);

        $this->assertSame(0, SageAssignedData::query()->count());
        $this->assertNotNull($parent->fresh());
    }

    /**
     * Kundenmeldung: Die Sammelbuchung ließ sich zusätzlich in eine Zeile ziehen und zählte dort doppelt.
     */
    #[Test]
    public function repair_removes_a_dragged_parent_that_counted_twice(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');
        $parent = SageAssignedData::query()->create($this->bookingAttributes([
            'column_cell_id' => $sageCell->id,
            'buchungsbetrag' => 15.74,
            'is_collective_booking' => true,
        ]));
        foreach ([3.24, 12.50] as $amount) {
            SageAssignedData::query()->create($this->bookingAttributes([
                'column_cell_id' => $sageCell->id,
                'buchungsbetrag' => $amount,
                'parent_booking_id' => $parent->id,
            ]));
        }

        app(SageCollectiveBookingRepairService::class)->repair();

        $this->assertDatabaseMissing('sage_assigned_data', ['id' => $parent->id]);
        $this->assertEqualsWithDelta(15.74, (float) $sageCell->fresh()->sage_value, 0.001);
    }

    /**
     * Zwischenstand aus dev/staging: Sammelbuchung als Ganzes an einer Zeile, Einzelbuchungen ohne Zeile.
     */
    #[Test]
    public function repair_gives_parts_without_row_the_row_of_their_parent(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');
        $parent = SageAssignedData::query()->create($this->bookingAttributes([
            'column_cell_id' => $sageCell->id,
            'buchungsbetrag' => 15.74,
            'is_collective_booking' => true,
        ]));
        foreach ([3.24, 12.50] as $amount) {
            SageAssignedData::query()->create($this->bookingAttributes([
                'column_cell_id' => null,
                'buchungsbetrag' => $amount,
                'parent_booking_id' => $parent->id,
            ]));
        }

        app(SageCollectiveBookingRepairService::class)->repair();

        $bookings = SageAssignedData::query()->orderBy('id')->get();
        $this->assertEqualsWithDelta([3.24, 12.50], $this->amounts($bookings), 0.001);
        $this->assertSame([$sageCell->id], $bookings->pluck('column_cell_id')->unique()->all());
        $this->assertFalse($bookings->contains('is_collective_booking', true));
    }

    #[Test]
    public function repair_keeps_parts_below_an_unassigned_parent_in_the_project_related_sage_data(): void
    {
        $parent = SageNotAssignedData::query()->create($this->bookingAttributes([
            'project_id' => $this->project->id,
            'buchungsbetrag' => 15.74,
            'is_collective_booking' => true,
        ]));
        foreach ([3.24, 12.50] as $amount) {
            SageNotAssignedData::query()->create($this->bookingAttributes([
                'buchungsbetrag' => $amount,
                'parent_booking_id' => $parent->id,
            ]));
        }

        app(SageCollectiveBookingRepairService::class)->repair();

        $bookings = SageNotAssignedData::withTrashed()->orderBy('id')->get();
        $this->assertEqualsWithDelta([3.24, 12.50], $this->amounts($bookings), 0.001);
        $this->assertSame([$this->project->id], $bookings->pluck('project_id')->unique()->all());
        $this->assertTrue($bookings->every(fn (SageNotAssignedData $booking): bool =>
            $booking->parent_booking_id === null && $booking->part_of_collective_booking));
    }

    #[Test]
    public function repair_determines_debit_or_credit_of_existing_bookings_and_assigns_what_fits_now(): void
    {
        BudgetManagementAccount::factory()->create(['account_number' => '08400']);
        $earningsCell = $this->createBudgetRow('8400', '100', $this->earningsSubPosition);
        $costCell = $this->createBudgetRow('4000', '100');
        $income = SageNotAssignedData::query()->create($this->bookingAttributes([
            'sage_id' => 901,
            'project_id' => $this->project->id,
            'kto_soll' => '10001',
            'kto_haben' => '8400',
        ]));
        $expense = SageAssignedData::query()->create($this->bookingAttributes([
            'sage_id' => 902,
            'column_cell_id' => $costCell->id,
        ]));

        $report = app(SageCollectiveBookingRepairService::class)->repair();

        $this->assertSame(1, $report['booking_types']);
        $this->assertSame(1, $report['assigned']);
        $this->assertDatabaseMissing('sage_not_assigned_data', ['id' => $income->id]);
        $assignedIncome = SageAssignedData::query()->where('sage_id', 901)->sole();
        $this->assertSame('credit', $assignedIncome->booking_type);
        $this->assertSame($earningsCell->id, $assignedIncome->column_cell_id);
        $this->assertSame('debit', $expense->fresh()->booking_type);
        $this->assertSame($costCell->id, $expense->fresh()->column_cell_id);
    }

    #[Test]
    public function repair_changes_nothing_in_a_dry_run_and_nothing_on_a_second_run(): void
    {
        $firstCell = $this->createBudgetRow('4000', '100');
        $secondCell = $this->createBudgetRow('4000', '200');
        $this->createSplitLegacyState($firstCell, $secondCell);

        $dryRun = app(SageCollectiveBookingRepairService::class)->repair(true);
        $this->assertSame(1, $dryRun['dissolved']);
        $this->assertSame(1, SageNotAssignedData::query()->where('is_collective_booking', true)->count());

        app(SageCollectiveBookingRepairService::class)->repair();
        $second = app(SageCollectiveBookingRepairService::class)->repair();

        $this->assertSame(0, $second['dissolved']);
        $this->assertSame(0, $second['booking_types']);
        $this->assertSame(2, SageAssignedData::query()->count());
    }

    /**
     * Kundenmeldung: „In den Papierkorb verschieben“ löschte alle anderen Buchungen derselben Rechnung und
     * legte die Buchung unter „Globale Sage-Daten“ ab.
     */
    #[Test]
    public function removing_the_assignment_moves_only_this_part_back_to_the_project_related_sage_data(): void
    {
        $this->createBudgetRow('4000', '100');
        $this->createBudgetRow('4100', '200');
        $this->import($this->splitInvoice());
        [$first, $second] = SageAssignedData::query()->orderBy('id')->get()->all();

        $this->delete(route('sageAssignedData.destroy', $first->id))->assertRedirect();

        $this->assertDatabaseMissing('sage_assigned_data', ['id' => $first->id]);
        $this->assertDatabaseHas('sage_assigned_data', ['id' => $second->id, 'column_cell_id' => $second->column_cell_id]);
        $unassigned = SageNotAssignedData::query()->sole();
        $this->assertSame($this->project->id, $unassigned->project_id);
        $this->assertEqualsWithDelta(5950.52, (float) $unassigned->buchungsbetrag, 0.001);
        $this->assertTrue($unassigned->part_of_collective_booking);
    }

    #[Test]
    public function a_manually_removed_assignment_is_not_restored_by_the_import_or_the_repair_run(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');
        $this->import([$this->item(['ID' => 830])]);
        $this->delete(route('sageAssignedData.destroy', SageAssignedData::query()->sole()->id))->assertRedirect();

        $this->import([$this->item(['ID' => 830, 'Buchungsbetrag' => 12.00])]);
        app(SageCollectiveBookingRepairService::class)->repair();

        $this->assertSame(0, SageAssignedData::query()->count());
        $unassigned = SageNotAssignedData::query()->sole();
        $this->assertTrue($unassigned->assignment_removed_manually);
        // Der Import pflegt die Buchung weiter, nur die Zuordnung bleibt aufgehoben
        $this->assertEqualsWithDelta(12.00, (float) $unassigned->buchungsbetrag, 0.001);

        // Wer die Buchung wieder selbst zuordnet, bekommt eine normale Zuordnung
        $assigned = app(SageAssignedDataService::class)->createFromSageNotAssignedData($sageCell->id, $unassigned);
        $this->import([$this->item(['ID' => 830, 'Buchungsbetrag' => 12.00])]);
        $this->assertSame($sageCell->id, $assigned->fresh()->column_cell_id);
        $this->assertSame(0, SageNotAssignedData::withTrashed()->count());
    }

    #[Test]
    public function deleting_a_budget_row_does_not_block_a_later_automatic_assignment(): void
    {
        $sageCell = $this->createBudgetRow('4000', '100');
        $this->import([$this->item(['ID' => 831])]);

        app(SageAssignedDataService::class)->unassign(SageAssignedData::query()->sole());

        $this->assertFalse(SageNotAssignedData::query()->sole()->assignment_removed_manually);
        $this->import([$this->item(['ID' => 831])]);
        $this->assertSame($sageCell->id, SageAssignedData::query()->sole()->column_cell_id);
    }

    #[Test]
    public function a_part_is_copied_to_the_project_group_and_the_copy_goes_with_the_assignment(): void
    {
        $this->createBudgetRow('4000', '100');
        $groupCell = $this->createGroupWithBudgetRow('4000', '100');

        $this->import([$this->item(['ID' => 810])]);

        $copy = SageAssignedData::query()->where('column_cell_id', $groupCell->id)->sole();
        $this->assertTrue($copy->is_group_copy);
        $original = SageAssignedData::query()->where('is_group_copy', false)->sole();
        // Die Kopie macht aus der Buchung keine Sammelbuchung
        $this->assertFalse($original->part_of_collective_booking);

        $this->import([$this->item(['ID' => 810, 'Buchungsbetrag' => 11.00])]);
        $this->assertEqualsWithDelta(11.00, (float) $copy->fresh()->buchungsbetrag, 0.001);
        $this->assertSame(2, SageAssignedData::query()->count());

        $this->delete(route('sageAssignedData.destroy', $original->id))->assertRedirect();

        $this->assertSame(0, SageAssignedData::query()->count());
        $this->assertSame($this->project->id, SageNotAssignedData::query()->sole()->project_id);
    }

    #[Test]
    public function the_invoice_overview_groups_the_parts_and_shows_credit_bookings_with_minus(): void
    {
        BudgetManagementAccount::factory()->create(['account_number' => '8400', 'title' => 'Erlöse']);
        $this->createBudgetRow('4000', '100');
        $this->createBudgetRow('8400', '100', $this->earningsSubPosition);

        $this->import([
            $this->item(['Buchungsbetrag' => 5950.52]),
            $this->item(['Buchungsbetrag' => 700.00, 'KtoSoll' => '4100', 'KstStelle' => '200']),
            $this->item(['ID' => 820, 'KtoSoll' => '10001', 'KtoHaben' => '8400', 'Buchungsbetrag' => 250.00]),
        ]);

        $payload = app(ProjectTabSageInvoiceOverviewService::class)
            ->buildPayload($this->project->fresh(), auth()->user());
        $rows = collect($payload['rows'])->keyBy('row_key');

        $this->assertCount(2, $rows);
        $collective = $rows->get('collective-700');
        $this->assertTrue($collective['is_collective_booking']);
        $this->assertSame('partly', $collective['source']);
        $this->assertEqualsWithDelta(6650.52, $collective['signed_amount'], 0.001);
        $this->assertCount(2, $collective['parts']);
        $this->assertCount(2, $collective['own_bookings']);
        $this->assertSame(['assigned', 'unassigned'], array_column($collective['parts'], 'status'));
        $this->assertFalse($collective['has_foreign_kst_traeger']);

        $credit = $rows->first(fn (array $row): bool => ($row['sage_id'] ?? null) == 820);
        $this->assertEqualsWithDelta(-250.00, $credit['signed_amount'], 0.001);
        $this->assertSame('Erlöse', $credit['kto_title']);
        $this->assertEqualsWithDelta(6400.52, $payload['total'], 0.001);
    }

    #[Test]
    public function the_collective_booking_endpoint_lists_all_parts_and_marks_other_cost_bearers(): void
    {
        $this->createBudgetRow('4000', '100');
        $this->import([
            $this->item(['Buchungsbetrag' => 5950.52]),
            $this->item(['Buchungsbetrag' => 700.00, 'KstTraeger' => 'KTR-OTHER']),
        ]);

        $response = $this->getJson(route('projects.tabs.sage-collective-booking', [$this->project, 700]))
            ->assertOk()
            ->json();

        $this->assertEqualsWithDelta(6650.52, $response['total'], 0.001);
        $this->assertTrue($response['has_foreign_kst_traeger']);
        $this->assertSame(self::KST_TRAEGER, $response['reference_kst_traeger']);
        $parts = collect($response['parts'])->keyBy('kst_traeger');
        $this->assertSame('assigned', $parts[self::KST_TRAEGER]['status']);
        $this->assertFalse($parts[self::KST_TRAEGER]['foreign_kst_traeger']);
        $this->assertTrue($parts[self::KST_TRAEGER]['in_context_project']);
        $this->assertSame('unassigned', $parts['KTR-OTHER']['status']);
        $this->assertTrue($parts['KTR-OTHER']['foreign_kst_traeger']);
    }

    #[Test]
    public function the_collective_booking_endpoint_is_limited_to_the_project_and_to_sage_permissions(): void
    {
        $this->createBudgetRow('4000', '100');
        $this->import($this->splitInvoice());
        $otherProject = Project::factory()->create();

        $this->getJson(route('projects.tabs.sage-collective-booking', [$otherProject, 700]))->assertNotFound();

        $this->actingAsUserWith(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value);
        $this->getJson(route('projects.tabs.sage-collective-booking', [$this->project, 700]))->assertForbidden();
    }

    /**
     * Rechnung über 6.650,52 €, in Sage auf zwei Konten und Kostenstellen aufgeteilt.
     *
     * @return array<int, array<string, mixed>>
     */
    private function splitInvoice(): array
    {
        return [
            $this->item(['Buchungsbetrag' => 5950.52, 'Buchungstext' => 'Teil A']),
            $this->item([
                'Buchungsbetrag' => 700.00,
                'Buchungstext' => 'Teil B',
                'KtoSoll' => '4100',
                'KstStelle' => '200',
            ]),
        ];
    }

    /**
     * @param iterable<int, SageAssignedData|SageNotAssignedData> $bookings
     * @return array<int, float>
     */
    private function amounts(iterable $bookings): array
    {
        return collect($bookings)->map(static fn ($booking): float => (float) $booking->buchungsbetrag)->values()->all();
    }

    /**
     * Projektgruppe des Projekts mit eigener Budgettabelle und einer Zeile; liefert deren Sage-Zelle.
     */
    private function createGroupWithBudgetRow(string $kto, string $kst): ColumnCell
    {
        $group = Project::factory()->create(['is_group' => true]);
        $this->project->groups()->attach($group->id);
        $table = Table::factory()->create(['project_id' => $group->id, 'is_template' => false]);
        $subPosition = SubPosition::factory()->create([
            'main_position_id' => MainPosition::factory()->create(['table_id' => $table->id])->id,
        ]);
        $row = SubPositionRow::factory()->create(['sub_position_id' => $subPosition->id]);

        $sageCell = null;
        foreach (['KTO' => $kto, 'KST' => $kst, 'Sage Abgleich' => '0,00'] as $name => $value) {
            $column = Column::factory()->create([
                'table_id' => $table->id,
                'name' => $name,
                'type' => $name === 'Sage Abgleich' ? 'sage' : 'empty',
                'position' => $sageCell === null ? Column::query()->where('table_id', $table->id)->count() : 0,
            ]);
            $cell = ColumnCell::factory()->create([
                'column_id' => $column->id,
                'sub_position_row_id' => $row->id,
                'value' => $value,
            ]);
            if ($column->type === 'sage') {
                $sageCell = $cell;
            }
        }

        return $sageCell;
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
        foreach ([[3.24, $firstCell, '100'], [12.50, $secondCell, '200']] as [$amount, $cell, $kst]) {
            SageAssignedData::query()->create($this->bookingAttributes([
                'column_cell_id' => $cell->id,
                'kst_stelle' => $kst,
                'buchungsbetrag' => $amount,
                'parent_booking_id' => $staleParent->id,
            ]));
        }
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private function import(array $items, ?int $count = null): void
    {
        $client = $this->createMock(SageClient::class);
        $client->method('getData')->willReturn($items);
        $factory = $this->createMock(SageClientFactory::class);
        $factory->method('createClient')->willReturn($client);
        $this->app->instance(SageClientFactory::class, $factory);
        $this->app->forgetInstance(Sage100Service::class);

        $this->app->make(Sage100Service::class)->importDataToBudget($count, null);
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
    private function createBudgetRow(string $kto, string $kst, ?SubPosition $subPosition = null): ColumnCell
    {
        $row = SubPositionRow::factory()->create([
            'sub_position_id' => ($subPosition ?? $this->subPosition)->id,
        ]);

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
}
