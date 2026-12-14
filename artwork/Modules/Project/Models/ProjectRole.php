<?php

namespace Artwork\Modules\Project\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Core\Database\QueryBuilders\PositionOrderedBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property int $id
 * @property string $name
 * @property int $position
 */
class ProjectRole extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'position'];

    protected $casts = [
        'position' => 'integer',
    ];

    /**
     * Listen kommen in der Reihenfolge aus den Projekt-Einstellungen, solange die Abfrage nicht selbst sortiert.
     *
     * @param \Illuminate\Database\Query\Builder $query
     * @return PositionOrderedBuilder<static>
     */
    public function newEloquentBuilder($query): PositionOrderedBuilder
    {
        return new PositionOrderedBuilder($query);
    }
}
