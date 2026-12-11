<?php

namespace Artwork\Modules\Shift\Repositories;

use Artwork\Core\Database\Repository\BaseRepository;
use Artwork\Modules\Shift\Models\ShiftRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ShiftRuleRepository extends BaseRepository
{
    public function getNewModelInstance(): ShiftRule
    {
        return new ShiftRule();
    }

    public function getNewModelQuery(): Builder
    {
        return ShiftRule::query();
    }

    public function getAllWithRelations(array $with = ['usersToNotify', 'contracts']): Collection
    {
        return ShiftRule::with($with)->get();
    }

    /**
     * Regeln der Einstellungsliste mit Zählern für Zeile und Löschdialog:
     * open_violations_count = alle offenen Verstöße der Regel,
     * deletable_violations_count = offene automatische Verstöße (werden beim Löschen der Regel entfernt).
     */
    public function getAllForSettings(): Collection
    {
        return ShiftRule::with(['usersToNotify', 'contracts'])
            ->withCount([
                'shiftRuleViolations as open_violations_count' => static function (Builder $query): void {
                    $query->where('status', 'active');
                },
                'shiftRuleViolations as deletable_violations_count' => static function (Builder $query): void {
                    $query->where('status', 'active')->where('is_manual', false);
                },
            ])
            ->get();
    }

    public function getActive(array $columns = ['*']): Collection
    {
        return ShiftRule::where('is_active', true)->get($columns);
    }

    public function createRule(array $attributes): ShiftRule
    {
        return ShiftRule::create($attributes);
    }
}
