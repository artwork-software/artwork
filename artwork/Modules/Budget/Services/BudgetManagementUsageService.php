<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;

/**
 * Zählt, in wie vielen Zeilen von Projektbudgets ein Konto oder eine Kostenstelle steht.
 * Konten stehen in der ersten, Kostenstellen in der zweiten Spalte einer Budgettabelle
 * (nach position, dann id); Budgetvorlagen zählen nicht mit.
 */
class BudgetManagementUsageService
{
    public const ACCOUNT_COLUMN_INDEX = 0;

    public const COST_UNIT_COLUMN_INDEX = 1;

    /**
     * @return array<string, int> Nummer => Zahl der Budgetzeilen
     */
    public function rowCountsByNumber(int $columnIndex): array
    {
        $columnIds = Column::query()
            ->whereHas('table', static fn ($query) => $query->where('is_template', false))
            ->orderBy('table_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'table_id'])
            ->groupBy('table_id')
            ->map(static fn ($columns) => $columns->values()->get($columnIndex)?->id)
            ->filter()
            ->values();

        $counts = [];
        foreach ($columnIds->chunk(1000) as $chunk) {
            $rows = ColumnCell::query()
                ->whereIn('column_id', $chunk)
                ->whereNotNull('value')
                ->where('value', '!=', '')
                ->selectRaw('value, COUNT(*) as row_count')
                ->groupBy('value')
                ->pluck('row_count', 'value');

            foreach ($rows as $value => $count) {
                $counts[(string) $value] = ($counts[(string) $value] ?? 0) + (int) $count;
            }
        }

        return $counts;
    }
}
