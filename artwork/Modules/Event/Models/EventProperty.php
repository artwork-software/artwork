<?php

namespace Artwork\Modules\Event\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Core\Database\QueryBuilders\PositionOrderedBuilder;
use Artwork\Modules\Event\Models\Event;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $icon
 * @property int $position
 */
class EventProperty extends Model
{
    use HasFactory;

    protected $fillable = [
        'icon',
        'name'
    ];

    protected $casts = [
        'position' => 'integer',
    ];

    /**
     * Neue Eigenschaften landen am Ende der Liste.
     */
    protected static function booted(): void
    {
        static::creating(static function (EventProperty $eventProperty): void {
            if ($eventProperty->getAttribute('position') === null) {
                $eventProperty->setAttribute('position', ((int) static::query()->max('position')) + 1);
            }
        });
    }

    /**
     * Listen folgen der in den Einstellungen festgelegten Reihenfolge.
     *
     * @return PositionOrderedBuilder<static>
     */
    public function newEloquentBuilder($query): PositionOrderedBuilder
    {
        return new PositionOrderedBuilder($query);
    }

    /**
     * @return BelongsToMany<Event, $this>
     */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class);
    }
}
