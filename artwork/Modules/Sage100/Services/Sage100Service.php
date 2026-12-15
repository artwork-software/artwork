<?php

namespace Artwork\Modules\Sage100\Services;

use Artwork\Core\Services\DatabaseService;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\ColumnService;
use Artwork\Modules\Budget\Services\SageAssignedDataCommentService;
use Artwork\Modules\Budget\Services\SageAssignedDataService;
use Artwork\Modules\Budget\Services\SageBookingLogRecorder;
use Artwork\Modules\Budget\Services\SageNotAssignedDataService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectService;
use Artwork\Modules\Sage100\Clients\Sage100Client;
use Artwork\Modules\Sage100\Clients\SageClient;
use Artwork\Modules\Sage100\Clients\SageClientFactory;
use Artwork\Modules\Sage100\Helpers\SageDataBookingTypeSplitter;
use Artwork\Modules\SageApiSettings\Services\SageApiSettingsService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Throwable;

class Sage100Service
{
    private const string FILTER_FIELD_BOOKINGDATE = 'Buchungsdatum';

    private const string FILTER_FIELD_KSTTRAEGER = 'KstTraeger';

    /**
     * Erst beim ersten Abruf erzeugt: der Service steckt im Konstruktor u. a. des ProjectControllers, und ein
     * nicht entschlüsselbares Sage-Passwort (Deploy vor der Migration, anderer APP_KEY) legte sonst jede
     * Projektseite mit einem 500er lahm.
     */
    private ?SageClient $sage100Client = null;

    public function __construct(
        private readonly SageClientFactory $sage100ClientFactory,
        private readonly DatabaseService $databaseService,
        private readonly ColumnService $columnService,
        private readonly SageAssignedDataCommentService $sageAssignedDataCommentService,
        private readonly SageAssignedDataService $sageAssignedDataService,
        private readonly SageNotAssignedDataService $sageNotAssignedDataService,
        private readonly SageApiSettingsService $sageApiSettingsService,
        private readonly ProjectService $projectService,
        private readonly SageDataBookingTypeSplitter $sageDataBookingTypeSplitter,
        private readonly SageBookingLogRecorder $sageBookingLogRecorder
    ) {
    }

    public function importDataToBudget(
        ?int $count,
        ?string $specificDayFrom,
        ?string $specificDayTo = null,
        ?string $ktr = null,
        ?string $source = null,
    ): int {
        //import php timeout 10 minutes
        ini_set('max_execution_time', '600');

        $ktr = $this->normalizeKtr($ktr);

        // Quelle fürs Protokoll: mit gesetztem Watermark ist der argumentlose Lauf
        // der inkrementelle tägliche Sync, kein Full-Import
        $source ??= match (true) {
            $ktr !== null || $specificDayFrom !== null => 'specific_day_import',
            $this->sageApiSettingsService->getFirst()?->bookingDate !== null => 'daily_import',
            default => 'full_import',
        };

        $this->sageBookingLogRecorder->startRun(
            'import',
            ['count' => $count, 'from' => $specificDayFrom, 'to' => $specificDayTo, 'ktr' => $ktr],
            auth()->id(),
            $source
        );

        try {
            $data = $this->getDataForDateRange($count, $specificDayFrom, $specificDayTo, $ktr);
            [$regularBookings, $collectiveBookings] = $this->sageDataBookingTypeSplitter
                ->splitDataIntoRegularAndCollectiveBookings($data);

            // A targeted KTR import is a manual backfill and must not move the daily-sync
            // watermark (sage_api_settings.bookingDate), otherwise the next scheduled sync
            // would re-read from the backfilled date.
            $this->importRegularBookings($regularBookings, $ktr === null);
            $this->importCollectiveBookings($collectiveBookings);

            return 0;
        } finally {
            $this->sageBookingLogRecorder->finishRun();
        }
    }

    /**
     * @return array<int, mixed>
     */
    private function getDataForDateRange(
        ?int $count,
        ?string $specificDayFrom,
        ?string $specificDayTo,
        ?string $ktr = null,
    ): array {
        if ($specificDayFrom === null) {
            return $this->getData($count, null, $ktr);
        }

        $start = Carbon::parse($specificDayFrom);
        $end = Carbon::parse($specificDayTo ?? $specificDayFrom);
        $period = $start->isBefore($end)
            ? $start->daysUntil($end)
            : $end->daysUntil($start);

        $allData = [];
        foreach ($period as $date) {
            $dayData = $this->getData($count, $date->format('Y-m-d'), $ktr);
            $allData = array_merge($allData, $dayData);
        }

        return $allData;
    }

