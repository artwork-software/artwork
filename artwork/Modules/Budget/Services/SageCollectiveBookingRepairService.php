<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageAssignedDataComment;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bringt vorhandene Sage-Buchungen auf den aktuellen Stand, ohne Sage-Abruf:
 *
 * - Sammelbuchungen älterer Importe („Mutter“ mit angehängten Einzelbuchungen) werden aufgelöst. Im Budget
 *   stehen danach nur noch die Einzelbuchungen; eine Einzelbuchung ohne eigene Budgetzeile übernimmt die
 *   Zeile ihrer Sammelbuchung, damit keine Zuordnung und kein Betrag verloren geht.
 * - Kopien in Budgettabellen von Projektgruppen werden als Kopie gekennzeichnet.
 * - Buchungsart (Soll/Haben) und Buchungskonto werden über die Kontenpflege neu bestimmt.
 * - Nicht zugeordnete Buchungen eines Projekts werden zugeordnet, wenn jetzt genau eine Budgetzeile passt.
 *
 * Mehrfach ausführbar: Buchungen, die schon stimmen, bleiben unberührt.
 */
class SageCollectiveBookingRepairService
{
    public function __construct(
        private readonly ColumnCellService $columnCellService,
        private readonly SageBookingAccountResolver $sageBookingAccountResolver,
        private readonly SageCollectiveBookingService $sageCollectiveBookingService,
        private readonly SageBookingAssignmentService $sageBookingAssignmentService,
    ) {
    }

