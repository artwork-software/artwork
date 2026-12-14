<?php

namespace Artwork\Modules\EventType\Models;

use Artwork\Core\Database\QueryBuilders\PositionOrderedBuilder;
use Artwork\Modules\BusinessIntelligence\Models\BiEventTypeTag;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Services\IncomingRequestService;
use Artwork\Modules\ShiftPreset\Models\ShiftPreset;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Artwork\Core\Database\Models\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property bool $project_mandatory
 * @property bool $individual_name
 * @property bool $fallback_type
 * @property string $abbreviation
 * @property bool $relevant_for_shift
 * @property bool $relevant_for_inventory
 * @property bool $relevant_for_project_period
 * @property string $hex_code
 * @property bool $highlight_color
 * @property bool $use_as_budget_deadline
 * @property int $specific_verifier_id
 * @property string $verification_mode
 * @property int $position
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 *
 * @property \Artwork\Modules\Event\Models\Event $events
 * @property \Artwork\Modules\User\Models\User $specificVerifier
 * @property \Artwork\Modules\User\Models\User $verifiers
 */
class EventType extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'hex_code',
        'project_mandatory',
        'individual_name',
        'abbreviation',
        'relevant_for_shift',
        'relevant_for_inventory',
        'relevant_for_project_period',
        'relevant_for_ticketing',
        'highlight_color',
        'use_as_budget_deadline',
        'specific_verifier_id',
        'verification_mode',
    ];

    protected $casts = [
        'project_mandatory' => 'boolean',
        'individual_name' => 'boolean',
        'relevant_for_shift' => 'boolean',
        'fallback_type' => 'boolean',
        'relevant_for_inventory' => 'boolean',
        'relevant_for_project_period' => 'boolean',
        'relevant_for_ticketing' => 'boolean',
        'highlight_color' => 'boolean',
        'use_as_budget_deadline' => 'boolean',
        'position' => 'integer',
    ];

    /**
     * Neue Termintypen landen am Ende der Liste, egal über welchen Weg sie entstehen.
     */
    protected static function booted(): void
    {
        static::creating(static function (EventType $eventType): void {
            if ($eventType->getAttribute('position') === null) {
                $eventType->setAttribute('position', ((int) static::query()->max('position')) + 1);
            }
        });
        // Der Überprüfungsmodus entscheidet, ob das Haus Terminprüfungen nutzt
        static::saved(static fn () => IncomingRequestService::forgetSourcesInUse());
        static::deleted(static fn () => IncomingRequestService::forgetSourcesInUse());
    }

    /**
     * Termintypen mit „Farbig hervorheben“. Leer bedeutet: keine Einschränkung, alle Termine farbig.
     *
     * @return array<int, int>
     */
    public static function highlightedIds(): array
    {
        return static::query()
            ->where('highlight_color', true)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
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
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'event_type_id', 'id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function verifiers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_type_user');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function specificVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'specific_verifier_id', 'id', 'users');
    }
    /**
     * @return HasMany<Event, $this>
     */
    public function subEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'event_type_id', 'id');
    }

    /**
     * @return BelongsToMany<BiEventTypeTag, $this>
     */
    public function biTags(): BelongsToMany
    {
        return $this->belongsToMany(
            BiEventTypeTag::class,
            'bi_event_type_tag_event_type',
            'event_type_id',
            'bi_event_type_tag_id'
        );
    }
}