    /**
     * Sammelbuchungen: mehrere Sage-Zeilen mit gleicher ID, gleichem Soll- und Haben-Konto und gleichem
     * Kostenträger. Die Sammelbuchung wird immer als Ganzes geführt: Die Einzelbuchungen liegen in derselben
     * Tabelle wie ihre Sammelbuchung und werden nie einzeln einer Budgetzeile zugeordnet, sonst reißt die
     * Verbindung ab (parent_booking_id zeigt dann in die jeweils andere Tabelle).
     *
     * @param array<string, array<int, array<string, mixed>>> $collectiveBookings
     */
    private function importCollectiveBookings(
        array $collectiveBookings,
    ): void {
        foreach ($collectiveBookings as $key => $items) {
            DB::beginTransaction();
            try {
                $this->importCollectiveBooking(explode('|~|', (string) $key), array_values($items));
                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                report($e);
            }
        }
    }

    /**
     * @param array<int, string> $identifiers Sage-ID, Soll-Konto, Haben-Konto, Kostenträger
     * @param array<int, array<string, mixed>> $items
     */
    private function importCollectiveBooking(array $identifiers, array $items): void
    {
        [$sageId, $ktoSoll, $ktoHaben, $kstTraeger] = $identifiers;

        //same rule as for regular bookings: without ID or KstTraeger nothing is imported
        if (!$sageId || !$kstTraeger) {
            return;
        }

        //cost of the collective booking is the amount of all single bookings
        $amount = round(
            array_sum(array_map(static fn (array $item): float => (float) $item['Buchungsbetrag'], $items)),
            2
        );

        $assignedParents = $this->sageAssignedDataService->findCollectiveParentsForImport(
            $amount,
            $sageId,
            $ktoSoll,
            $ktoHaben,
            $kstTraeger
        );

        //single bookings are rebuilt from the Sage data on every import, wherever older versions left them
        $this->sageAssignedDataService->deleteChildBookingsByIdentifiers($sageId, $ktoSoll, $ktoHaben, $kstTraeger);
        $this->sageNotAssignedDataService->forceDeleteChildBookingsByIdentifiers(
            $sageId,
            $ktoSoll,
            $ktoHaben,
            $kstTraeger
        );

        if ($assignedParents->isNotEmpty()) {
            //already assigned to a budget row (by hand or by an earlier import): it stays there as a whole
            $this->sageNotAssignedDataService->forceDeleteParentBookingsByIdentifiers(
                $sageId,
                $ktoSoll,
                $ktoHaben,
                $kstTraeger
            );

            foreach ($assignedParents as $assignedParent) {
                foreach ($items as $item) {
                    $this->sageAssignedDataService->createFromSageApiData(null, $item, $assignedParent);
                }
                $this->sageAssignedDataService->update(
                    $assignedParent,
                    ['buchungsbetrag' => $amount, 'is_collective_booking' => true]
                );
            }

            return;
        }

        //KstTrager (Kostenstelle) is unique and exists only in one Project, find it
        $project = $this->projectService->getProjectByCostCenter($kstTraeger);

        $parentBooking = $this->sageNotAssignedDataService->findParentBookingByIdentifiers(
            $sageId,
            $ktoSoll,
            $ktoHaben,
            $kstTraeger
        ) ?? $this->sageNotAssignedDataService->createFromSageApiData($items[0], $project?->id);

        foreach ($items as $item) {
            $this->sageNotAssignedDataService->createFromSageApiData($item, $project?->id, $parentBooking);
        }

        $this->sageNotAssignedDataService->update(
            $parentBooking,
            [
                'buchungsbetrag' => $amount,
                'is_collective_booking' => true,
                'project_id' => $project?->id ?? $parentBooking->project_id,
            ]
        );

        if (is_null($project)) {
            return;
        }

        //assigned automatically only if all single bookings belong to exactly one and the same budget row
        $subPositionRow = $this->findCommonSubPositionRow($items, $project, true);
        if (!$subPositionRow) {
            return;
        }

        $sageAssignedData = $this->sageAssignedDataService->createFromSageNotAssignedData(
            $this->findOrCreateSageCellId($project, $subPositionRow),
            $parentBooking
        );

        if ($project->getAttribute('is_group')) {
            return;
        }

        foreach ($project->getAttribute('groups') as $projectGroup) {
            $subPositionRow = $this->findCommonSubPositionRow($items, $projectGroup, false);
            if (!$subPositionRow) {
                continue;
            }

            $this->sageAssignedDataService->copyToCell(
                $sageAssignedData,
                $this->findOrCreateSageCellId($projectGroup, $subPositionRow)
            );
        }
    }

