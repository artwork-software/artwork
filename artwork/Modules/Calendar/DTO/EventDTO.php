<?php

namespace Artwork\Modules\Calendar\DTO;

use Artwork\Modules\Calendar\Traits\SerializesEventRelations;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\User\Models\UserCalendarSettings;
use Artwork\Modules\User\Models\UserDailyViewCalendarSettings;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Artwork\Core\Dto\TransformsWithoutDataPipeline;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

class EventDTO extends Data
{
    use TransformsWithoutDataPipeline;
    use SerializesEventRelations;

    public bool $isMinimal = false; // this is used by frontend, dont remove it

    public function __construct(
        public int $id,
        public string $start,
        public string $end,
        public ?string $eventName,
        public ?string $description,
        public ?ProjectDTO $project,
        public ?array $eventType,
        public ?array $shifts,
        public bool $allDay,
        public ?int $roomId,
        public ?string $roomName,
        public ?int $startHour,
        public ?int $minutesFormStartHourToStart,
        public ?int $eventLengthInHours,
        public MinimalCreatorDTO|null|Optional $created_by,
        public ?bool $is_series,
        public ?int $series_id,
        public ?array $eventProperties,
        public ?bool $occupancy_option,
        public ?int $declinedRoomId,
        public ?array $eventStatus,
        public ?array $subEvents,
        public ?string $option_string,
        public ?bool $isPlanning = false,
        public ?bool $hasVerification = false,
        public ?bool $hasTimelines = false,
        public ?string $admission_time = null,
        // Herkunft aus einer Terminkette (Prozessbaukasten): Position 0 = Ausgangstermin
        public ?string $processRuleName = null,
        public ?string $processChainId = null,
        public ?int $processChainPosition = null,
    ) {
    }

    public static function fromModel(
        Event $event,
        UserCalendarSettings|UserDailyViewCalendarSettings $userCalendarSettings,
        Collection $projects,
        Collection $eventTypes,
        Collection $users,
        Collection $eventStatuses,
    ): EventDTO {
        $eventType = $eventTypes[$event->event_type_id] ?? null;
        $user = $event->user_id ? ($users[$event->user_id] ?? null) : null;
        $project = $event->project_id ? ($projects[$event->project_id] ?? null) : null;
        $eventStatus = $event->event_type_id !== null
            ? ($eventStatuses[$event->event_status_id] ?? null)
            : null;

        return new self(
            id: $event->id,
            start: Carbon::parse($event->start_time)->format('Y-m-d H:i'),
            end: Carbon::parse($event->end_time)->format('Y-m-d H:i'),
            eventName: $event->eventName,
            // Volltext nur, wenn die Anzeigeeinstellung ihn in der Kachel zeigt.
            // Sonst holt das Termin-Modal ihn beim Oeffnen ueber events.description nach —
            // lange Beschreibungen sonst in jedem Termin des Monatspakets.
            description: $userCalendarSettings?->description ? $event->description : null,
            // Lookup kann leer sein, wenn das Projekt bereits im Papierkorb liegt
            // (z.B. abgebrochene Lösch-Kaskade) – dann ohne Projekt-Chip rendern statt 500.
            project: $project ? ProjectDTO::fromModel($project, $userCalendarSettings) : null,
            eventType: $eventType ? [
                'id' => $eventType->id,
                'name' => $eventType->name,
                'abbreviation' => $eventType->abbreviation,
                'hex_code' => $eventType->hex_code,
            ] : null,
            // Termingebundene Schichten sind Alt-Bestand und werden nicht mehr in der
            // Termin-Kachel angezeigt; work_shifts steuert jetzt eigenständige Schicht-Karten.
            shifts: null,
            allDay: $event->allDay,
            roomId: $event->room_id,
            roomName: $event->room?->name,
            startHour: $event->getAttribute('start_hour') ?? 0,
            minutesFormStartHourToStart: $event->getAttribute('minutes_form_start_hour_to_start') ?? 0,
            eventLengthInHours: $event->getAttribute('event_length_in_hours') ?? 0,
            created_by: $user ? new MinimalCreatorDTO(
                id: $user->id,
                first_name: $user->first_name,
                last_name: $user->last_name,
                profile_photo_url: $user->profile_photo_url ?? null,
            ) : null,
            is_series: $event->is_series,
            series_id: $event->series_id,
            eventProperties: self::serializeEventProperties($event),
            occupancy_option: $event->occupancy_option,
            declinedRoomId: $event->declined_room_id,
            eventStatus: $eventStatus ? [
                'id' => $eventStatus->id,
                'name' => $eventStatus->name,
                'color' => $eventStatus->color,
            ] : null,
            subEvents: self::serializeSubEvents($event),
            option_string: $event->option_string,
            isPlanning: $event->is_planning ?? false,
            hasVerification: $event->getAttribute('has_pending_verification')
                ?? $event->getAttribute('has_verification') ?? false,
            hasTimelines: $event->timelines_exists ?? $event->hasTimelines(),
            // TIME-Spalte ("HH:mm:ss") → "HH:mm"
            admission_time: $event->admission_time ? substr($event->admission_time, 0, 5) : null,
            processRuleName: $event->getAttribute('process_rule_name'),
            processChainId: $event->getAttribute('process_chain_id'),
            processChainPosition: $event->getAttribute('process_chain_position'),
        );
    }
}
