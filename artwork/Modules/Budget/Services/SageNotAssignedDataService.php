<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Repositories\SageNotAssignedDataRepository;
use Artwork\Modules\Project\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Redirect;

readonly class SageNotAssignedDataService
{
    public function __construct(
        private SageNotAssignedDataRepository $sageNotAssignedDataRepository,
        private SageBookingLogRecorder $sageBookingLogRecorder,
        private ColumnCellService $columnCellService,
        private SageBookingAccountResolver $sageBookingAccountResolver,
    ) {
    }

    public function create(array $attributes): SageNotAssignedData
    {
        $sageNotAssignedData = new SageNotAssignedData($attributes);

        $this->sageNotAssignedDataRepository->save($sageNotAssignedData);

        $this->sageBookingLogRecorder->record('created', $sageNotAssignedData);

        return $sageNotAssignedData;
    }

    public function update(SageNotAssignedData $sageNotAssignedData, array $attributes): SageNotAssignedData
    {
        $this->sageNotAssignedDataRepository->update($sageNotAssignedData, $attributes);

        // Nur echte Änderungen protokollieren (siehe SageAssignedDataService::update)
        if ($sageNotAssignedData->wasChanged()) {
            $this->sageBookingLogRecorder->record('updated', $sageNotAssignedData);
        }

        return $sageNotAssignedData;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createFromSageApiData(
        array $data,
        int|null $projectId = null,
    ): SageNotAssignedData {
        return $this->create(array_merge(
            [
                'project_id' => $projectId,
                'sage_id' => $data['ID'],
                'tan' => $data['Tan'],
                'periode' => $data['Periode'],
                'kto_haben' => $data['KtoHaben'],
                'kreditor' => $data['Kreditor'] ?? '',
                'buchungstext' => $data['Buchungstext'],
                'buchungsbetrag' => $data['Buchungsbetrag'],
                'belegnummer' => $data['Belegnummer'],
                'belegdatum' => $data['Belegdatum'],
                'kto_soll' => $data['KtoSoll'],
                'sa_kto' => $data['SaKto'] ?? '',
                'kst_traeger' => $data['KstTraeger'],
                'kst_stelle' => $data['KstStelle'],
                'buchungsdatum' => $data['Buchungsdatum'],
                'is_collective_booking' => false,
                'parent_booking_id' => null,
            ],
            $this->sageBookingAccountResolver->resolve($data['KtoSoll'], $data['KtoHaben'])
        ));
    }

    public function createFromSageAssignedData(
        SageAssignedData $sageAssignedData,
        int|null $projectId = null,
        bool $assignmentRemovedManually = false,
    ): SageNotAssignedData {
        return $this->create([
            'project_id' => $projectId,
            'assignment_removed_manually' => $assignmentRemovedManually,
            'sage_id' => $sageAssignedData->sage_id,
            'tan' => $sageAssignedData->tan,
            'periode' => $sageAssignedData->periode,
            'kto_haben' => $sageAssignedData->kto_haben,
            'kreditor' => $sageAssignedData->kreditor,
            'buchungstext' => $sageAssignedData->buchungstext,
            'buchungsbetrag' => $sageAssignedData->buchungsbetrag,
            'belegnummer' => $sageAssignedData->belegnummer,
            'belegdatum' => $sageAssignedData->belegdatum,
            'kto_soll' => $sageAssignedData->kto_soll,
            'sa_kto' => $sageAssignedData->sa_kto,
            'kst_traeger' => $sageAssignedData->kst_traeger,
            'kst_stelle' => $sageAssignedData->kst_stelle,
            'buchungsdatum' => $sageAssignedData->buchungsdatum,
            'is_collective_booking' => false,
            'parent_booking_id' => null,
            'booking_type' => $sageAssignedData->booking_type,
            'booking_account' => $sageAssignedData->booking_account,
            'part_of_collective_booking' => $sageAssignedData->part_of_collective_booking,
        ]);
    }

    public function findBySageId(int $sageId): SageNotAssignedData|null
    {
        return $this->sageNotAssignedDataRepository->findBySageId($sageId);
    }

    public function findBySageIdKtoSollAndKtoHaben(
        int $sageId,
        string $ktoSoll,
        string $ktoHaben
    ): SageNotAssignedData|null {
        return $this->sageNotAssignedDataRepository->findBySageIdKtoSollAndKtoHaben($sageId, $ktoSoll, $ktoHaben);
    }

    public function delete(SageNotAssignedData $sageNotAssignedData): void
    {
        $this->sageNotAssignedDataRepository->delete($sageNotAssignedData);

        // Erst nach erfolgreichem Delete protokollieren (siehe SageAssignedDataService)
        $this->sageBookingLogRecorder->record('deleted', $sageNotAssignedData);
    }

    public function forceDelete(SageNotAssignedData $sageNotAssignedData): bool
    {
        $result = $this->sageNotAssignedDataRepository->forceDelete($sageNotAssignedData);

        if ($result) {
            $this->sageBookingLogRecorder->record('deleted', $sageNotAssignedData);
        }

        return $result;
    }

    public function getTrashed(): Collection
    {
        return $this->sageNotAssignedDataRepository->getTrashed();
    }

    public function restore(SageNotAssignedData $sageNotAssignedData): bool
    {
        return $this->sageNotAssignedDataRepository->restore($sageNotAssignedData);
    }

    /**
     * Ordnet eine nicht zugeordnete Buchung der Sage-Zelle einer Budgetzeile zu, wenn KTO und KST
     * der Zeile zur Buchung passen.
     *
     * Verglichen wird mit den ersten beiden Spalten der Tabelle (KTO, KST); beim KTO zählen führende Nullen
     * nicht. Als KTO der Buchung gilt das über die Kontenpflege erkannte Buchungskonto. Ohne erkanntes
     * Buchungskonto passen Sachkonto (sa_kto) und Soll-Konto (kto_soll): Die Listen "Sage-Daten" zeigen das
     * Soll-Konto, wenn kein Sachkonto hinterlegt ist, und der Import ordnet über das Soll-Konto zu.
     */
    public function moveSageData(SageNotAssignedData $sageNotAssignedData, ColumnCell $columnCell)
    {
        // Altbestand: eine noch nicht aufgelöste Sammelbuchung ("Mutter") würde neben ihren
        // Einzelbuchungen doppelt zählen und lässt sich deshalb nicht zuordnen
        if ($sageNotAssignedData->is_collective_booking) {
            return Redirect::back()->with(
                'error',
                __('flash-messages.budget-drag-and-drop.error.drop')
            );
        }

        $rowCells = $columnCell->subPositionRow->cells()->get()->keyBy('column_id');
        $keyColumnIds = Column::query()
            ->where('table_id', $columnCell->column?->table_id)
            ->orderBy('position')
            ->limit(2)
            ->pluck('id');

        $rowKto = SageBookingAccountResolver::normalizeAccountNumber(
            (string) $rowCells->get($keyColumnIds->get(0))?->value
        );
        $rowKst = trim((string) $rowCells->get($keyColumnIds->get(1))?->value);

        // Mit erkanntem Buchungskonto zählt nur dieses; sonst wie bisher Sachkonto oder Soll-Konto
        $bookingAccount = trim((string) $sageNotAssignedData->booking_account);
        $bookingKtos = array_filter(
            array_map(
                SageBookingAccountResolver::normalizeAccountNumber(...),
                $bookingAccount !== ''
                    ? [$bookingAccount]
                    : [(string) $sageNotAssignedData->sa_kto, (string) $sageNotAssignedData->kto_soll]
            ),
            static fn (string $kto): bool => $kto !== ''
        );

        $ktoMatches = $keyColumnIds->count() === 2 && in_array($rowKto, $bookingKtos, true);
        $kstMatches = $rowKst !== '' && $rowKst === trim((string) $sageNotAssignedData->kst_stelle);

        if ($ktoMatches && $kstMatches) {
            $bookingAmount = $sageNotAssignedData->buchungsbetrag;

            app(SageAssignedDataService::class)->createFromSageNotAssignedData(
                $columnCell->id,
                $sageNotAssignedData
            );

            $columnCell->update(
                [
                    'value' => floatval(str_replace(',', '.', $columnCell->value)) +
                        floatval(str_replace(',', '.', $bookingAmount))
                ]
            );

            // Summen- und Differenzspalten, die auf der Sage-Spalte aufbauen, mitziehen
            $this->columnCellService->recalculateAutomaticColumns($columnCell->sub_position_row_id);

            return Redirect::back();
        } else {
            return Redirect::back()->with(
                'error',
                __('flash-messages.budget-drag-and-drop.error.drop')
            );
        }
    }

    public function forceDeleteAll(): void
    {
        $this->sageNotAssignedDataRepository->forceDeleteAll();
    }

    public function getForFrontend(?Project $project): Collection
    {
        return $this->sageNotAssignedDataRepository->getForFrontend($project?->id)->get();
    }
}
