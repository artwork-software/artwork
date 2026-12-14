<?php

namespace Artwork\Modules\Calendar\Services;

use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\User\Models\UserCalendarSettings;
use Illuminate\Support\Str;

/**
 * Anzeigeeinstellungen eines Kalender-Exports: die Kalender-Anzeigeeinstellungen des Users
 * dienen als Default, das Export-Modal kann einzelne Flags pro Export übersteuern (ohne die
 * gespeicherten User-Settings anzufassen). Bündelt zugleich die Farb-/Titel-Logik der
 * Kalender-Kacheln (FullEventInCalendar/CompactEventInCalendar) für alle Export-Renderer.
 */
class EventExportDisplaySettings
{
    /** Flags, die das Export-Modal übersteuern darf (Spalten von user_calendar_settings). */
    public const OVERRIDABLE_KEYS = [
        'use_event_status_color',
        'use_main_category_color',
        'show_artist_names_as_title',
        'event_name',
        'description',
        'project_artists',
        'project_status',
        'project_management',
        'show_event_creator',
        'show_event_admission',
        'show_event_status',
        'show_day_remarks',
        'show_event_time',
        'hide_unoccupied_rooms',
        'show_planned_events',
    ];

    /** Spalten-Defaults für User ohne user_calendar_settings-Zeile (alle übrigen Flags: false). */
    private const DEFAULTS = [
        'event_name' => true,
        'show_event_admission' => true,
        'show_day_remarks' => true,
        'show_event_time' => true,
    ];

    /** Farbe für Termine, deren Typ nicht hervorgehoben wird (wie Termine ohne Projekt). */
    public const NEUTRAL_COLOR = '#9E9E9E';

    /** @var array<int, int>|null */
    private ?array $highlightedEventTypeIds = null;

    private function __construct(private readonly UserCalendarSettings $settings)
    {
    }

    /**
     * @param mixed $overrides `displaySettings` aus dem Request (oder null)
     */
    public static function fromRequest(mixed $overrides, ?UserCalendarSettings $userCalendarSettings): self
    {
        $attributes = self::DEFAULTS;

        if ($userCalendarSettings !== null) {
            $attributes = array_replace($attributes, $userCalendarSettings->attributesToArray());
            unset($attributes['id'], $attributes['user_id'], $attributes['created_at'], $attributes['updated_at']);
        }

        if (is_array($overrides)) {
            foreach (self::OVERRIDABLE_KEYS as $key) {
                if (array_key_exists($key, $overrides)) {
                    $attributes[$key] = filter_var($overrides[$key], FILTER_VALIDATE_BOOLEAN);
                }
            }
        }

        $settings = new UserCalendarSettings();
        $settings->setRawAttributes($attributes);
        $settings->exists = false;

        return new self($settings);
    }

    /**
     * In-Memory-Settings für Raum-/Terminselektion (hide_unoccupied_rooms, show_planned_events).
     * Nie persistieren — exists ist bewusst false.
     */
    public function settings(): UserCalendarSettings
    {
        return $this->settings;
    }

    public function shows(string $key): bool
    {
        return (bool) $this->settings->getAttribute($key);
    }

    /**
     * Kachelfarbe wie im Kalender: Hauptkategorie > Terminstatus > Terminart.
     * Grau (#9E9E9E) für Termine ohne Projekt, Anthrazit (#3A3A3A) für Projekte ohne Hauptkategorie.
     */
    public function resolveColor(
        ?object $eventType,
        ?object $eventStatus,
        bool $hasProject,
        ?string $mainCategoryColor,
        string $fallback = '#9E9E9E'
    ): string {
        if (!$this->isHighlighted($eventType)) {
            return self::NEUTRAL_COLOR;
        }

        if ($this->shows('use_main_category_color')) {
            if (!$hasProject) {
                return '#9E9E9E';
            }

            return $mainCategoryColor ?: '#3A3A3A';
        }

        if ($this->shows('use_event_status_color') && ($eventStatus->color ?? null)) {
            return $eventStatus->color;
        }

        return $eventType->hex_code ?? $fallback;
    }

