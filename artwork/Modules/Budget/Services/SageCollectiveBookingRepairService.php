<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Führt Sammelbuchungen wieder mit ihren Einzelbuchungen zusammen, die ältere Versionen des Sage-Imports
 * über beide Sage-Tabellen verteilt haben (Einzelbuchungen einzeln in Budgetzeilen, Sammelbuchung daneben
 * als „nicht zugeordnet“; beim Ziehen verlorenes Sammelbuchungs-Kennzeichen).
 *
 * Arbeitet nur auf den vorhandenen Daten, ohne Sage-Abruf. Zielzustand ist derselbe wie nach dem Import:
 * Einzelbuchungen liegen in der Tabelle ihrer Sammelbuchung und hängen nie selbst an einer Budgetzeile.
 * Budgetzuordnungen werden dabei nie aufgehoben: Liegen die Einzelbuchungen in verschiedenen Budgetzeilen,
 * bleibt der Fall unverändert und wird nur gemeldet.
 */
class SageCollectiveBookingRepairService
{
    public const string RESULT_REPAIRED = 'repaired';
    public const string RESULT_SKIPPED = 'skipped';

    private const array IDENTIFIER_COLUMNS = ['sage_id', 'kto_soll', 'kto_haben', 'kst_traeger'];

    public function __construct(private readonly ColumnCellService $columnCellService)
    {
    }

    /**
     * @return array{
     *     checked: int,
     *     repaired: array<int, array<string, mixed>>,
     *     skipped: array<int, array<string, mixed>>
     * }
     */
    public function repair(bool $dryRun = false): array
    {
        $report = ['checked' => 0, 'repaired' => [], 'skipped' => []];

        foreach ($this->collectiveBookingIdentifiers() as $identifiers) {
            $report['checked']++;

            DB::beginTransaction();
            try {
                $result = $this->repairBooking($identifiers);
                $dryRun ? DB::rollBack() : DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                report($e);
                $result = [self::RESULT_SKIPPED, $e->getMessage()];
            }

            if ($result !== null) {
                $report[$result[0]][] = $identifiers + ['reason' => $result[1]];
            }
        }

        return $report;
    }

    /**
     * Kennungen aller Buchungen, die als Sammelbuchung markiert sind oder an einer hängen.
     *
     * @return Collection<int, array<string, string>>
     */
    private function collectiveBookingIdentifiers(): Collection
    {
        $select = static fn (Builder $query): Collection => $query
            ->where(static function (Builder $query): void {
                $query->where('is_collective_booking', true)->orWhereNotNull('parent_booking_id');
            })
            ->distinct()
            ->toBase()
            ->get(self::IDENTIFIER_COLUMNS);

        return $select(SageAssignedData::query())
            ->concat($select(SageNotAssignedData::query()))
            ->map(static fn (object $row): array => array_map('strval', (array) $row))
            ->unique()
            ->values();
    }

