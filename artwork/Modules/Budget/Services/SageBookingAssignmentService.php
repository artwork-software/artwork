<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Enums\BudgetTypeEnum;
use Artwork\Modules\Budget\Enums\SageBookingTypeEnum;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Project\Models\Project;
use Illuminate\Support\Collection;

/**
 * Findet zu einer Sage-Buchung die Budgetzeile (KTO + KST) und ordnet sie dort zu.
 *
 * Haben-Buchungen suchen nur in der Einnahmen-Tabelle. Soll-Buchungen gehören in die Ausgaben-Tabelle:
 * passt dort eine Zeile, zählen Zeilen der Einnahmen-Tabelle nicht mit. So kann dasselbe Konto je eine
 * Ausgaben- und eine Einnahmenzeile haben. Nur wenn in den Ausgaben nichts passt, sucht eine Soll-Buchung
 * wie bisher auch in den Einnahmen (Buchungen ohne erkanntes Buchungskonto gelten als Soll).
 * Beim KTO zählen führende Nullen nicht.
 */
class SageBookingAssignmentService
{
    public function __construct(
        private readonly ColumnService $columnService,
        private readonly SageAssignedDataService $sageAssignedDataService,
    ) {
    }

    /**
     * Das Konto, über das der Import eine Buchung einer Budgetzeile zuordnet: das erkannte Buchungskonto,
     * sonst wie bisher das Soll-Konto.
     */
    public function matchingAccount(SageAssignedData|SageNotAssignedData $booking): string
    {
        $bookingAccount = trim((string) $booking->booking_account);

        return $bookingAccount !== '' ? $bookingAccount : trim((string) $booking->kto_soll);
    }

    /**
     * Ordnet eine nicht zugeordnete Buchung zu, wenn im Projekt genau eine Budgetzeile passt, und legt
     * Kopien in den Projektgruppen des Projekts an.
     */
    public function assignToMatchingRow(SageNotAssignedData $booking, Project $project): ?SageAssignedData
    {
        // Von Hand aufgehobene Zuordnungen bleiben aufgehoben, bis jemand die Buchung wieder selbst zuordnet
        if ($booking->assignment_removed_manually) {
            return null;
        }

        $account = $this->matchingAccount($booking);
        $kst = (string) $booking->kst_stelle;
        $bookingType = (string) $booking->booking_type;

        $cellId = $this->findTargetCellId($project, $account, $kst, $bookingType, true);
        if ($cellId === null) {
            return null;
        }

        $assigned = $this->sageAssignedDataService->createFromSageNotAssignedData($cellId, $booking);
        $this->copyToProjectGroups($assigned, $project);

        return $assigned;
    }

    /**
     * Legt die Buchung zusätzlich in jeder Projektgruppe des Projekts ab, in der eine Zeile passt.
     */
    public function copyToProjectGroups(SageAssignedData $booking, Project $project): void
    {
        if ($project->getAttribute('is_group')) {
            return;
        }

        foreach ($project->getAttribute('groups') as $projectGroup) {
            $cellId = $this->findTargetCellId(
                $projectGroup,
                $this->matchingAccount($booking),
                (string) $booking->kst_stelle,
                (string) $booking->booking_type,
                false
            );

            if ($cellId !== null) {
                $this->sageAssignedDataService->copyToCell($booking, $cellId);
            }
        }
    }

    /**
     * Sage-Zelle der Budgetzeile, zu der KTO und KST passen. Mit $unique muss genau eine Zeile passen
     * (Projekt); ohne zählt die erste passende Zeile (Projektgruppen).
     */
    public function findTargetCellId(
        Project $project,
        string $account,
        string $kst,
        string $bookingType,
        bool $unique
    ): ?int {
        $rows = $this->findMatchingRows($project, $account, $kst, $bookingType);

        if ($rows->isEmpty() || ($unique && $rows->count() !== 1)) {
            return null;
        }

        return $this->findOrCreateSageCellId($project, $rows->first());
    }