    /**
     * Termintypen mit „Farbig hervorheben“ festlegen (sonst werden sie beim ersten Zugriff geladen).
     *
     * @param array<int, int> $eventTypeIds
     */
    public function highlightOnlyEventTypes(array $eventTypeIds): self
    {
        $this->highlightedEventTypeIds = array_map('intval', $eventTypeIds);

        return $this;
    }

    /**
     * Ohne markierte Termintypen sind alle Termine farbig; sonst nur die der markierten Typen.
     */
    public function isHighlighted(?object $eventType): bool
    {
        if ($this->highlightedEventTypeIds === null) {
            $this->highlightedEventTypeIds = app()->bound('db') ? EventType::highlightedIds() : [];
        }

        return $this->highlightedEventTypeIds === []
            || in_array((int) ($eventType->id ?? 0), $this->highlightedEventTypeIds, true);
    }

    /**
     * Primärer Kachelname: Künstler:innen statt Termintitel, wenn eingestellt;
     * ohne aktives event_name-Flag entfällt der Terminname.
     */
    public function resolveEventName(?string $eventName, ?string $artistNames): ?string
    {
        if ($this->shows('show_artist_names_as_title') && $artistNames) {
            return $artistNames;
        }

        return $this->shows('event_name') ? $eventName : null;
    }

    /**
     * Titelzeile der Monatsübersicht: zuerst die Künstler:innen, dann der Projektname (beide
     * hervorgehoben), danach der Terminname in normaler Schrift. Künstler:innen erscheinen, wenn sie
     * als Titel oder als Zusatzinhalt eingeschaltet sind.
     *
     * @return array{strong: string, rest: string}
     */
    public function monthlyTitleParts(object $event): array
    {
        $artistNames = $event->artistNames ?? null;
        $showsArtists = $artistNames
            && ($this->shows('show_artist_names_as_title') || $this->shows('project_artists'));

        $strong = $this->distinctParts([$showsArtists ? $artistNames : null, $event->project->name ?? null]);
        $eventName = $this->shows('event_name') ? ($event->eventName ?? null) : null;
        $rest = array_values(array_udiff(
            $this->distinctParts([$eventName]),
            $strong,
            static fn (string $a, string $b): int => mb_strtolower($a) <=> mb_strtolower($b)
        ));

        return [
            'strong' => Str::limit(implode(', ', $strong), 60, '…'),
            'rest' => Str::limit(implode(', ', $rest), 60, '…'),
        ];
    }

    /**
     * Leere und doppelte Textteile einer Kachelzeile entfernen (Vergleich ohne Groß-/Kleinschreibung),
     * z. B. Terminart-Kürzel = Terminart-Name oder Terminname = Projektname.
     *
     * @param array<int, string|null> $parts
     * @return array<int, string>
     */
    public function distinctParts(array $parts): array
    {
        $distinct = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            $key = mb_strtolower($part);
            if (!array_key_exists($key, $distinct)) {
                $distinct[$key] = $part;
            }
        }

        return array_values($distinct);
    }

    /**
     * Zusätzliche Inhaltszeilen einer Termin-Kachel gemäß aktivierter Flags.
     * Erwartet ein PdfEventDTO-förmiges Objekt (artistNames, projectStatus, eventStatus,
     * description, projectLeaders, createdBy — fehlende Felder werden übersprungen).
     *
     * @return array<int, string>
     */
    public function extraContentLines(object $event): array
    {
        $primaryName = $this->resolveEventName($event->eventName ?? null, $event->artistNames ?? null);

        $lines = [];
        if (
            $this->shows('project_artists')
            && ($event->artistNames ?? null)
            && $event->artistNames !== $primaryName
        ) {
            $lines[] = $event->artistNames;
        }
        if ($this->shows('project_status') && ($event->projectStatus ?? null)) {
            $lines[] = $event->projectStatus;
        }
        if ($this->shows('show_event_status') && ($event->eventStatus->name ?? null)) {
            $lines[] = $event->eventStatus->name;
        }
        if ($this->shows('description') && ($event->description ?? null)) {
            $lines[] = $event->description;
        }
        if ($this->shows('project_management') && !empty($event->projectLeaders)) {
            $lines[] = implode(', ', $event->projectLeaders);
        }
        if ($this->shows('show_event_creator') && ($event->createdBy ?? null)) {
            $lines[] = $event->createdBy;
        }

        return $lines;
    }
}
