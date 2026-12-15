<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Models\CollectiveBookings\CollectiveBooking;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Repositories\SageAssignedDataRepository;
use Artwork\Modules\Budget\Services\CollectiveBookings\CollectiveBookingService;
use Artwork\Modules\Budget\Services\CollectiveBookings\HandlesCollectiveBookings;
use Illuminate\Database\Eloquent\Collection;

class SageAssignedDataService implements CollectiveBookingService
{
    use HandlesCollectiveBookings;

    public function __construct(
        private readonly SageAssignedDataRepository $sageAssignedDataRepository,
        private readonly SageNotAssignedDataService $sageNotAssignedDataService,
        private readonly ColumnCellService $columnCellService,
        private readonly SageBookingLogRecorder $sageBookingLogRecorder,
    ) {
    }

    private function recalculateForCell(?int $columnCellId): void
    {
        if ($columnCellId === null) {
            return;
        }

        $cell = ColumnCell::find($columnCellId);
        if ($cell?->sub_position_row_id) {
            $this->columnCellService->recalculateAutomaticColumns($cell->sub_position_row_id);
        }
    }

    public function create(array $attributes): SageAssignedData
    {
        $sageAssignedData = new SageAssignedData($attributes);

        $this->sageAssignedDataRepository->save($sageAssignedData);

        $this->recalculateForCell($sageAssignedData->column_cell_id);

        $this->sageBookingLogRecorder->record('created', $sageAssignedData);

        return $sageAssignedData;
    }

    public function update(SageAssignedData $sageAssignedData, array $attributes): SageAssignedData
    {
        $this->sageAssignedDataRepository->update($sageAssignedData, $attributes);

        // Nur echte Änderungen protokollieren: der tägliche Watermark-Sync liest den
        // letzten Buchungstag jedes Mal neu ein — ohne Guard entstünden täglich
        // "updated"-Einträge für unveränderte Buchungen
        if ($sageAssignedData->wasChanged()) {
            $this->sageBookingLogRecorder->record('updated', $sageAssignedData);
        }

        return $sageAssignedData;
    }

    public function createFromSageApiData(
        ?int $columnCellId,
        array $sageApiData,
        CollectiveBooking|null $collectiveBooking = null,
    ): SageAssignedData {
        $attributes = [
            'column_cell_id' => $columnCellId,
            'sage_id' => $sageApiData['ID'],
            'tan' => $sageApiData['Tan'],
            'periode' => $sageApiData['Periode'],
            'kto_haben' => $sageApiData['KtoHaben'],
            'kreditor' => $sageApiData['Kreditor'] ?? '',
            'buchungstext' => $sageApiData['Buchungstext'],
            'buchungsbetrag' => $sageApiData['Buchungsbetrag'],
            'belegnummer' => $sageApiData['Belegnummer'],
            'belegdatum' => $sageApiData['Belegdatum'],
            'kto_soll' => $sageApiData['KtoSoll'],
            'sa_kto' => $sageApiData['SaKto'] ?? '',
            'kst_traeger' => $sageApiData['KstTraeger'],
            'kst_stelle' => $sageApiData['KstStelle'],
            'buchungsdatum' => $sageApiData['Buchungsdatum'],
            'is_collective_booking' => false,
            'parent_booking_id' => $collectiveBooking?->id,
        ];

        return $this->create($attributes);
    }

    public function createFromSageNotAssignedData(
        int|null $columnCellId,
        SageNotAssignedData $sageNotAssignedData,
        CollectiveBooking|null $newParent = null
    ): SageAssignedData {
        $sageAssignedData = $this->create([
            'column_cell_id' => $columnCellId,
            'sage_id' => $sageNotAssignedData->sage_id,
            'tan' => $sageNotAssignedData->tan,
            'periode' => $sageNotAssignedData->periode,
            'kto_haben' => $sageNotAssignedData->kto_haben,
            'kreditor' => $sageNotAssignedData->kreditor,
            'buchungstext' => $sageNotAssignedData->buchungstext,
            'buchungsbetrag' => $sageNotAssignedData->buchungsbetrag,
            'belegnummer' => $sageNotAssignedData->belegnummer,
            'belegdatum' => $sageNotAssignedData->belegdatum,
            'kto_soll' => $sageNotAssignedData->kto_soll,
            'sa_kto' => $sageNotAssignedData->sa_kto,
            'kst_traeger' => $sageNotAssignedData->kst_traeger,
            'kst_stelle' => $sageNotAssignedData->kst_stelle,
            'buchungsdatum' => $sageNotAssignedData->buchungsdatum,
            'is_collective_booking' => $sageNotAssignedData->is_collective_booking,
            'parent_booking_id' => $newParent?->id,
        ]);
        if ($sageNotAssignedData->is_collective_booking) {
            foreach ($sageNotAssignedData->findChildren()->get() as $child) {
                $this->createFromSageNotAssignedData(null, $child, $sageAssignedData);
            }
            $this->sageNotAssignedDataService->deleteChildData($sageNotAssignedData);
        }
        $this->sageNotAssignedDataService->forceDelete($sageNotAssignedData);

        return $sageAssignedData;
    }

