<?php

namespace Artwork\Modules\Process\Support;

use Artwork\Modules\Event\Models\Event;
use Carbon\Carbon;

/**
 * Termin, auf den sich ein Folgetermin bezieht: gespeichert (Terminfenster) oder als Entwurf
 * (Massen-Termine, "Regel testen").
 */
class ReferenceEvent
{
    /**
     * @param array<int, int> $propertyIds
     */
    public function __construct(
        public readonly Carbon $start,
        public readonly Carbon $end,
        public readonly bool $allDay = false,
        public readonly ?int $eventTypeId = null,
        public readonly ?int $eventStatusId = null,
        public readonly ?int $roomId = null,
        public readonly ?int $projectId = null,
        public readonly ?string $projectName = null,
        public readonly ?string $eventName = null,
        public readonly ?string $description = null,
        public readonly array $propertyIds = [],
        public readonly bool $isPlanning = false,
        public readonly ?string $eventTypeName = null,
    ) {
    }

    public static function fromEvent(Event $event): self
    {
        $event->loadMissing(['event_type:id,name', 'project:id,name']);

        return new self(
            start: Carbon::parse($event->getAttribute('start_time')),
            end: Carbon::parse($event->getAttribute('end_time')),
            allDay: (bool) $event->getAttribute('allDay'),
            eventTypeId: $event->getAttribute('event_type_id'),
            eventStatusId: $event->getAttribute('event_status_id'),
            roomId: $event->getAttribute('room_id'),
            projectId: $event->getAttribute('project_id'),
            projectName: $event->getRelation('project')?->getAttribute('name'),
            eventName: $event->getAttribute('eventName'),
            description: $event->getAttribute('description'),
            propertyIds: $event->eventProperties()->pluck('event_properties.id')->map('intval')->all(),
            isPlanning: (bool) $event->getAttribute('is_planning'),
            eventTypeName: $event->getRelation('event_type')?->getAttribute('name'),
        );
    }

    /**
     * @param array<string, mixed> $data geprüfte Eingabe (start/end als Datum mit Uhrzeit)
     */
    public static function fromArray(array $data): self
    {
        $timezone = config('app.timezone');

        return new self(
            start: Carbon::parse($data['start'])->setTimezone($timezone),
            end: Carbon::parse($data['end'])->setTimezone($timezone),
            allDay: (bool) ($data['all_day'] ?? false),
            eventTypeId: isset($data['event_type_id']) ? (int) $data['event_type_id'] : null,
            eventStatusId: isset($data['event_status_id']) ? (int) $data['event_status_id'] : null,
            roomId: isset($data['room_id']) ? (int) $data['room_id'] : null,
            projectId: isset($data['project_id']) ? (int) $data['project_id'] : null,
            projectName: $data['project_name'] ?? null,
            eventName: $data['event_name'] ?? null,
            description: $data['description'] ?? null,
            propertyIds: array_map('intval', $data['event_property_ids'] ?? []),
            isPlanning: (bool) ($data['is_planning'] ?? false),
            eventTypeName: $data['event_type_name'] ?? null,
        );
    }

    /**
     * @return array{event_name: string|null, event_type_name: string|null, start_local: string,
     *     end_local: string, all_day: bool}
     */
    public function summary(): array
    {
        return [
            'event_name' => $this->eventName,
            'event_type_name' => $this->eventTypeName,
            'start_local' => $this->start->format('Y-m-d H:i'),
            'end_local' => $this->end->format('Y-m-d H:i'),
            'all_day' => $this->allDay,
        ];
    }
}