    /**
     * @param array<string, string> $identifiers
     * @return array{0: string, 1: string}|null null, wenn die Sammelbuchung in Ordnung ist
     */
    private function repairBooking(array $identifiers): ?array
    {
        $assigned = SageAssignedData::query()->where($identifiers)->orderBy('id')->get();
        $notAssigned = SageNotAssignedData::query()->where($identifiers)->orderBy('id')->get();

        $assignedParents = $assigned->where('is_collective_booking', true)->whereNull('parent_booking_id')->values();
        $notAssignedParents = $notAssigned->where('is_collective_booking', true)->values();
        $assignedChildren = $assigned->where('is_collective_booking', false)->whereNotNull('parent_booking_id');
        $notAssignedChildren = $notAssigned->where('is_collective_booking', false)->whereNotNull('parent_booking_id');

        $amountOfNotAssignedParent = (float) $notAssignedParents->first()?->buchungsbetrag;
        // Beim Ziehen verlorenes Kennzeichen: einzelne zugeordnete Buchung mit dem Gesamtbetrag
        $formerParents = $assigned->where('is_collective_booking', false)->whereNull('parent_booking_id');
        $hasDuplicateOfNotAssignedParent = $notAssignedParents->isNotEmpty() && $formerParents->contains(
            static fn (SageAssignedData $booking): bool =>
                abs((float) $booking->buchungsbetrag - $amountOfNotAssignedParent) < 0.005
        );

        if (
            !$hasDuplicateOfNotAssignedParent
            && $this->isHealthy($assignedParents, $notAssignedParents, $assignedChildren, $notAssignedChildren)
        ) {
            return null;
        }

        if ($assignedParents->count() > 1) {
            return [self::RESULT_SKIPPED, 'several assigned collective bookings'];
        }

        // Aktuell sind die Einzelbuchungen, deren Sammelbuchung es noch gibt. Hängen alle an einer gelöschten
        // Sammelbuchung (nach dem Ziehen ohne späteren Import), sind diese verwaisten die Einzelbuchungen.
        $parentIds = $assignedParents->pluck('id')->concat($notAssignedParents->pluck('id'))->unique();
        $children = $assignedChildren->concat($notAssignedChildren);
        $currentChildren = $children->whereIn('parent_booking_id', $parentIds)->values();
        $staleChildren = $children->whereNotIn('parent_booking_id', $parentIds)->values();
        if ($currentChildren->isEmpty()) {
            [$currentChildren, $staleChildren] = [$staleChildren, collect()];
        }

        if ($currentChildren->isEmpty()) {
            return [self::RESULT_SKIPPED, 'collective booking without single bookings, import it again'];
        }

        $amount = round($currentChildren->sum(static fn (Model $child): float => (float) $child->buchungsbetrag), 2);

        $target = $assignedParents->first() ?? $formerParents->first(
            static fn (SageAssignedData $booking): bool => abs((float) $booking->buchungsbetrag - $amount) < 0.005
        );

        $notAssignedParent = $notAssignedParents->first();
        $affectedCellIds = $currentChildren->concat($staleChildren)
            ->map(static fn (Model $child): ?int => $child->getAttribute('column_cell_id'))
            ->filter()
            ->unique();

        if (!$target instanceof SageAssignedData) {
            $hasNotAssignedChildren = $currentChildren->contains(
                static fn (Model $child): bool => $child instanceof SageNotAssignedData
            );
            if (!$notAssignedParent || $hasNotAssignedChildren) {
                return [self::RESULT_SKIPPED, 'no collective booking found for the single bookings'];
            }

            // Alle Einzelbuchungen liegen einzeln in Budgetzeilen: nur bei genau einer Zeile zusammenführbar
            $cellIds = $currentChildren->pluck('column_cell_id')->unique();
            if ($cellIds->count() !== 1 || $cellIds->first() === null) {
                return [self::RESULT_SKIPPED, 'single bookings are assigned to different budget rows'];
            }

            $target = SageAssignedData::query()->create(array_merge(
                $notAssignedParent->only((new SageAssignedData())->getFillable()),
                ['column_cell_id' => $cellIds->first(), 'parent_booking_id' => null]
            ));
        }

        foreach ($currentChildren as $child) {
            if ($child instanceof SageAssignedData) {
                $child->update(['column_cell_id' => null, 'parent_booking_id' => $target->id]);
                continue;
            }

            SageAssignedData::query()->create(array_merge(
                $child->only($target->getFillable()),
                ['column_cell_id' => null, 'parent_booking_id' => $target->id]
            ));
            $child->forceDelete();
        }

        $staleChildren->each(static fn (Model $child): ?bool => $child->forceDelete());
        $notAssignedParents->each(static fn (SageNotAssignedData $parent): ?bool => $parent->forceDelete());

        $target->update(['is_collective_booking' => true, 'buchungsbetrag' => $amount]);

        $this->recalculateCells($affectedCellIds->push($target->column_cell_id)->filter()->unique());

        return [self::RESULT_REPAIRED, $currentChildren->count() . ' single bookings'];
    }

    /**
     * In Ordnung: alles in einer Tabelle, jede Einzelbuchung hängt an einer vorhandenen Sammelbuchung und
     * keine Einzelbuchung selbst an einer Budgetzeile.
     *
     * @param Collection<int, SageAssignedData> $assignedParents
     * @param Collection<int, SageNotAssignedData> $notAssignedParents
     * @param Collection<int, SageAssignedData> $assignedChildren
     * @param Collection<int, SageNotAssignedData> $notAssignedChildren
     */
    private function isHealthy(
        Collection $assignedParents,
        Collection $notAssignedParents,
        Collection $assignedChildren,
        Collection $notAssignedChildren
    ): bool {
        if ($notAssignedParents->isEmpty() && $notAssignedChildren->isEmpty()) {
            return $assignedParents->isNotEmpty()
                && $assignedChildren->every(
                    static fn (SageAssignedData $child): bool => $child->column_cell_id === null
                        && $assignedParents->contains('id', $child->parent_booking_id)
                );
        }

        return $assignedParents->isEmpty()
            && $assignedChildren->isEmpty()
            && $notAssignedParents->count() === 1
            && $notAssignedChildren->every(
                static fn (SageNotAssignedData $child): bool =>
                    $child->parent_booking_id === $notAssignedParents->first()->id
            );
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