    /**
     * @return Collection<int, SubPositionRow>
     */
    public function findMatchingRows(Project $project, string $account, string $kst, string $bookingType): Collection
    {
        if ($bookingType === SageBookingTypeEnum::Credit->value) {
            return $this->findMatchingRowsInPositions($project, $account, $kst, true);
        }

        $costRows = $this->findMatchingRowsInPositions($project, $account, $kst, false);

        return $costRows->isNotEmpty()
            ? $costRows
            : $this->findMatchingRowsInPositions($project, $account, $kst, true);
    }

    /**
     * Passende Zeilen nur in der Einnahmen-Tabelle ($earnings) oder nur in der Ausgaben-Tabelle.
     *
     * @return Collection<int, SubPositionRow>
     */
    private function findMatchingRowsInPositions(
        Project $project,
        string $account,
        string $kst,
        bool $earnings
    ): Collection {
        $rows = Collection::make();
        $normalizedAccount = SageBookingAccountResolver::normalizeAccountNumber($account);
        $kst = trim($kst);

        if ($normalizedAccount === '' || $kst === '') {
            return $rows;
        }

        $project->table?->mainPositions->each(
            function (MainPosition $mainPosition) use ($rows, $normalizedAccount, $kst, $earnings): void {
                if ($this->isEarningsPosition($mainPosition) !== $earnings) {
                    return;
                }

                $mainPosition->subPositions->each(
                    function (SubPosition $subPosition) use ($rows, $normalizedAccount, $kst): void {
                        $subPosition->subPositionRows->each(
                            function (SubPositionRow $row) use ($rows, $normalizedAccount, $kst): void {
                                $values = $row->cells->map(
                                    static fn ($cell): string => trim((string) $cell->value)
                                );
                                $hasAccount = $values->contains(
                                    static fn (string $value): bool => $value !== ''
                                        && SageBookingAccountResolver::normalizeAccountNumber($value)
                                            === $normalizedAccount
                                );

                                if ($hasAccount && $values->contains($kst)) {
                                    $rows->push($row);
                                }
                            }
                        );
                    }
                );
            }
        );

        return $rows;
    }

    public function findOrCreateSageCellId(Project $project, SubPositionRow $subPositionRow): int
    {
        $table = $project->table;

        /** @var Column|null $sageColumn */
        $sageColumn = $table->columns->where('type', 'sage')->first();
        if (!$sageColumn instanceof Column) {
            $sageColumn = $this->createSageColumnForTable($table);
        }

        $sageColumnCell = $sageColumn->cells()->where('sub_position_row_id', $subPositionRow->id)->first();
        if (!$sageColumnCell) {
            $this->createSageCellsForSageColumn($table, $sageColumn, $subPositionRow);
            $sageColumnCell = $sageColumn->cells()->where('sub_position_row_id', $subPositionRow->id)->first();
        }

        return $sageColumnCell->id;
    }

    public function createSageColumnForTable(Table $table): Column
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

        $sageColumn->budgetSumDetails()->create(['type' => 'COST']);
        $sageColumn->budgetSumDetails()->create(['type' => 'EARNING']);

        $table->unsetRelation('columns');

        return $sageColumn;
    }

    /**
     * Legt die Sage-Zellen einer neuen Sage-Spalte an. Mit $onlyRow nur die fehlende Zelle dieser Zeile
     * (Zeile kam nach der Spalte dazu), ohne Summen-Datensätze doppelt anzulegen.
     */
    public function createSageCellsForSageColumn(
        Table $table,
        Column $sageColumn,
        ?SubPositionRow $onlyRow = null
    ): void {
        if ($onlyRow instanceof SubPositionRow) {
            $onlyRow->cells()->create([
                'column_id' => $sageColumn->id,
                'value' => '0,00',
                'verified_value' => null,
                'linked_money_source_id' => null,
                'commented' => $onlyRow->commented,
            ]);

            return;
        }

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

    private function isEarningsPosition(MainPosition $mainPosition): bool
    {
        $type = $mainPosition->getAttribute('type');

        return ($type instanceof BudgetTypeEnum ? $type->value : (string) $type)
            === BudgetTypeEnum::BUDGET_TYPE_EARNING->value;
    }
}
