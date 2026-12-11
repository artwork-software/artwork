<?php

namespace Artwork\Core\Database\QueryBuilders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Liefert Listen in der Reihenfolge der Spalte `position`, solange die Abfrage keine eigene Sortierung hat.
 *
 * Bewusst kein Global Scope: der hinge sein ORDER BY auch an count(), max() und exists(), was MariaDB
 * bei Aggregaten ohne GROUP BY ablehnt (Fehler 1140). Hier greift die Reihenfolge nur beim Laden von
 * Modellen (get, all, first, find, Eager Loading über BelongsTo/HasMany). pluck(), Aggregate und
 * BelongsToMany-Relationen bleiben unsortiert.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 * @extends Builder<TModel>
 */
class PositionOrderedBuilder extends Builder
{
    public const POSITION_COLUMN = 'position';

    /**
     * @return Collection<int, TModel>
     */
    public function get($columns = ['*']): Collection
    {
        if (!$this->needsDefaultOrder()) {
            return parent::get($columns);
        }

        // Auf einer Kopie sortieren: wer den Builder danach für count() weiterverwendet, bekommt kein ORDER BY.
        return (clone $this)
            ->orderBy($this->qualifyColumn(self::POSITION_COLUMN))
            ->orderBy($this->qualifyColumn($this->getModel()->getKeyName()))
            ->get($columns);
    }

    private function needsDefaultOrder(): bool
    {
        $query = $this->getQuery();

        return empty($query->orders)
            && empty($query->unions)
            && empty($query->groups)
            && empty($query->havings)
            && $query->aggregate === null
            && $query->distinct === false;
    }
}
