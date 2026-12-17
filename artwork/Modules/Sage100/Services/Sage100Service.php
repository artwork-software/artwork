<?php

namespace Artwork\Modules\Sage100\Services;

use Artwork\Core\Services\DatabaseService;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\ColumnService;
use Artwork\Modules\Budget\Services\SageAssignedDataCommentService;
use Artwork\Modules\Budget\Services\SageAssignedDataService;
use Artwork\Modules\Budget\Services\SageBookingAccountResolver;
use Artwork\Modules\Budget\Services\SageBookingAssignmentService;
use Artwork\Modules\Budget\Services\SageBookingLogRecorder;
use Artwork\Modules\Budget\Services\SageCollectiveBookingRepairService;
use Artwork\Modules\Budget\Services\SageCollectiveBookingService;
use Artwork\Modules\Budget\Services\SageNotAssignedDataService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectService;
use Artwork\Modules\Sage100\Clients\Sage100Client;
use Artwork\Modules\Sage100\Clients\SageClient;
use Artwork\Modules\Sage100\Clients\SageClientFactory;
use Artwork\Modules\SageApiSettings\Services\SageApiSettingsService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        private readonly SageBookingLogRecorder $sageBookingLogRecorder,
        private readonly SageBookingAccountResolver $sageBookingAccountResolver,
        private readonly SageBookingAssignmentService $sageBookingAssignmentService,
        private readonly SageCollectiveBookingService $sageCollectiveBookingService,
        private readonly SageCollectiveBookingRepairService $sageCollectiveBookingRepairService,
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
            $this->sageBookingAccountResolver->reset();

            // Mit Mengenbegrenzung kann die letzte Rechnung abgeschnitten sein: ihre fehlenden Zeilen
            // dürfen dann nicht als in Sage entfallen gelten.
            $this->importBookings($data, $count !== null && $count > 0 && count($data) >= $count);

            // A targeted KTR import is a manual backfill and must not move the daily-sync
            // watermark (sage_api_settings.bookingDate), otherwise the next scheduled sync
            // would re-read from the backfilled date.
            if ($ktr === null && !empty($data)) {
                $this->updateSageApiSettingsBookingDateFromData($data);
            }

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
     * Importiert die Sage-Zeilen Rechnung für Rechnung. Alle Zeilen mit derselben Sage-ID gehören zu einer
     * Rechnung; ist sie auf mehrere Konten oder Kostenstellen aufgeteilt, ist sie eine Sammelbuchung.
     * Jede Zeile wird als eigene Buchung geführt und einzeln einer Budgetzeile zugeordnet.
     *
     * @param array<int, array<string, mixed>> $data
     */
    private function importBookings(array $data, bool $lastBookingMayBeIncomplete): void
    {
        $bookings = [];
        foreach ($data as $item) {
            if (empty($item['ID'])) {
                continue;
            }
            $bookings[(string) $item['ID']][] = $item;
        }

        $lastSageId = array_key_last($bookings);
        foreach ($bookings as $sageId => $items) {
            // One broken booking must neither abort the whole import nor leave a half-written booking behind.
            DB::beginTransaction();
            try {
                $this->importBooking(
                    (string) $sageId,
                    $items,
                    !($lastBookingMayBeIncomplete && $sageId === $lastSageId)
                );
                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                report($e);
            }
        }
    }

    /**
     * Gleicht die Zeilen einer Sage-ID mit den vorhandenen Buchungen ab: Bekannte Zeilen werden
     * aktualisiert und bleiben, wo sie zugeordnet sind. Neue Zeilen werden angelegt und nach Möglichkeit
     * zugeordnet. Zeilen, die Sage nicht mehr liefert, entfallen.
     *
     * @param array<int, array<string, mixed>> $items
     */
    private function importBooking(string $sageId, array $items, bool $removeMissing): void
    {
        $this->sageCollectiveBookingRepairService->normalizeLegacy($sageId);

        // Zugeordnete zuerst: Bei gleichen Zeilen behält die zugeordnete Buchung ihre Zuordnung
        $existing = SageAssignedData::query()
            ->where('sage_id', $sageId)
            ->where('is_group_copy', false)
            ->orderBy('id')
            ->get()
            ->toBase()
            ->concat(SageNotAssignedData::withTrashed()->where('sage_id', $sageId)->orderBy('id')->get());

        [$matches, $newItems, $missing] = $this->matchItemsToBookings($items, $existing);

        foreach ($matches as [$item, $booking]) {
            $this->updateBooking($booking, $item);
        }

        if ($removeMissing) {
            $this->removeMissingBookings($missing, $items);
        }

        foreach ($newItems as $item) {
            $this->createBooking($item);
        }

        $this->sageCollectiveBookingService->refreshFlag($sageId);
    }

    /**
     * Sage liefert keinen Schlüssel je Zeile. Eine Zeile gilt als bekannt, wenn Soll-Konto, Haben-Konto,
     * Kostenträger, Kostenstelle und Betrag übereinstimmen. Bleibt danach zu Konten und Kostenträger
     * (mit, dann ohne Kostenstelle) auf beiden Seiten genau eine Zeile übrig, hat sich diese Zeile in Sage
     * geändert und wird aktualisiert statt neu angelegt.
     *
     * @param array<int, array<string, mixed>> $items
     * @param Collection<int, SageAssignedData|SageNotAssignedData> $existing
     * @return array{
     *     0: array<int, array{0: array<string, mixed>, 1: SageAssignedData|SageNotAssignedData}>,
     *     1: array<int, array<string, mixed>>,
     *     2: array<int, SageAssignedData|SageNotAssignedData>
     * }
     */
    private function matchItemsToBookings(array $items, Collection $existing): array
    {
        $matches = [];
        $openItems = array_values($items);
        $openBookings = $existing->values()->all();

        foreach ([2, 1, 0] as $precision) {
            $itemKeys = array_map(fn (array $item): string => $this->lineKey([
                $item['KtoSoll'],
                $item['KtoHaben'],
                $item['KstTraeger'],
                $item['KstStelle'],
                $item['Buchungsbetrag'],
            ], $precision), $openItems);
            $bookingKeys = array_map(fn (Model $booking): string => $this->lineKey([
                $booking->kto_soll,
                $booking->kto_haben,
                $booking->kst_traeger,
                $booking->kst_stelle,
                $booking->buchungsbetrag,
            ], $precision), $openBookings);

            $itemKeyCounts = array_count_values($itemKeys);
            $bookingKeyCounts = array_count_values($bookingKeys);

            foreach ($itemKeys as $itemIndex => $key) {
                // Nur die genaue Übereinstimmung darf mehrere gleiche Zeilen der Reihe nach paaren
                $isUnambiguous = $precision === 2
                    || (($itemKeyCounts[$key] ?? 0) === 1 && ($bookingKeyCounts[$key] ?? 0) === 1);
                $bookingIndex = $isUnambiguous ? array_search($key, $bookingKeys, true) : false;
                if ($bookingIndex === false) {
                    continue;
                }

                $matches[] = [$openItems[$itemIndex], $openBookings[$bookingIndex]];
                unset($openItems[$itemIndex], $openBookings[$bookingIndex], $bookingKeys[$bookingIndex]);
            }

            $openItems = array_values($openItems);
            $openBookings = array_values($openBookings);
        }

        return [$matches, $openItems, $openBookings];
    }

    /**
     * @param array{0: mixed, 1: mixed, 2: mixed, 3: mixed, 4: mixed} $line Soll-Konto, Haben-Konto,
     *     Kostenträger, Kostenstelle, Betrag
     */
    private function lineKey(array $line, int $precision): string
    {
        $parts = [trim((string) $line[0]), trim((string) $line[1]), trim((string) $line[2])];
        if ($precision >= 1) {
            $parts[] = trim((string) $line[3]);
        }
        if ($precision >= 2) {
            $parts[] = number_format((float) $line[4], 2, '.', '');
        }

        return implode('|~|', $parts);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function updateBooking(SageAssignedData|SageNotAssignedData $booking, array $item): void
    {
        $attributes = array_merge(
            [
                'buchungsdatum' => $item['Buchungsdatum'],
                'buchungsbetrag' => $item['Buchungsbetrag'],
                'belegnummer' => $item['Belegnummer'],
                'kst_stelle' => $item['KstStelle'],
            ],
            $this->sageBookingAccountResolver->resolve($item['KtoSoll'], $item['KtoHaben'])
        );

        if ($booking instanceof SageAssignedData) {
            // Kopien in Projektgruppen vor der Änderung suchen: Sie werden am bisherigen Betrag erkannt
            $copies = $this->sageAssignedDataService->findGroupCopies($booking);
            $this->sageAssignedDataService->update($booking, $attributes);
            foreach ($copies as $copy) {
                $this->sageAssignedDataService->update($copy, $attributes);
            }

            //dataset already assigned, no need to check if it can be assigned
            return;
        }

        $this->sageNotAssignedDataService->update($booking, $attributes);

        //KstTrager (Kostenstelle) is unique and exists only in one Project, find it
        if (!$item['KstTraeger']) {
            return;
        }
        $project = $this->projectService->getProjectByCostCenter($item['KstTraeger']);
        if (is_null($project)) {
            return;
        }

        if ($booking->project_id === null) {
            $this->sageNotAssignedDataService->update($booking, ['project_id' => $project->id]);
        }

        $this->sageBookingAssignmentService->assignToMatchingRow($booking, $project);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function createBooking(array $item): void
    {
        //same rule as before: without KstTraeger nothing is imported
        if (!$item['KstTraeger']) {
            return;
        }

        //KstTrager (Kostenstelle) is unique and exists only in one Project, find it
        $project = $this->projectService->getProjectByCostCenter($item['KstTraeger']);
        if (is_null($project)) {
            //create project unrelated SageNotAssignedData if no Project is found
            $this->sageNotAssignedDataService->createFromSageApiData($item);

            return;
        }

        $resolved = $this->sageBookingAccountResolver->resolve($item['KtoSoll'], $item['KtoHaben']);
        $cellId = $this->sageBookingAssignmentService->findTargetCellId(
            $project,
            $resolved['booking_account'] ?? (string) $item['KtoSoll'],
            (string) $item['KstStelle'],
            $resolved['booking_type'],
            true
        );

        //create project related SageNotAssignedData if not exactly one SubPositionRow matches
        if ($cellId === null) {
            $this->sageNotAssignedDataService->createFromSageApiData($item, $project->id);

            return;
        }

        $this->sageBookingAssignmentService->copyToProjectGroups(
            $this->sageAssignedDataService->createFromSageApiData($cellId, $item),
            $project
        );
    }

    /**
     * Entfernt Buchungen, deren Zeile Sage nicht mehr liefert (Rechnung in Sage anders aufgeteilt oder
     * Zeile storniert). Nur Buchungen, die der Abruf hätte enthalten müssen: gleicher Kostenträger und
     * gleicher Buchungstag wie eine gelieferte Zeile dieser Sage-ID.
     *
     * @param array<int, SageAssignedData|SageNotAssignedData> $missing
     * @param array<int, array<string, mixed>> $items
     */
    private function removeMissingBookings(array $missing, array $items): void
    {
        $fetchedScopes = array_map(
            fn (array $item): string => trim((string) $item['KstTraeger'])
                . '|~|' . $this->toDateString($item['Buchungsdatum'] ?? null),
            $items
        );

        foreach ($missing as $booking) {
            $scope = trim((string) $booking->kst_traeger) . '|~|' . $this->toDateString($booking->buchungsdatum);
            if (!in_array($scope, $fetchedScopes, true)) {
                continue;
            }

            if ($booking instanceof SageNotAssignedData) {
                $this->sageNotAssignedDataService->forceDelete($booking);
                continue;
            }

            foreach ($this->sageAssignedDataService->findGroupCopies($booking) as $copy) {
                $this->sageAssignedDataService->delete($copy);
            }
            $this->sageAssignedDataService->delete($booking);
        }
    }

    private function toDateString(mixed $date): string
    {
        try {
            return $date ? Carbon::parse($date)->toDateString() : '';
        } catch (Throwable) {
            return (string) $date;
        }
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

        // Nicht aufgelöste Sammelbuchungen (Altbestand) zählen neben ihren Einzelbuchungen doppelt
        if (!$sageNotAssignedData || $sageNotAssignedData->is_collective_booking) {
            return;
        }

        /** @var Column|null $sageColumn */
        $sageColumn = $table->columns->where('type', 'sage')->first();
        if (!$sageColumn instanceof Column) {
            $sageColumn = $this->sageBookingAssignmentService->createSageColumnForTable($project->table);
        }

        $subPositionRow = $this->createRowAfter($subPosition, (int) $request->positionBefore);

        $columns->each(function ($column, $index) use ($subPositionRow, $sageNotAssignedData): void {
            switch ($index) {
                case 0:
                    $subPositionRow->cells()->create([
                        'column_id' => $column->id,
                        'sub_position_row_id' => $subPositionRow->id,
                        'value' => $sageNotAssignedData->kto,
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
                $sageColumn = $this->sageBookingAssignmentService->createSageColumnForTable($project->table);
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
                            'value' => $sageAssignedData->kto,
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
            $sageColumn = $this->sageBookingAssignmentService->createSageColumnForTable($project->table);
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
                            'value' => $sageAssignedData->kto,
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
