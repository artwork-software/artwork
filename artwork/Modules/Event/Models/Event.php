<?php

namespace Artwork\Modules\Event\Models;

use Artwork\Modules\AiAssistant\Support\WebGuardScope;
use Artwork\Core\Database\Models\Model;
use Artwork\Modules\Event\Services\EventChangeApprovalService;
use Artwork\Modules\Event\Services\EventService;
use Artwork\Modules\Event\Models\EventComment;
use Artwork\Modules\Event\Models\EventProperty;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Event\Models\SeriesEvents;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Event\Models\SubEvent;
use Artwork\Modules\Timeline\Models\Timeline;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Ticketing\Models\TicketingEventRelease;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $name
 * @property string $eventName
 * @property string $description
 * @property Carbon $start_time
 * @property Carbon $end_time
 * @property string|null $admission_time
 * @property bool $occupancy_option
 * @property bool $audience
 * @property bool $is_loud
 * @property bool $allDay
 * @property int $event_type_id
 * @property int $room_id
 * @property int $declined_room_id
 * @property int $user_id
 * @property int $project_id
 * @property bool $is_series
 * @property bool $is_series_exception
 * @property int $series_id
 * @property Carbon $earliest_start_datetime
 * @property Carbon $latest_end_datetime
 * @property Carbon $created_at
 * @property string $updated_at
 * @property string $deleted_at
 * @property bool $accepted
 * @property bool $is_planning
 * @property string $option_string
 * @property int|null $approved_room_id Bestätigter Raum, solange er vom aktuellen Stand abweicht
 * @property Carbon|null $approved_start_time Bestätigter Beginn, solange er vom aktuellen Stand abweicht
 * @property Carbon|null $approved_end_time Bestätigtes Ende, solange es vom aktuellen Stand abweicht
 * @property int|null $requested_by_id Person, die die laufende Raumanfrage gestellt hat (leer = Ersteller*in)
 * @property User|null $requester
 * @property Project|null $project
 * @property Room|null $room
 * @property EventStatus $eventStatus
 * @property \Illuminate\Database\Eloquent\Collection<int, EventProperty> $eventProperties
 * @property User $user
 * @property EventType $event_type
 * @property User $creator
 * @property \Illuminate\Database\Eloquent\Collection<SubEvent> $subEvents
 * @property \Illuminate\Database\Eloquent\Collection<Shift> $shifts
 * @property \Illuminate\Database\Eloquent\Collection<Timeline> $timelines
 * @property \Illuminate\Database\Eloquent\Collection<EventComment> $comments
 * @property EventVerification $verifications
 * @property SeriesEvents|null $series
 * @property-read array<string> $days_of_event
 * @property-read array<string> $days_of_shifts
 */
class Event extends Model
{
    use LogsActivity;
    use HasFactory;
    use SoftDeletes;
    use Prunable;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('event')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected $with = [
        //'series',
        //'event_type',
        //'subEvents'
    ];

    protected $fillable = [
        'name',
        'eventName',
        'description',
        'start_time',
        'end_time',
        'admission_time',
        'occupancy_option',
        'audience',
        'is_loud',
        'event_type_id',
        'room_id',
        'user_id',
        'project_id',
        'series_id',
        'is_series',
        'is_series_exception',
        'accepted',
        'option_string',
        'declined_room_id',
        'allDay',
        'latest_end_datetime',
        'earliest_start_datetime',
        'event_status_id',
        'is_planning'
    ];

    protected $guarded = [
        'id',
    ];

    protected $casts = [
        'is_loud' => 'boolean',
        'audience' => 'boolean',
        'occupancy_option' => 'boolean',
        'start_time' => 'datetime:d. M Y H:i',
        'end_time' => 'datetime:d. M Y H:i',
        'is_series' => 'boolean',
        'is_series_exception' => 'boolean',
        'accepted' => 'boolean',
        'allDay' => 'boolean',
        'earliest_start_datetime' => 'datetime',
        'latest_end_datetime' => 'datetime',
        'is_planning' => 'boolean',
        'approved_start_time' => 'datetime',
        'approved_end_time' => 'datetime',
    ];

    protected $appends = [
        'days_of_event',
        'start_time_without_day',
        'end_time_without_day',
        'event_date_without_time',
        'formatted_dates',
        'dates_for_series_event',
        'times_without_dates',
        'start_hour',
        'event_length_in_hours',
        'hours_to_next_day',
        'minutes_form_start_hour_to_start',
    ];