    /**
     * Die Budgetzeile, zu der alle Einzelbuchungen einer Sammelbuchung über KTO und KST passen.
     * Im Projekt selbst muss die Zeile je Einzelbuchung eindeutig sein, in Projektgruppen zählt wie bei
     * regulären Buchungen die erste passende Zeile.
     *
     * @param array<int, array<string, mixed>> $items
     */
    private function findCommonSubPositionRow(array $items, Project $project, bool $unique): ?SubPositionRow
    {
        $commonRow = null;
        foreach ($items as $item) {
            $subPositionRows = $this->findSubPositionRowsByKtoShouldAndKst(
                $item['KtoSoll'],
                $item['KstStelle'],
                $project
            );

            if ($subPositionRows->isEmpty() || ($unique && $subPositionRows->count() !== 1)) {
                return null;
            }

            /** @var SubPositionRow $subPositionRow */
            $subPositionRow = $subPositionRows->first();
            if ($commonRow && $commonRow->id !== $subPositionRow->id) {
                return null;
            }
            $commonRow = $subPositionRow;
        }

        return $commonRow;
    }

    private function findOrCreateSageCellId(Project $project, SubPositionRow $subPositionRow): int
    {
        /** @var Column|null $sageColumn */
        $sageColumn = $project->table->columns->where('type', 'sage')->first();
        if (!$sageColumn instanceof Column) {
            $sageColumn = $this->createSageColumnForTable($project->table);
        }

        $sageColumnCell = $sageColumn->cells()->where('sub_position_row_id', $subPositionRow->id)->first();
        if (!$sageColumnCell) {
            $this->createSageCellsForSageColumn($project->table, $sageColumn);
            $sageColumnCell = $sageColumn->cells()->where('sub_position_row_id', $subPositionRow->id)->first();
        }

        return $sageColumnCell->id;
    }

    private function importRegularBookings(
        array $regularBookings,
        bool $updateBookingDate = true,
    ): void {
        /** @var array $item */
        foreach ($regularBookings as $item) {
            // Same per-booking transaction handling as the collective bookings:
            // one broken booking must neither abort the whole import nor leave
            // a half-written booking behind.
            DB::beginTransaction();
            try {
                $this->importBooking($item);
                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                report($e);
            }
        }

        //if data was imported update import date from latest given booking-date (Buchungsdatum)
        if ($updateBookingDate && !empty($regularBookings)) {
            $this->updateSageApiSettingsBookingDateFromData($regularBookings);
        }
    }