    /**
     * @return array{
     *     group_copies: int,
     *     dissolved: int,
     *     booking_types: int,
     *     assigned: int,
     *     failed: array<int, array{sage_id: string, reason: string}>
     * }
     */
    public function repair(bool $dryRun = false): array
    {
        $report = ['group_copies' => 0, 'dissolved' => 0, 'booking_types' => 0, 'assigned' => 0, 'failed' => []];

        $this->sageBookingAccountResolver->reset();

        DB::beginTransaction();
        try {
            $report['group_copies'] = $this->markGroupCopies();

            foreach ($this->legacySageIds() as $sageId) {
                DB::beginTransaction();
                try {
                    if ($this->normalizeLegacy($sageId)) {
                        $report['dissolved']++;
                    }
                    DB::commit();
                } catch (\Throwable $e) {
                    DB::rollBack();
                    report($e);
                    $report['failed'][] = ['sage_id' => (string) $sageId, 'reason' => $e->getMessage()];
                }
            }

            $changedNotAssigned = $this->backfillBookingTypes($report);
            $report['assigned'] = $this->assignNotAssigned($changedNotAssigned);

            $this->collectiveSageIds()->each(
                fn (int|string $sageId) => $this->sageCollectiveBookingService->refreshFlag($sageId)
            );

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $report;
    }

    /**
     * Löst die Sammelbuchung einer Sage-ID aus älteren Importen auf. Liefert false, wenn es nichts
     * aufzulösen gab.
     */
    public function normalizeLegacy(int|string $sageId): bool
    {
        $assigned = SageAssignedData::query()->where('sage_id', $sageId)->orderBy('id')->get();
        $notAssigned = SageNotAssignedData::withTrashed()->where('sage_id', $sageId)->orderBy('id')->get();

        $isLegacy = static fn (Model $booking): bool =>
            (bool) $booking->is_collective_booking || $booking->parent_booking_id !== null;
        if (!$assigned->contains($isLegacy) && !$notAssigned->contains($isLegacy)) {
            return false;
        }

        $affectedCellIds = $assigned->pluck('column_cell_id')->filter()->unique()->values();
        /** @var Collection<int, Model> $formerChildren */
        $formerChildren = collect();

        foreach ($assigned->where('is_collective_booking', true)->whereNull('parent_booking_id') as $parent) {
            $children = $assigned
                ->where('parent_booking_id', $parent->id)
                ->where('is_collective_booking', false)
                ->values();

            foreach ($children as $child) {
                $inheritsCell = $child->column_cell_id === null;
                $child->update([
                    'parent_booking_id' => null,
                    'column_cell_id' => $inheritsCell ? $parent->column_cell_id : $child->column_cell_id,
                    'is_group_copy' => $inheritsCell ? $parent->is_group_copy : $child->is_group_copy,
                ]);
                $formerChildren->push($child);
            }

            if ($children->isNotEmpty()) {
                SageAssignedDataComment::query()
                    ->where('sage_assigned_data_id', $parent->id)
                    ->update(['sage_assigned_data_id' => $children->first()->id]);
            }
        }

        foreach ($notAssigned->where('is_collective_booking', true) as $parent) {
            foreach ($notAssigned->where('parent_booking_id', $parent->id) as $child) {
                $child->update([
                    'parent_booking_id' => null,
                    'project_id' => $child->project_id ?? $parent->project_id,
                ]);
                $formerChildren->push($child);
            }
        }

        // Einzelbuchungen, deren Sammelbuchung in der jeweils anderen Tabelle lag oder schon gelöscht ist
        foreach ($assigned->concat($notAssigned) as $booking) {
            if ($booking->parent_booking_id === null) {
                continue;
            }
            $booking->update(['parent_booking_id' => null]);
            $formerChildren->push($booking);
        }

        // Zugeordnete Einzelbuchungen ohne Budgetzeile und ohne Sammelbuchung, von der sie eine erben könnten
        foreach ($assigned as $booking) {
            if ($booking->is_collective_booking || $booking->column_cell_id !== null) {
                continue;
            }
            SageNotAssignedData::query()->create(array_merge(
                $booking->only((new SageNotAssignedData())->getFillable()),
                ['project_id' => null]
            ));
            $booking->delete();
            $assigned = $assigned->reject(static fn (SageAssignedData $other): bool => $other->is($booking));
        }

        $this->removeFormerParents($assigned, $notAssigned, $formerChildren);

        $this->recalculateCells(
            $affectedCellIds->concat(
                SageAssignedData::query()->where('sage_id', $sageId)->pluck('column_cell_id')->filter()
            )->unique()
        );
        $this->sageCollectiveBookingService->refreshFlag($sageId);

        return true;
    }

    /**
     * Die Sammelbuchung selbst fällt weg, sobald es Einzelbuchungen zu ihr gibt: als gekennzeichnete
     * Sammelbuchung oder als einzelne Buchung mit dem Gesamtbetrag der Einzelbuchungen (ältere Versionen
     * verloren beim Ziehen auf eine Budgetzeile das Kennzeichen). Ohne Einzelbuchungen bleibt sie als
     * gewöhnliche Buchung stehen; der nächste Import ersetzt sie durch ihre Einzelbuchungen.
     *
     * @param Collection<int, SageAssignedData> $assigned
     * @param Collection<int, SageNotAssignedData> $notAssigned
     * @param Collection<int, Model> $formerChildren
     */
    private function removeFormerParents(
        Collection $assigned,
        Collection $notAssigned,
        Collection $formerChildren
    ): void
    {
        $coarseKey = static fn (Model $booking): string => implode('|', [
            trim((string) $booking->kto_soll),
            trim((string) $booking->kto_haben),
            trim((string) $booking->kst_traeger),
        ]);
        $childrenByKey = $formerChildren
            ->reject(static fn (Model $child): bool => (bool) $child->getAttribute('is_group_copy'))
            ->groupBy($coarseKey);
        $isFormerChild = static fn (Model $booking): bool => $formerChildren->contains(
            static fn (Model $child): bool => $child->is($booking)
        );

        foreach ($assigned->concat($notAssigned) as $booking) {
            if ($isFormerChild($booking)) {
                continue;
            }

            /** @var Collection<int, Model> $children */
            $children = $childrenByKey->get($coarseKey($booking), collect());
            $carriesTotal = $children->count() >= 2 && abs(
                (float) $booking->buchungsbetrag
                - $children->sum(static fn (Model $child): float => (float) $child->buchungsbetrag)
            ) < 0.005;

            if ($booking->is_collective_booking && $children->isEmpty()) {
                $booking->update(['is_collective_booking' => false]);
                continue;
            }

            if ($booking->is_collective_booking || $carriesTotal) {
                $booking instanceof SageNotAssignedData ? $booking->forceDelete() : $booking->delete();
            }
        }
    }

    /**
     * Kennzeichnet Buchungen in Budgettabellen von Projektgruppen als Kopie, wenn dieselbe Sage-Zeile auch
     * in der Budgettabelle eines Projekts zugeordnet ist.
     */
    private function markGroupCopies(): int
    {
        $inProjectOfKind = static fn (Builder $query, bool $isGroup): Builder => $query->whereHas(
            'columnCell.subPositionRow.subPosition.mainPosition.table.project',
            static fn (Builder $project): Builder => $project->where('is_group', $isGroup)
        );

        $marked = 0;
        $inProjectOfKind(SageAssignedData::query()->where('is_group_copy', false), true)
            ->orderBy('id')
            ->get()
            ->each(function (SageAssignedData $candidate) use ($inProjectOfKind, &$marked): void {
                $hasOriginal = $inProjectOfKind(
                    SageAssignedData::query()
                        ->whereKeyNot($candidate->id)
                        ->where('sage_id', $candidate->sage_id)
                        ->where('kto_soll', $candidate->kto_soll)
                        ->where('kto_haben', $candidate->kto_haben)
                        ->where('kst_traeger', $candidate->kst_traeger)
                        ->where('kst_stelle', $candidate->kst_stelle),
                    false
                )->get()->contains(
                    static fn (SageAssignedData $original): bool =>
                        abs((float) $original->buchungsbetrag - (float) $candidate->buchungsbetrag) < 0.005
                );

                if ($hasOriginal) {
                    $candidate->update(['is_group_copy' => true]);
                    $marked++;
                }
            });

        return $marked;
    }

    /**
     * @param array<string, mixed> $report
     * @return Collection<int, SageNotAssignedData> nicht zugeordnete Buchungen, deren Buchungsart oder
     *     Buchungskonto sich geändert hat
     */
    private function backfillBookingTypes(array &$report): Collection
    {
        $changedNotAssigned = collect();

        foreach ([SageAssignedData::query(), SageNotAssignedData::withTrashed()] as $query) {
            $query->orderBy('id')->chunkById(500, function ($bookings) use (&$report, $changedNotAssigned): void {
                foreach ($bookings as $booking) {
                    $resolved = $this->sageBookingAccountResolver->resolve($booking->kto_soll, $booking->kto_haben);
                    if (
                        $booking->booking_type === $resolved['booking_type']
                        && $booking->booking_account === $resolved['booking_account']
                    ) {
                        continue;
                    }

                    $booking->update($resolved);
                    $report['booking_types']++;

                    if ($booking instanceof SageNotAssignedData) {
                        $changedNotAssigned->push($booking);
                    }
                }
            });
        }

        return $changedNotAssigned;
    }

    /**
     * @param Collection<int, SageNotAssignedData> $bookings
     */
    private function assignNotAssigned(Collection $bookings): int
    {
        $assignedCount = 0;

        foreach ($bookings as $booking) {
            if ($booking->trashed() || $booking->project === null) {
                continue;
            }

            if ($this->sageBookingAssignmentService->assignToMatchingRow($booking, $booking->project)) {
                $assignedCount++;
            }
        }

        return $assignedCount;
    }

    /**
     * Sage-IDs mit Sammelbuchungen oder angehängten Einzelbuchungen aus älteren Importen.
     *
     * @return Collection<int, int|string>
     */
    private function legacySageIds(): Collection
    {
        $select = static fn (Builder $query): Collection => $query
            ->where(static function (Builder $query): void {
                $query->where('is_collective_booking', true)->orWhereNotNull('parent_booking_id');
            })
            ->distinct()
            ->pluck('sage_id');

        return $select(SageAssignedData::query())
            ->concat($select(SageNotAssignedData::withTrashed()))
            ->unique()
            ->values();
    }

    /**
     * Sage-IDs, die mehrfach vorkommen oder schon als Sammelbuchung gekennzeichnet sind.
     *
     * @return Collection<int, int|string>
     */
    private function collectiveSageIds(): Collection
    {
        $counts = SageAssignedData::query()
            ->where('is_group_copy', false)
            ->toBase()
            ->select('sage_id')
            ->unionAll(SageNotAssignedData::withTrashed()->toBase()->select('sage_id'))
            ->get()
            ->countBy('sage_id');

        $flagged = SageAssignedData::query()->where('part_of_collective_booking', true)->distinct()->pluck('sage_id')
            ->concat(
                SageNotAssignedData::withTrashed()
                    ->where('part_of_collective_booking', true)
                    ->distinct()
                    ->pluck('sage_id')
            );

        return $counts->filter(static fn (int $count): bool => $count > 1)
            ->keys()
            ->concat($flagged)
            ->unique()
            ->values();
    }

    /**
     * @param Collection<int, int> $cellIds
     */
    private function recalculateCells(Collection $cellIds): void
    {
        ColumnCell::query()
            ->whereIn('id', $cellIds)
            ->pluck('sub_position_row_id')
            ->filter()
            ->unique()
            ->each(fn (int $subPositionRowId) => $this->columnCellService->recalculateAutomaticColumns(
                $subPositionRowId
            ));
    }
}