    public static function boot(): void
    {
        parent::boot();

        static::saving(function (Event $event): void {
            /** @var EventService $eventService */
            $eventService = app()->get(EventService::class);
            $event->earliest_start_datetime = $eventService->getEarliestStartTime($event);
            $event->latest_end_datetime = $eventService->getLatestEndTime($event);

            // Geplante Termine und Termine ohne Raum haben keine bestätigte Belegung (sonst buchte das spätere
            // Wiedereinsetzen des Raums ohne Anfrage fest). Nur mit geladenen Spalten: ein teilweise geladenes
            // Modell darf dabei nichts leeren
            $attributes = $event->getAttributes();
            if (
                (array_key_exists('is_planning', $attributes) && $event->is_planning)
                || (array_key_exists('room_id', $attributes) && $event->room_id === null)
            ) {
                $event->forceFill(EventChangeApprovalService::CLEARED_APPROVAL);
            }
        });

        // Kopien (Duplizieren, Serien) sind neue Termine: weder eine bestätigte Belegung noch eine laufende
        // Anfrage des Originals gehen auf sie über
        static::replicating(function (Event $copy): void {
            $copy->forceFill([
                'approved_room_id' => null,
                'approved_start_time' => null,
                'approved_end_time' => null,
                'requested_by_id' => null,
            ]);
        });
    }

    /**
     * @return HasMany<EventComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(EventComment::class)->orderBy('id', 'DESC');
    }

    /**
     * @return HasMany<Timeline, $this>
     */
    public function timelines(): HasMany
    {
        return $this->hasMany(Timeline::class);
    }

    /**
     * @return BelongsTo<EventStatus, $this>
     */
    public function eventStatus(): BelongsTo
    {
        return $this->belongsTo(
            EventStatus::class,
            'event_status_id',
            'id',
            'event_statuses'
        );
    }