    private function importBooking(
        array $item,
    ): SageAssignedData|SageNotAssignedData|null {
        if (!$item['ID']) {
            return null;
        }

        if ($this->updateExistingSageAssignedDataIfExists($item)) {
            return null;
        }
        $sageNotAssignedData = $this->updateExistingSageNotAssignedDataIfExists($item);

        //KstTrager (Kostenstelle) is unique and exists only in one Project, find it
        if (!$item['KstTraeger']) {
            return null;
        }
        $project = $this->projectService->getProjectByCostCenter($item['KstTraeger']);

        if (is_null($project)) {
            //create project unrelated SageNotAssignedData if no Project is found
            return $this->createSageNotAssignedData($item);
        }

        //find SubPositionRows containing ColumnCells with SaKto (KTO) and KstStelle (KST)
        $subPositionRows = $this->findSubPositionRowsByKtoShouldAndKst(
            $item['KtoSoll'],
            $item['KstStelle'],
            $project
        );

        //create project related SageNotAssignedData if not exactly one SubPositionRow
        if ($subPositionRows->count() !== 1) {
            return $this->createSageNotAssignedData($item, $project->id);
        }

        /** @var Column|null $sageColumn */
        $sageColumn = $project->table->columns->where('type', 'sage')->first();
        if (!$sageColumn instanceof Column) {
            $sageColumn = $this->createSageColumnForTable($project->table);
        }

        $subPositionRowsSageColumnCell = $sageColumn
            ->cells
            ->where('sub_position_row_id', $subPositionRows->first()->id)
            ->first();
        if (!$subPositionRowsSageColumnCell) {
            $this->createSageCellsForSageColumn($project->table, $sageColumn);
            $subPositionRowsSageColumnCell = $sageColumn
                ->cells
                ->where('sub_position_row_id', $subPositionRows->first()->id)
                ->first();
        }
        $subPositionRowsSageColumnCellId = $subPositionRowsSageColumnCell->id;

        if ($sageNotAssignedData) {
            $sageData = $this->sageAssignedDataService->createFromSageNotAssignedData(
                $subPositionRowsSageColumnCellId,
                $sageNotAssignedData,
            );
        } else {
            //otherwise create a new SageAssignedData entity
            $sageData = $this->sageAssignedDataService->createFromSageApiData(
                $subPositionRowsSageColumnCellId,
                $item,
            );
        }

        if (
            !$project->getAttribute('is_group') &&
            ($projectGroups = $project->getAttribute('groups'))->isNotEmpty()
        ) {
            //if dataset isnt matching we dont create any SageNotAssignedData entities because its already
            //assigned to previous handled project
            foreach ($projectGroups as $projectGroup) {
                $subPositionRows = $this->findSubPositionRowsByKtoShouldAndKst(
                    $item['KtoSoll'],
                    $item['KstStelle'],
                    $projectGroup
                );

                if ($subPositionRows->count() === 0) {
                    continue;
                }

                /** @var Column|null $sageColumn */
                $sageColumn = $projectGroup->table->columns->where('type', 'sage')->first();
                if (!$sageColumn instanceof Column) {
                    $sageColumn = $this->createSageColumnForTable($projectGroup->table);
                }

                $subPositionRowsSageColumnCellId = $sageColumn
                    ->cells
                    ->where('sub_position_row_id', $subPositionRows->first()->id)
                    ->first()
                    ->id;

                $sageData = $this->sageAssignedDataService->createFromSageApiData(
                    $subPositionRowsSageColumnCellId,
                    $item
                );
            }
        }

        return $sageData;
    }

    /**
     * Legt eine leere Zeile hinter der Zeile mit der angegebenen Reihenfolge an (-1 = ganz oben).
     *
     * Das Budget zeigt Zeilen nach `order` an; `position` ist die alte Sortierspalte und läuft mit.
     * Ohne `order` landete jede per Sage-Ablage angelegte Zeile oben statt an der Ablagestelle.
     */
    private function createRowAfter(SubPosition $subPosition, int $orderBefore): SubPositionRow
    {
        foreach (['position', 'order'] as $sortColumn) {
            SubPositionRow::query()
                ->where('sub_position_id', $subPosition->id)
                ->where($sortColumn, '>', $orderBefore)
                ->increment($sortColumn);
        }

        /** @var SubPositionRow $subPositionRow */
        $subPositionRow = $subPosition->subPositionRows()->create([
            'commented' => false,
            'position' => $orderBefore + 1,
            'order' => $orderBefore + 1,
        ]);

        return $subPositionRow;
    }

