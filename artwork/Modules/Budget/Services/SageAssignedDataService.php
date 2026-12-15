<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Repositories\SageAssignedDataRepository;
use Illuminate\Database\Eloquent\Collection;

class SageAssignedDataService
{
    public function __construct(
        private readonly SageAssignedDataRepository $sageAssignedDataRepository,
        private readonly SageNotAssignedDataService $sageNotAssignedDataService,
        private readonly ColumnCellService $columnCellService,
        private readonly SageBookingLogRecorder $sageBookingLogRecorder,
        private readonly SageBookingAccountResolver $sageBookingAccountResolver,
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

        // Summen- und Differenzspalten, die auf der Sage-Spalte aufbauen, mitziehen
        if ($sageAssignedData->wasChanged('buchungsbetrag')) {
            $this->recalculateForCell($sageAssignedData->column_cell_id);
        }

        return $sageAssignedData;
    }

    /**
     * @param array<string, mixed> $sageApiData
     */
    public function createFromSageApiData(
        ?int $columnCellId,
        array $sageApiData,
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
            'parent_booking_id' => null,
        ];

        return $this->create(array_merge(
            $attributes,
            $this->sageBookingAccountResolver->resolve($sageApiData['KtoSoll'], $sageApiData['KtoHaben'])
        ));
    }

    public function createFromSageNotAssignedData(
        int|null $columnCellId,
        SageNotAssignedData $sageNotAssignedData,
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
            'is_collective_booking' => false,
            'parent_booking_id' => null,
            'booking_type' => $sageNotAssignedData->booking_type,
            'booking_account' => $sageNotAssignedData->booking_account,
            'part_of_collective_booking' => $sageNotAssignedData->part_of_collective_booking,
        ]);
        $this->sageNotAssignedDataService->forceDelete($sageNotAssignedData);

        return $sageAssignedData;
    }

    /**
     * Hebt die Zuordnung zu einer Budgetzeile auf: Die Buchung geht zurück unter „Projektbezogene
     * Sage-Daten“ ihres Projekts. Andere Buchungen derselben Sage-Rechnung bleiben, wo sie sind; mit
     * entfernt werden nur die Kopien genau dieser Buchung in Projektgruppen.
     *
     * @param (callable(SageAssignedData): bool)|null $mayRemoveCopy Kopien, für die das false liefert,
     *     bleiben stehen (z. B. Projektgruppe ohne Budgetzugriff der handelnden Person)
     */
    public function unassign(
        SageAssignedData $sageAssignedData,
        ?callable $mayRemoveCopy = null,
        bool $removedManually = false
    ): ?SageNotAssignedData {
        if ($sageAssignedData->is_group_copy) {
            // Die Buchung selbst bleibt in ihrem Projekt zugeordnet, nur die Kopie in der Gruppe fällt weg
            $this->forceDelete($sageAssignedData);

            return null;
        }

        foreach ($this->findGroupCopies($sageAssignedData) as $copy) {
            if ($mayRemoveCopy === null || $mayRemoveCopy($copy)) {
                $this->forceDelete($copy);
            }
        }

        $projectId = $sageAssignedData->columnCell?->subPositionRow?->subPosition?->mainPosition?->table?->project_id;
        $sageNotAssignedData = $this->sageNotAssignedDataService->createFromSageAssignedData(
            $sageAssignedData,
            $projectId,
            $removedManually
        );
        $this->forceDelete($sageAssignedData);

        return $sageNotAssignedData;
    }

    /**
     * Kopien derselben Sage-Zeile in Budgettabellen von Projektgruppen.
     *
     * @return Collection<int, SageAssignedData>
     */
    public function findGroupCopies(SageAssignedData $sageAssignedData): Collection
    {
        return $this->sageAssignedDataRepository->findGroupCopies($sageAssignedData);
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

    public function forceDeleteAll(): void
    {
        $this->sageAssignedDataRepository->forceDeleteAll();
    }

    /**
     * Legt eine Kopie der Buchung in einer weiteren Zelle an (Budgettabelle einer Projektgruppe).
     */
    public function copyToCell(SageAssignedData $sageAssignedData, int $columnCellId): SageAssignedData
    {
        return $this->create(array_merge(
            $sageAssignedData->only($sageAssignedData->getFillable()),
            ['column_cell_id' => $columnCellId, 'parent_booking_id' => null, 'is_group_copy' => true]
        ));
    }

    // restore
    public function restore(SageAssignedData $sageAssignedData): void
    {
        $this->sageAssignedDataRepository->restore($sageAssignedData);
    }
}