    public function delete(SageAssignedData $sageAssignedData): void
    {
        $columnCellId = $sageAssignedData->column_cell_id;
        $this->sageAssignedDataRepository->delete($sageAssignedData);
        // Erst nach erfolgreichem Delete protokollieren — sonst behauptet das
        // Protokoll bei einem Fehler eine Löschung, die nie passiert ist
        $this->sageBookingLogRecorder->record('deleted', $sageAssignedData);
        $this->recalculateForCell($columnCellId);
    }

    public function forceDelete(SageAssignedData $sageAssignedData): bool
    {
        $columnCellId = $sageAssignedData->column_cell_id;
        $result = $this->sageAssignedDataRepository->forceDelete($sageAssignedData);
        if ($result) {
            $this->sageBookingLogRecorder->record('deleted', $sageAssignedData);
        }
        $this->recalculateForCell($columnCellId);
        return $result;
    }

    public function findBySageId(int $sageId): SageAssignedData|null
    {
        return $this->sageAssignedDataRepository->findBySageId($sageId);
    }

    public function findAllBySageIdExcluded(int $sageId, array $excludedIds): Collection
    {
        return $this->sageAssignedDataRepository->findAllBySageIdExcluded($sageId, $excludedIds);
    }

    public function forceDeleteAll(): void
    {
        $this->sageAssignedDataRepository->forceDeleteAll();
    }

    public function findParentBookingByIdentifiers(
        ...$identifiers
    ): SageAssignedData|null {
        [
            $sageId,
            $ktoSoll,
            $ktoHaben,
            $kstTraeger
        ] = $identifiers;

        return $this->sageAssignedDataRepository->findParentBookingBySageIdKtoSollAndKtoHabenTraeger(
            $sageId,
            $ktoSoll,
            $ktoHaben,
            $kstTraeger
        );
    }

    /**
     * Zugeordnete Sammelbuchungen zu einer Sage-Buchung (das Original und Kopien in Projektgruppen).
     *
     * Ältere Versionen haben beim Ziehen auf eine Budgetzeile das Sammelbuchungs-Kennzeichen verloren.
     * Findet sich keine Sammelbuchung, gilt deshalb eine einzelne zugeordnete Buchung mit denselben
     * Kennungen und dem Gesamtbetrag als die Sammelbuchung; der Import setzt das Kennzeichen wieder.
     *
     * @return Collection<int, SageAssignedData>
     */
    public function findCollectiveParentsForImport(
        float $amount,
        string $sageId,
        string $ktoSoll,
        string $ktoHaben,
        string $kstTraeger
    ): Collection {
        $candidates = $this->sageAssignedDataRepository->findParentlessBookingsByIdentifiers(
            $sageId,
            $ktoSoll,
            $ktoHaben,
            $kstTraeger
        );

        $parents = $candidates->where('is_collective_booking', true)->values();
        if ($parents->isNotEmpty()) {
            return $parents;
        }

        return $candidates
            ->filter(
                static fn (SageAssignedData $booking): bool =>
                    abs((float) $booking->buchungsbetrag - $amount) < 0.005
            )
            ->values();
    }

    /**
     * Löscht die Einzelbuchungen einer Sammelbuchung. Einzelbuchungen, die ältere Versionen einzeln einer
     * Budgetzeile zugeordnet haben, laufen über delete(), damit die Zeile neu rechnet und der Vorgang
     * im Protokoll steht.
     */
    public function deleteChildBookingsByIdentifiers(
        string $sageId,
        string $ktoSoll,
        string $ktoHaben,
        string $kstTraeger
    ): void {
        $children = $this->sageAssignedDataRepository->findChildBookingsByIdentifiers(
            $sageId,
            $ktoSoll,
            $ktoHaben,
            $kstTraeger
        );

        foreach ($children as $child) {
            if ($child->column_cell_id !== null) {
                $this->delete($child);
                continue;
            }
            $child->delete();
        }
    }

    /**
     * Legt eine Kopie der Buchung samt Einzelbuchungen in einer weiteren Zelle an (Projektgruppen).
     */
    public function copyToCell(SageAssignedData $sageAssignedData, int $columnCellId): SageAssignedData
    {
        $copy = $this->create(array_merge(
            $sageAssignedData->only($sageAssignedData->getFillable()),
            ['column_cell_id' => $columnCellId, 'parent_booking_id' => null]
        ));

        foreach ($sageAssignedData->findChildren()->get() as $child) {
            $this->create(array_merge(
                $child->only($child->getFillable()),
                ['column_cell_id' => null, 'parent_booking_id' => $copy->id]
            ));
        }

        return $copy;
    }

    public function findBookingByIdentifiers(
        ...$identifiers
    ): SageAssignedData|null {
        [
            $sageId,
            $ktoSoll,
            $ktoHaben,
            $kstTraeger
        ] = $identifiers;

        return $this->sageAssignedDataRepository->findBookingBySageIdKtoSollAndKtoHabenTraeger(
            $sageId,
            $ktoSoll,
            $ktoHaben,
            $kstTraeger
        );
    }

    // restore
    public function restore(SageAssignedData $sageAssignedData): void
    {
        $this->sageAssignedDataRepository->restore($sageAssignedData);
    }
}