    public function dropData(
        Request $request,
    ): void {
        /** @var Table $table */
        $table = Table::find($request->table_id);
        $columns = $table->columns()->whereNot('type', 'sage')->orderBy('position')->get();

        /** @var SubPosition $subPosition */
        $subPosition = SubPosition::find($request->sub_position_id);
        $project = $table->project;
        /** @var SageNotAssignedData|null $sageNotAssignedData */
        $sageNotAssignedData = SageNotAssignedData::find($request->sage_data_id);

        if (!$sageNotAssignedData) {
            return;
        }

        /** @var Column|null $sageColumn */
        $sageColumn = $table->columns->where('type', 'sage')->first();
        if (!$sageColumn instanceof Column) {
            $sageColumn = $this->createSageColumnForTable($project->table);
        }

        $subPositionRow = $this->createRowAfter($subPosition, (int) $request->positionBefore);

        $columns->each(function ($column, $index) use ($subPositionRow, $sageNotAssignedData): void {
            switch ($index) {
                case 0:
                    $subPositionRow->cells()->create([
                        'column_id' => $column->id,
                        'sub_position_row_id' => $subPositionRow->id,
                        'value' => $sageNotAssignedData->sa_kto !== '' ?
                            $sageNotAssignedData->sa_kto :
                            $sageNotAssignedData->kto_soll,
                        'verified_value' => null,
                        'linked_money_source_id' => null,
                    ]);
                    break;
                case 1:
                    $subPositionRow->cells()->create([
                        'column_id' => $column->id,
                        'sub_position_row_id' => $subPositionRow->id,
                        'value' => $sageNotAssignedData->kst_stelle,
                        'verified_value' => null,
                        'linked_money_source_id' => null,
                    ]);
                    break;
                case 2:
                    $subPositionRow->cells()->create([
                        'column_id' => $column->id,
                        'sub_position_row_id' => $subPositionRow->id,
                        'value' => $sageNotAssignedData->buchungstext,
                        'verified_value' => null,
                        'linked_money_source_id' => null,
                    ]);
                    break;
                default:
                    $subPositionRow->cells()->create([
                        'column_id' => $column->id,
                        'sub_position_row_id' => $subPositionRow->id,
                        'value' => '0,00',
                        'verified_value' => null,
                        'linked_money_source_id' => null,
                    ]);
            }
        });

        /** @var ColumnCell $sageColumnCell */
        $sageColumnCell = ColumnCell::create([
            'column_id' => $sageColumn->id,
            'sub_position_row_id' => $subPositionRow->id,
            'value' => 0,
            'commented' => $subPositionRow->commented,
            'linked_money_source_id' => null,
            'linked_type' => null,
            'verified_value' => null,
        ]);

        $this->sageAssignedDataService->createFromSageNotAssignedData(
            $sageColumnCell->id,
            $sageNotAssignedData,
        );
    }

    public function moveSageDataRow(ColumnCell $columnCell, ColumnCell $movedColumn, Request $request): RedirectResponse
    {
        // Deterministic order + count guard: rows with missing cells used to
        // crash on the hard-coded [0]/[1] access.
        $columnCells = $columnCell->subPositionRow->cells()->orderBy('column_id')->get();
        $movedColumnCells = $movedColumn->subPositionRow->cells()->orderBy('column_id')->get();
        if (
            $columnCells->count() >= 2 &&
            $movedColumnCells->count() >= 2 &&
            $columnCells[0]->value === $movedColumnCells[0]->value &&
            $columnCells[1]->value === $movedColumnCells[1]->value
        ) {
            $assignedData = $movedColumn->sageAssignedData;
            foreach ($assignedData as $data) {
                if ($request->multiple === true) {
                    if (in_array($data->id, $request->selectedData)) {
                        $data->update(['column_cell_id' => $columnCell->id]);
                    }
                } else {
                    $data->update(['column_cell_id' => $columnCell->id]);
                }
            }
            $this->deleteMovedColumnCells($movedColumn);
        } else {
            return Redirect::back()->with(
                'error',
                __('flash-messages.budget-drag-and-drop.error.drop')
            );
        }
        return Redirect::back();
    }

    public function moveSingleSageDataRowToNewRow(
        Request $request,
        Table $table,
        SubPosition $subPosition,
        int $positionBefore,
        ColumnCell $columnCell,
    ): void {
        if ($request->multiple === false) {
            $project = $table->project;
            $columns = $table->columns()->whereNot('type', 'sage')->orderBy('position')->get();

            /** @var Column|null $sageColumn */
            $sageColumn = $table->columns->where('type', 'sage')->first();
            if (!$sageColumn instanceof Column) {
                $sageColumn = $this->createSageColumnForTable($project->table);
            }

            $subPositionRow = $this->createRowAfter($subPosition, $positionBefore);

            $columns->each(function ($column, $index) use ($subPositionRow, $columnCell): void {
                /** @var SageAssignedData $sageAssignedData */
                $sageAssignedData = $columnCell->sageAssignedData->first();
                switch ($index) {
                    case 0:
                        $subPositionRow->cells()->create([
                            'column_id' => $column->id,
                            'sub_position_row_id' => $subPositionRow->id,
                            'value' => $sageAssignedData->sa_kto !== '' ?
                                $sageAssignedData->sa_kto :
                                $sageAssignedData->kto_soll,
                            'verified_value' => null,
                            'linked_money_source_id' => null,
                        ]);
                        break;
                    case 1:
                        $subPositionRow->cells()->create([
                            'column_id' => $column->id,
                            'sub_position_row_id' => $subPositionRow->id,
                            'value' => $sageAssignedData->kst_stelle,
                            'verified_value' => null,
                            'linked_money_source_id' => null,
                        ]);
                        break;
                    case 2:
                        $subPositionRow->cells()->create([
                            'column_id' => $column->id,
                            'sub_position_row_id' => $subPositionRow->id,
                            'value' => $sageAssignedData->buchungstext,
                            'verified_value' => null,
                            'linked_money_source_id' => null,
                        ]);
                        break;
                    default:
                        $subPositionRow->cells()->create([
                            'column_id' => $column->id,
                            'sub_position_row_id' => $subPositionRow->id,
                            'value' => '0,00',
                            'verified_value' => null,
                            'linked_money_source_id' => null,
                        ]);
                }
            });
            /** @var SageAssignedData|null $sageAssignedData */
            $sageAssignedData = $columnCell->sageAssignedData->first();
            /** @var ColumnCell $sageColumnCell */
            $sageColumnCell = ColumnCell::create([
                'column_id' => $sageColumn->id,
                'sub_position_row_id' => $subPositionRow->id,
                'value' => 0,
                'commented' => $subPositionRow->commented,
                'linked_money_source_id' => null,
                'linked_type' => null,
                'verified_value' => null,
            ]);

            $updated = $sageAssignedData->update(['column_cell_id' => $sageColumnCell->id]);
            if ($updated) {
                $this->deleteMovedColumnCells($columnCell);
            }
        }
    }

