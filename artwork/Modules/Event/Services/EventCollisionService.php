<?php

namespace Artwork\Modules\Event\Services;

use Artwork\Modules\Event\Models\Event;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class EventCollisionService
{
    /**
     * Termine im selben Raum, die sich mit dem angefragten Zeitraum überschneiden. Wie die Konfliktmarkierung
     * im Kalender zählt nur echte Überschneidung: ein Termin, der genau am Ende des anderen beginnt, ist kein
     * Konflikt.
     */
    public function getCollision($request, ?Event $event = null): Builder
    {
        $startDate = Carbon::parse($request->start)->setTimezone(config('app.timezone'));
        $endDate = Carbon::parse($request->end)->setTimezone(config('app.timezone'));

        return Event::query()
            ->where('room_id', $request->roomId)
            ->where('start_time', '<', $endDate)
            ->where('end_time', '>', $startDate)
            ->when($event !== null, static fn (Builder $query) => $query->whereKeyNot($event->id));
    }

    public function getCollisionCount($request): int
    {
        return $this->getCollision($request)->count();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getConflictEvents($request, ?Event $event = null): array
    {
        $conflictEvents = $this->getCollision($request, $event)->get();
        $conflictObj = [];
        foreach ($conflictEvents as $event) {
            $conflictObj[] = [
                'id' => $event->id,
                'title' => $event->eventName,
                'event' => $event,
                'created_by' => $event->creator,
                'created_at' => $event->created_at
            ];
        }
        return $conflictObj;
    }
}