    /**
     * @return HasMany<Shift, $this>
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'event_id', 'id');
    }

    /**
     * @return BelongsTo<EventType, $this>
     */
    //@todo: fix phpcs error - refactor function name to eventType
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function event_type(): BelongsTo
    {
        return $this->belongsTo(
            EventType::class,
            'event_type_id',
            'id',
            'event_types'
        );
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(
            Room::class,
            'room_id',
            'id',
            'rooms'
        );
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(
            Project::class,
            'project_id',
            'id',
            'projects'
        );
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'user_id',
            'id',
            'users'
        );
    }

    /**
     * Person, die die laufende Raumanfrage gestellt hat, z. B. bei einem Raumwechsel durch jemand anderen.
     * Leer: die Anfrage stammt von der Person, die den Termin angelegt hat (requestingUser()).
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id', 'id', 'users');
    }

    /**
     * Wer die laufende Raumanfrage gestellt hat: requester, sonst Ersteller*in.
     */
    public function requestingUser(): ?User
    {
        return $this->requester ?? $this->creator;
    }

    /**
     * Ob der Termin eine bestätigte Belegung hat, die vom aktuellen Stand abweicht (Änderungsanfrage oder
     * innerhalb der Bestätigung verkürzt).
     */
    public function hasDeviatingApproval(): bool
    {
        return $this->approved_room_id !== null
            && $this->approved_start_time !== null
            && $this->approved_end_time !== null;
    }

    /**
     * @return HasOne<TicketingEventRelease, $this>
     */
    public function ticketingRelease(): HasOne
    {
        return $this->hasOne(TicketingEventRelease::class, 'event_id');
    }

    /**
     * @return HasOne<SeriesEvents, $this>
     */
    public function series(): HasOne
    {
        return $this->hasOne(SeriesEvents::class, 'id', 'series_id');
    }

    /**
     * @return HasMany<SubEvent, $this>
     */
    public function subEvents(): HasMany
    {
        return $this->hasMany(SubEvent::class)->orderBy('start_time', 'ASC');
    }

    /**
     * @return BelongsToMany<EventProperty, $this>
     */
    public function eventProperties(): BelongsToMany
    {
        return $this->belongsToMany(EventProperty::class);
    }

    /**
     * Die Spalte ist TIME und liest sich als "19:00:00"; Formulare schicken "19:00". Ohne Angleichen
     * gälte der Termin als geändert (isDirty), und ein Termin im Verkauf ließe sich nicht mehr speichern.
     */
    public function setAdmissionTimeAttribute(?string $value): void
    {
        $this->attributes['admission_time'] = $value ? Carbon::parse($value)->format('H:i:s') : null;
    }

    public function getStartTimeWithoutDayAttribute(): string
    {
        return Carbon::parse($this->start_time)->format('H:i');
    }

    public function getEndTimeWithoutDayAttribute(): string
    {
        return Carbon::parse($this->end_time)->format('H:i');
    }


    /**
     * @return array<string, string>
     */
    public function getFormattedDatesAttribute(): array
    {
        return [
            'start' => Carbon::parse($this->start_time)->translatedFormat('d.m.Y'),
            'end' => Carbon::parse($this->end_time)->translatedFormat('d.m.Y'),
            'start_without_time' => Carbon::parse($this->start_time)->translatedFormat('Y-m-d'),
            'start_with_time' => Carbon::parse($this->start_time)->translatedFormat('Y-m-d H:i'),
            'end_without_time' => Carbon::parse($this->end_time)->translatedFormat('Y-m-d'),
            'end_with_time' => Carbon::parse($this->end_time)->translatedFormat('Y-m-d H:i'),
            'startTime' => Carbon::parse($this->start_time)->translatedFormat('H:i'),
            'endTime' => Carbon::parse($this->end_time)->translatedFormat('H:i'),
            'start_without_year' => Carbon::parse($this->start_time)->translatedFormat('d.m'),
            'end_without_year' => Carbon::parse($this->end_time)->translatedFormat('d.m'),
            'startDateTime_without_year' => Carbon::parse($this->start_time)->translatedFormat('d.m H:i'),
            'endDateTime_without_year' => Carbon::parse($this->end_time)->translatedFormat('d.m H:i'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getEventDateWithoutTimeAttribute(): array
    {
        return [
            'start' => Carbon::parse($this->start_time)->format('d.m.Y'),
            'end' => Carbon::parse($this->end_time)->format('d.m.Y'),
            'start_clear' => Carbon::parse($this->start_time)->format('Y-m-d'),
            'end_clear' => Carbon::parse($this->end_time)->format('Y-m-d'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getTimesWithoutDatesAttribute(): array
    {
        return [
            'start' => Carbon::parse($this->start_time)->format('H:i'),
            'end' => Carbon::parse($this->end_time)->format('H:i')
        ];
    }

    public function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    /**
     * @return array<string, string>
     */
    public function getDaysOfEventAttribute(): array
    {
        $days_period = CarbonPeriod::create(
            $this->start_time->copy()->startOfDay(),
            $this->end_time->copy()->startOfDay()
        );
        $days = [];

        foreach ($days_period as $day) {
            $days[] = $day->format('d.m.Y');
        }

        return $days;
    }

    /**
     * @param Collection|Shift|null $shifts
     * @return array<string>
     */
    public function getDaysOfShifts(Shift|Collection|null $shifts = null): array
    {
        if ($shifts instanceof Shift) {
            $shifts = collect([$shifts]);
        }
        $days = [];

        if (!$shifts) {
            $shifts = $this->shifts;
        }

        foreach ($shifts as $shift) {
            if ($shift->start_date === null || $shift->end_date === null) {
                continue;
            }
            $days_period = CarbonPeriod::create($shift->start_date, $shift->end_date);
            foreach ($days_period as $day) {
                $days[] = $day->format('d.m.Y');
            }
        }

        return $days;
    }

    public function getMinutesFromDayStart(Carbon $date): int
    {
        $startOfDay = $date->startOfDay()->subHours(2);

        if (Carbon::parse($this->start_time)->isBefore($startOfDay)) {
            return 1;
        }

        if ($startOfDay->diffInMinutes(Carbon::parse($this->start_time)) < 1440) {
            return $startOfDay->diffInMinutes(Carbon::parse($this->start_time));
        }

        return 1;
    }

    public function occursAtTime(Carbon $dateTime, bool $precisionDateTime = true): bool
    {
        // occurs on same day
        if (! $precisionDateTime) {
            return collect(CarbonPeriod::create($this->start_time, $this->end_time))
                ->contains(fn (Carbon $day) => $day->isSameDay($dateTime));
        }

        // occurs at same second
        return $this->start_time->lessThanOrEqualTo($dateTime) && $this->end_time->greaterThanOrEqualTo($dateTime);
    }

    public function conflictsWithAny(Collection $events): bool
    {
        return $events->unique()
            ->contains(fn (Event $event) => $this->conflictsWith($event));
    }

    public function conflictsWith(Event $event): bool
    {
        if ($event->id === $this->id) {
            return false;
        }

        return $this->start_time->isBetween($event->start_time, $event->end_time) ||
            $this->end_time->isBetween($event->start_time, $event->end_time);
    }

    public function prunable(): Builder
    {
        return static::where('deleted_at', '<=', now()->subMonth())->withTrashed();
    }

    public function scopeHasNoRoom(Builder $builder): Builder
    {
        return $builder->whereNull('room_id');
    }

    public function scopeByProjectId(Builder $builder, int $projectId): Builder
    {
        return $builder->where('project_id', $projectId);
    }

    /**
     * Projektstatus-Filter: nur Termine, deren (nicht gelöschtes) Projekt einen der
     * Status hat — Termine ohne Projekt fallen bewusst heraus. Zentrale Definition
     * für alle Kalender-/Filter-Query-Sites; nicht-korrelierte Subquery statt
     * whereHas-EXISTS, weil sie auf den heißesten Kalenderpfaden läuft.
     *
     * @param array<int> $projectStateIds
     */
    public function scopeByProjectStateIds(Builder $builder, array $projectStateIds): Builder
    {
        return $builder->whereIn(
            $this->qualifyColumn('project_id'),
            Project::query()->whereIn('state', $projectStateIds)->select('id')
        );
    }

    public function scopeByEventTypeId(Builder $builder, int $eventTypeId): Builder
    {
        return $builder->where('event_type_id', $eventTypeId);
    }

    public function scopeStartAndEndTimeOverlap(Builder $builder, Carbon $start, Carbon $end): Builder
    {
        return $builder->where(
            function (Builder $query) use ($start, $end): void {
                // Events, die innerhalb des gegebenen Zeitraums starten und enden
                $query->where('start_time', '>=', $start)
                    ->where('start_time', '<', $end)
                    ->where('end_time', '>', $start)
                    ->where('end_time', '<=', $end);
            }
        )->orWhere(
            function (Builder $query) use ($start, $end): void {
                // Events, die vor dem gegebenen Startdatum beginnen und nach dem gegebenen Enddatum enden
                $query->where('start_time', '<', $start)
                    ->where('end_time', '>', $end);
            }
        )->orWhere(
            function (Builder $query) use ($start, $end): void {
                // Events, die vor dem gegebenen Startdatum beginnen und innerhalb des gegebenen Zeitraums enden
                // (überlappend)
                $query->where('start_time', '<', $start)
                    ->where('end_time', '>', $start)
                    ->where('end_time', '<=', $end);
            }
        )->orWhere(
            function (Builder $query) use ($start, $end): void {
                // Events, die innerhalb des gegebenen Zeitraums starten und nach dem gegebenen Enddatum enden
                // (überlappend)
                $query->where('start_time', '>=', $start)
                    ->where('start_time', '<', $end)
                    ->where('end_time', '>', $end);
            }
        );
    }

    public function scopeIsNotId(Builder $builder, int $eventId): Builder
    {
        return $builder->where('id', '!=', $eventId);
    }

    public function scopeOccursAt(Builder $builder, Carbon $carbon): Builder
    {
        return $builder
            ->whereDate('start_time', '<=', $carbon)
            ->whereDate('end_time', '>=', $carbon);
    }

    public function scopeOrderByStartTime(Builder $builder, string $direction = 'ASC'): Builder
    {
        return $builder->orderBy('start_time', $direction);
    }

    /**
     * @return array<string, string>
     */
    public function getDatesForSeriesEventAttribute(): array
    {
        if (!$this->is_series || !$this->series) {
            return [];
        }

        // end_date kann null sein („endet nach N Terminen"); dann gibt es kein festes Serienende
        $seriesEnd = $this->series->end_date;

        return [
            'start' => Carbon::parse($this->start_time)->format('Y-m-d'),
            'end' => $seriesEnd?->format('Y-m-d'),
            'formatted_start' => Carbon::parse($this->start_time)->translatedFormat('d. M Y'),
            'formatted_end' => $seriesEnd?->translatedFormat('d. M Y'),
        ];
    }

    public function scopeGetOrderBySubQueryBuilder(
        Builder $builder,
        string $columnToOrderBy,
        string $direction
    ): Builder {
        return $builder
            ->select($columnToOrderBy)
            ->whereRaw('`projects`.`id` = `events`.`project_id`')
            // The repository builds this subquery via newModelQuery(), which bypasses the
            // SoftDeletes global scope. Without this guard, soft-deleted events would count
            // towards a project's earliest/latest event and skew the chronological sort
            // (e.g. a trashed 2025 event pulling a 2027 project ahead of a real 2026 one).
            ->whereNull('events.deleted_at')
            ->orderBy($columnToOrderBy, $direction)
            ->take(1);
    }

    public function getStartHourAttribute(): string
    {
        return Carbon::parse($this->start_time)->format('H');
    }

    public function getEventLengthInHoursAttribute(): float
    {
        $start = Carbon::parse($this->start_time);
        $end = Carbon::parse($this->end_time);

        if ($start->isSameDay($end)) {
            $diffInMinutes = abs($end->diffInMinutes($start));
            return round($diffInMinutes / 60, 2);
        } else {
            $diffInMinutes = abs($start->copy()->endOfDay()->diffInMinutes($start));
            return round($diffInMinutes / 60, 2);
        }
    }


    public function getHoursToNextDayAttribute(): int
    {
        return abs(Carbon::parse($this->end_time)->diffInHours(Carbon::parse($this->start_time)->copy()->endOfDay()));
    }

    public function getMinutesFormStartHourToStartAttribute(): int
    {
        $start = Carbon::parse($this->start_time);

        return abs($start->diffInMinutes($start->copy()->startOfHour()));
    }

    public function scopeIsPlanning(Builder $builder): Builder
    {
        return $builder->where('is_planning', true);
    }

    public function scopeIsNotPlanning(Builder $builder): Builder
    {
        return $builder->where('is_planning', false);
    }

    /**
     * Planungstermine nur für Personen mit Planungskalender-Recht (EventPolicy::viewPlanning).
     * Ohne Person (Jobs, Konsole) bleibt die Abfrage ungefiltert.
     */
    public function scopeVisiblePlanningFor(Builder $builder, ?User $user): Builder
    {
        if ($user === null || $user->can('viewPlanning', self::class)) {
            return $builder;
        }

        return $builder->where('is_planning', false);
    }

    /**
     * @return HasMany<EventVerification, $this>
     */
    public function verifications(): HasMany
    {
        return $this->hasMany(EventVerification::class);
    }

    public function getHasVerificationAttribute(): bool
    {
        return $this->verifications()->where('status', 'pending')->exists();
    }

    public function hasTimelines(): bool
    {
        return $this->timelines()->exists();
    }

    /**
     * Termine, die diese Person sehen darf (core-visibility-scopes, Konzept B1 §2).
     *
     * Aus der Oberflaeche extrahiert, nicht erfunden: Der Kalender (`routes/web.php:975`,
     * `/calendar/view`) haengt an keinem Recht, und
     * `CalendarService::filterEvents():252` filtert ausschliesslich nach den Kalendereinstellungen
     * der Person (Raeume, Bereiche, Termintypen, Publikum, laut/leise) — nie nach Rechten.
     * Deshalb liefert der Scope fuer jede angemeldete Person alle festen Termine und ohne Benutzer nichts.
     * Planungstermine nur mit Planungskalender-Recht (EventPolicy::viewPlanning, wie der Planungskalender
     * und die Raumkanaele); Admins ueber Gate::before. Die Pruefung laeuft im web-Guard, weil Spatie-Rechte
     * unter dem api-Guard (KI-Token) sonst immer false liefern.
     */
    public function scopeVisibleFor(Builder $builder, ?User $user): Builder
    {
        if (!$user instanceof User) {
            return $builder->whereRaw('1 = 0');
        }

        $mayViewPlanning = WebGuardScope::run(static fn (): bool => $user->can('viewPlanning', self::class));

        return $mayViewPlanning ? $builder : $builder->where($builder->qualifyColumn('is_planning'), false);
    }
}