    public function moveMultipleSageDataRowToNewRow(
        Request $request,
        Table $table,
        SubPosition $subPosition,
        int $positionBefore,
        ColumnCell $columnCell,
    ): void {
        $project = $table->project;
        $columns = $table->columns()->whereNot('type', 'sage')->orderBy('position')->get();

        /** @var Column|null $sageColumn */
        $sageColumn = $table->columns->where('type', 'sage')->first();
        if (!$sageColumn instanceof Column) {
            $sageColumn = $this->createSageColumnForTable($project->table);
        }

        $subPositionRow = $this->createRowAfter($subPosition, $positionBefore);

        $columns->each(
            function (
                Column $column,
                int $index
            ) use (
                $subPositionRow,
                $columnCell,
                $request
            ): void {
                /** @var SageAssignedData $sageAssignedData */
                $sageAssignedData = $columnCell->sageAssignedData->whereIn('id', $request->selectedData)->first();
                switch ($index) {
                    case 0:
                        $subPositionRow->cells()->create([
                            'column_id' => $column->id,
                            'sub_position_row_id' => $subPositionRow->id,
                            'value' => $sageAssignedData->sa_kto !== '' ?
                                $sageAssignedData->sa_kto :
                                $sageAssignedData->kto_soll,
                            'verified_value' => null,
                            'linked_money_source_id' => null,
                        ]);
                        break;
                    case 1:
                        $subPositionRow->cells()->create([
                            'column_id' => $column->id,
                            'sub_position_row_id' => $subPositionRow->id,
                            'value' => $sageAssignedData->kst_stelle,
                            'verified_value' => null,
                            'linked_money_source_id' => null,
                        ]);
                        break;
                    case 2:
                        $subPositionRow->cells()->create([
                            'column_id' => $column->id,
                            'sub_position_row_id' => $subPositionRow->id,
                            'value' => $sageAssignedData->buchungstext,
                            'verified_value' => null,
                            'linked_money_source_id' => null,
                        ]);
                        break;
                    default:
                        $subPositionRow->cells()->create([
                            'column_id' => $column->id,
                            'sub_position_row_id' => $subPositionRow->id,
                            'value' => '0,00',
                            'verified_value' => null,
                            'linked_money_source_id' => null,
                        ]);
                }
            }
        );

        /** @var ColumnCell $sageColumnCell */
        $sageColumnCell = ColumnCell::create([
            'column_id' => $sageColumn->id,
            'sub_position_row_id' => $subPositionRow->id,
            'value' => 0,
            'commented' => $subPositionRow->commented,
            'linked_money_source_id' => null,
            'linked_type' => null,
            'verified_value' => null,
        ]);

        foreach ($columnCell->sageAssignedData->whereIn('id', $request->selectedData) as $sageAssignedData) {
            $sageAssignedData->update(['column_cell_id' => $sageColumnCell->id]);
        }
        $this->deleteMovedColumnCells($columnCell);
    }

