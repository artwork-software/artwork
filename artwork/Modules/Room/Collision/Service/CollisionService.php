<?php

namespace Artwork\Modules\Room\Collision\Service;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;

class CollisionService
{
    /**
     * Überschneidende Termine je Raum mit einer gruppierten Abfrage. Der Termin-Dialog fragt das bei jeder
     * Datums-/Zeitänderung ab; vorher lief je Raum eine eigene COUNT-Abfrage.
     *
     * @param array<int, int> $roomIds
     * @return array<int, int> Raum-ID => Anzahl, Räume ohne Überschneidung mit 0
     */
    public function findCollisionCountsForRooms(
        array $roomIds,
        Carbon $startDate,
        Carbon $endDate,
        int|null $currentEventId = null
    ): array {
        $query = Event::query()
            ->startAndEndTimeOverlap($startDate, $endDate)
            ->whereIn('room_id', $roomIds);

        if ($currentEventId) {
            $query->isNotId($currentEventId);
        }

        $countsByRoom = $query->toBase()
            ->selectRaw('room_id, COUNT(*) as aggregate')
            ->groupBy('room_id')
            ->pluck('aggregate', 'room_id');

        $collisions = [];
        foreach ($roomIds as $roomId) {
            $collisions[$roomId] = (int) ($countsByRoom[$roomId] ?? 0);
        }

        return $collisions;
    }

    /** Höchstzahl der Termine, die der Termin-Dialog zu einem Konflikt auflistet. */
    public const MAX_LISTED_COLLISIONS = 10;

    /**
     * Die Termine hinter dem Konfliktzähler eines Raums für den Termin-Dialog. Wird nur nachgeladen, wenn der Zähler
     * für den gewählten Raum größer null ist: höchstens {@see MAX_LISTED_COLLISIONS} Termine, nur die angezeigten
     * Spalten, Terminart und Projekt mit Name. Geplante Termine, die die Person nicht sehen darf, zählen mit, werden
     * aber nicht aufgeführt.
     *
     * @return array{
     *     events: array<int, array{
     *         id: int,
     *         name: string|null,
     *         start_date: string,
     *         end_date: string,
     *         start_time: string,
     *         end_time: string,
     *         all_day: bool,
     *         is_planning: bool,
     *         event_type: array{name: string, color: string|null}|null,
     *         project: array{name: string}|null
     *     }>,
     *     total: int,
     *     hidden: int
     * }
     */
    public function findCollidingEventsForRoom(
        int $roomId,
        Carbon $startDate,
        Carbon $endDate,
        ?int $currentEventId,
        ?User $user
    ): array {
        $baseQuery = Event::query()
            ->setEagerLoads([])
            ->startAndEndTimeOverlap($startDate, $endDate)
            ->where('room_id', $roomId)
            ->when($currentEventId, fn ($query) => $query->isNotId($currentEventId));

        $total = (clone $baseQuery)->count();
        if ($total === 0) {
            return ['events' => [], 'total' => 0, 'hidden' => 0];
        }

        $visibleQuery = (clone $baseQuery)->visiblePlanningFor($user);
        $visibleCount = (clone $visibleQuery)->count();

        $events = $visibleQuery
            ->select(['id', 'eventName', 'start_time', 'end_time', 'allDay', 'is_planning', 'event_type_id', 'project_id'])
            ->with(['event_type:id,name,hex_code', 'project:id,name'])
            ->orderBy('start_time')
            ->limit(self::MAX_LISTED_COLLISIONS)
            ->get()
            ->map(static function (Event $event): array {
                $start = Carbon::parse($event->start_time);
                $end = Carbon::parse($event->end_time);

                return [
                    'id' => (int) $event->id,
                    'name' => $event->eventName ?: null,
                    'start_date' => $start->format('Y-m-d'),
                    'end_date' => $end->format('Y-m-d'),
                    'start_time' => $start->format('H:i'),
                    'end_time' => $end->format('H:i'),
                    'all_day' => (bool) $event->allDay,
                    'is_planning' => (bool) $event->is_planning,
                    'event_type' => $event->event_type
                        ? ['name' => (string) $event->event_type->name, 'color' => $event->event_type->hex_code]
                        : null,
                    'project' => $event->project ? ['name' => (string) $event->project->name] : null,
                ];
            })
            ->values()
            ->all();

        return ['events' => $events, 'total' => $total, 'hidden' => $total - $visibleCount];
    }
}