    private function findSubPositionRowsByKtoShouldAndKst(string $ktoShould, string $kst, Project $project): Collection
    {
        $subPositionRows = Collection::make();

        $project->table?->mainPositions->each(
            function (MainPosition $mainPosition) use ($ktoShould, $kst, $subPositionRows): void {
                $mainPosition->subPositions->each(
                    function (SubPosition $subPosition) use ($ktoShould, $kst, $subPositionRows): void {
                        $subPosition->subPositionRows->each(
                            function (SubPositionRow $subPositionRow) use ($ktoShould, $kst, $subPositionRows): void {
                                if (
                                    $subPositionRow->cells->where('value', $ktoShould)->first() &&
                                    $subPositionRow->cells->where('value', $kst)->first()
                                ) {
                                    $subPositionRows->push($subPositionRow);
                                }
                            }
                        );
                    }
                );
            }
        );

        return $subPositionRows;
    }

    private function updateExistingSageAssignedDataIfExists(
        array $item,
    ): bool {
        $sageAssignedData = $this->sageAssignedDataService->findBookingByIdentifiers(
            $item['ID'],
            $item['KtoSoll'],
            $item['KtoHaben'],
            $item['KstTraeger'],
        );

        if (is_null($sageAssignedData)) {
            return false;
        }

        $this->sageAssignedDataService->update(
            $sageAssignedData,
            [
                'buchungsdatum' => $item['Buchungsdatum'],
                'buchungsbetrag' => $item['Buchungsbetrag'],
                'belegnummer' => $item['Belegnummer'],
            ]
        );

        $assignedSageDataBySageIdExcluded = $this->sageAssignedDataService->findAllBySageIdExcluded(
            $sageAssignedData->getAttribute('sage_id'),
            [$sageAssignedData->getAttribute('id')]
        );

        if ($assignedSageDataBySageIdExcluded->count() > 0) {
            foreach ($assignedSageDataBySageIdExcluded as $assignedSageData) {
                $this->sageAssignedDataService->update(
                    $assignedSageData,
                    [
                        'buchungsdatum' => $item['Buchungsdatum'],
                        'buchungsbetrag' => $item['Buchungsbetrag'],
                        'belegnummer' => $item['Belegnummer'],
                    ]
                );
            }
        }

        //dataset already assigned, no need to import again or check if it can be assigned
        return true;
    }

    private function updateExistingSageNotAssignedDataIfExists(
        array $item,
    ): SageNotAssignedData|null {
        $sageNotAssignedData = $this->sageNotAssignedDataService->findBookingByIdentifiers(
            $item['ID'],
            $item['KtoSoll'],
            $item['KtoHaben'],
            $item['KstTraeger'],
        );

        if ($sageNotAssignedData instanceof SageNotAssignedData) {
            $this->sageNotAssignedDataService->update(
                $sageNotAssignedData,
                [
                    'buchungsdatum' => $item['Buchungsdatum'],
                    'buchungsbetrag' => $item['Buchungsbetrag'],
                    'belegnummer' => $item['Belegnummer'],
                ]
            );
        }

        return $sageNotAssignedData;
    }

    private function createSageNotAssignedData(
        array $item,
        ?int $projectId = null,
    ): SageNotAssignedData {
        if (
            $sageData = $this->sageNotAssignedDataService->findBookingByIdentifiers(
                $item['ID'],
                $item['KtoSoll'],
                $item['KtoHaben'],
                $item['KstTraeger'],
            )
        ) {
            return $sageData;
        }

        return $this->sageNotAssignedDataService->createFromSageApiData(
            $item,
            $projectId
        );
    }

    private function updateSageApiSettingsBookingDateFromData(
        array $data,
    ): void {
        $lastDataset = array_pop($data);
        if (isset($lastDataset['Buchungsdatum'])) {
            $this->sageApiSettingsService->updateBookingDate(Carbon::parse($lastDataset['Buchungsdatum']));
        }
    }

    /** @return array<int, mixed> */
    private function getData(
        int|null $count,
        string|null $specificDay,
        string|null $ktr = null,
    ): array {
        $this->sage100Client ??= $this->sage100ClientFactory->createClient();

        return $this->sage100Client->getData($this->buildQuery($count, $specificDay, $ktr));
    }

    /**
     * @return array<string, string>
     */
    private function buildQuery(
        int|null $count,
        string|null $specificDay,
        string|null $ktr = null,
    ): array {
        $query = [];

        if ($count) {
            $query['count'] = $count;
        }

        $ktr = ($ktr !== null && trim($ktr) !== '') ? trim($ktr) : null;

        $conditions = [];

        if ($specificDay) {
            $parsedDay = Carbon::parse($specificDay);
            $conditions[] = sprintf(
                '%s ge "%s" and %s lt "%s"',
                self::FILTER_FIELD_BOOKINGDATE,
                $parsedDay->format('d.m.Y'),
                self::FILTER_FIELD_BOOKINGDATE,
                $parsedDay->copy()->addDay()->format('d.m.Y')
            );
        } elseif ($ktr === null && ($desiredBookingDate = $this->sageApiSettingsService->getFirst()?->bookingDate)) {
            // Watermark clause only applies to the daily sync (no explicit day, no KTR filter).
            $conditions[] = sprintf(
                '%s eq "%s" or %s gt "%s"',
                self::FILTER_FIELD_BOOKINGDATE,
                Carbon::parse($desiredBookingDate)->format('d.m.Y'),
                self::FILTER_FIELD_BOOKINGDATE,
                Carbon::parse($desiredBookingDate)->format('d.m.Y')
            );
        }

        if ($ktr !== null) {
            $conditions[] = sprintf('%s eq "%s"', self::FILTER_FIELD_KSTTRAEGER, $ktr);
        }

        if (!empty($conditions)) {
            // No parenthesising needed: the watermark clause (the only one containing an `or`)
            // is never combined with the KTR clause, so all combined conditions are pure `and`.
            $query['where'] = implode(' and ', $conditions);
        }

        $query['orderBy'] = 'Buchungsdatum asc';

        return $query;
    }

    private function normalizeKtr(?string $ktr): ?string
    {
        $ktr = ($ktr !== null && trim($ktr) !== '') ? trim($ktr) : null;

        if ($ktr !== null && preg_match('/\A[A-Za-z0-9._\-\/ ]+\z/u', $ktr) !== 1) {
            throw new \InvalidArgumentException('The KTR contains unsupported characters.');
        }

        return $ktr;
    }

    private function createSageCellsForSageColumn(Table $table, Column $sageColumn): void
    {
        $table->mainPositions->each(function (MainPosition $mainPosition) use ($sageColumn): void {
            $mainPosition->subPositions->each(function (SubPosition $subPosition) use ($sageColumn): void {
                $subPosition->subPositionRows->each(function (SubPositionRow $subPositionRow) use ($sageColumn): void {
                    $subPositionRow->cells()->create([
                        'column_id' => $sageColumn->id,
                        'value' => '0,00',
                        'verified_value' => null,
                        'linked_money_source_id' => null,
                        'commented' => $subPositionRow->commented,
                    ]);
                });

                $sageColumn->subPositionSumDetails()->create(['sub_position_id' => $subPosition->id]);
            });

            $sageColumn->mainPositionSumDetails()->create(['main_position_id' => $mainPosition->id]);
        });
    }

    private function createSageColumnForTable(Table $table): Column
    {
        $sageColumn = $this->columnService->createColumnInTable(
            $table,
            'Sage Abgleich',
            '-',
            'sage',
            //position starts counting at 0 so current column count is desired position for new column
            $table->columns()->count()
        );

        $this->columnService->setColumnSubName($table->id);

        $this->createSageCellsForSageColumn($table, $sageColumn);

        $sageColumn->budgetSumDetails()->create([
            'type' => 'COST',
        ]);

        $sageColumn->budgetSumDetails()->create([
            'type' => 'EARNING',
        ]);

        return $sageColumn;
    }

    private function deleteMovedColumnCells(ColumnCell $movedColumn): void
    {
        $movedColumnCells = $movedColumn->subPositionRow->cells()->get();
        $sageAssignedData = $movedColumn->sageAssignedData()->get();
        if ($sageAssignedData->isEmpty()) {
            $movedColumnCells->each(function ($cell): void {
                $cell->delete();
            });
            $movedColumn->subPositionRow->delete();
        }
    }

    /**
     * @throws Throwable
     */
    public function deleteSageData(): int
    {
        try {
            if (!$this->databaseService->inTransaction()) {
                $this->databaseService->beginTransaction();
            }

            $this->sageAssignedDataCommentService->forceDeleteAll();
            $this->sageAssignedDataService->forceDeleteAll();
            $this->sageNotAssignedDataService->forceDeleteAll();

            $this->databaseService->commitTransaction();

            return 0;
        } catch (Throwable $t) {
            $this->databaseService->rollbackTransaction();
            throw $t;
        }
    }
}
