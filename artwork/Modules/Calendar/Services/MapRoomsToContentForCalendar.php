<?php

namespace Artwork\Modules\Calendar\Services;

use App\Settings\GeneralCalendarSettings;
use Artwork\Modules\Calendar\DTO\CalendarFrontendDataDTO;
use Artwork\Modules\Calendar\DTO\CalendarRoomDTO;
use Artwork\Modules\Calendar\DTO\CalendarShiftDTO;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\User\Models\UserFilter;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

trait MapRoomsToContentForCalendar
{
    /**
     * @param bool $isDailyView Tagesansicht mit Stundenraster: Nachttermine bleiben dort auch am
     *                          Folgetag stehen, die Einstellung „nur am Starttag“ greift nicht
     */
    public function mapRoomsToContentForCalendar(
        Collection $rooms,
        $startDate,
        $endDate,
        bool $isDailyView = false
    ): CalendarFrontendDataDTO {
        $overnightUntil = $isDailyView ? null : app(GeneralCalendarSettings::class)->overnightCutoff();

        $period = collect(CarbonPeriod::create($startDate, '1 day', $endDate))
            ->mapWithKeys(fn($date) => [$date->format('d.m.Y') => ['events' => [], 'shifts' => []]])
            ->toArray();
        // Termine und Schichten nur über die Schnittmenge mit dem angefragten Zeitraum aufspannen:
        // ein Termin über Jahrtausende darf nicht Tag für Tag materialisiert werden
        $windowStart = Carbon::parse($startDate)->startOfDay();
        $windowEnd = Carbon::parse($endDate)->startOfDay();
        $roomsData = $rooms->map(function ($room) use ($period, $windowStart, $windowEnd, $overnightUntil) {
            $content = $period;

            $groupedEvents = $room->events->flatMap(
                function ($eventDTO) use ($windowStart, $windowEnd, $overnightUntil) {
                    return collect(
                        EventCalendarDays::betweenWithin(
                            $eventDTO->start,
                            $eventDTO->end,
                            $windowStart,
                            $windowEnd,
                            $overnightUntil
                        )
                    )
                        ->map(fn($date) => [
                            'date' => $date->format('d.m.Y'),
                            'event' => $eventDTO,
                        ]);
                }
            )->groupBy('date');

            foreach ($groupedEvents as $date => $eventsOnDate) {
                if (isset($content[$date])) {
                    $content[$date]['events'] = $eventsOnDate->pluck('event')->all();
                }
            }

            // Nur explizit angehängte ShiftDTOs lesen — sonst würde $room->shifts die
            // Eloquent-Relation lazy-laden (PDF-Pfad setzt keine Shifts).
            $roomShifts = $room->getAttributes()['shifts'] ?? collect();
            $groupedShifts = collect($roomShifts)->flatMap(
                fn($shiftDTO) => $shiftDTO->startDate && $shiftDTO->endDate
                    ? collect(
                        EventCalendarDays::clip(
                            Carbon::parse($shiftDTO->startDate),
                            Carbon::parse($shiftDTO->endDate),
                            $windowStart,
                            $windowEnd
                        )
                    )->map(fn($date) => [
                        'date' => $date->format('d.m.Y'),
                        'shift' => $shiftDTO,
                    ])
                    : collect()
            )->groupBy('date');

            foreach ($groupedShifts as $date => $shiftsOnDate) {
                if (isset($content[$date])) {
                    $content[$date]['shifts'] = $shiftsOnDate->pluck('shift')->all();
                }
            }

            return new CalendarRoomDTO(
                roomId: $room->id,
                roomName: $room->name,
                content: $content,
                roomColor: $room->getEffectiveColor()
            );
        })->values()->toArray();

        return new CalendarFrontendDataDTO(rooms: $roomsData);
    }

    /**
     * Lädt eigenständige Schichten (ohne Termin) für die gefilterten Räume und hängt sie
     * als ShiftDTO-Collections an $room->shifts. Termingebundene Schichten sind Alt-Bestand
     * und werden im Kalender bewusst nicht mehr angezeigt.
     */
    public function attachStandaloneShiftsToRooms(
        Collection $rooms,
        $startDate,
        $endDate,
        ?UserFilter $filter = null,
    ): Collection {
        $roomIds = $rooms->pluck('id');

        // Kalender-Kacheln zeigen nur Zählstände — das CalendarShiftDTO aggregiert
        // die Zuweisungen serverseitig; workers/vacations werden weder serialisiert
        // noch (im Fall der Abwesenheiten) überhaupt geladen. Die vollen Worker-
        // Daten liefert weiterhin der Schichtplan-Pfad (ShiftDTO).
        $shifts = Shift::query()
            ->select([
                'id',
                'start_date',
                'end_date',
                'start',
                'end',
                'break_minutes',
                'event_id',
                'description',
                'craft_id',
                'room_id',
                'project_id',
                'is_committed',
                'in_workflow',
                'shift_group_id',
            ])
            ->whereNull('event_id')
            ->whereIn('room_id', $roomIds)
            ->when(!empty($filter?->craft_ids), fn($q) => $q->whereIn('craft_id', $filter->craft_ids))
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->with([
                'craft:id,name,abbreviation,color',
                'shiftsQualifications',
                'globalQualifications',
                'project:id,name',
            ])
            ->orderBy('start')
            ->get();

        // Zählstände per Aggregat statt alle zugewiesenen Personen (samt Pivot und globalen
        // Qualifikationen) zu hydrieren — die Kachel zeigt nur besetzt/gefordert
        $workerCounts = app(CalendarShiftWorkerCounts::class)->forShiftIds($shifts->modelKeys());

        $shiftDTOs = $shifts
            ->map(fn(Shift $shift) => CalendarShiftDTO::fromModel($shift, $workerCounts[$shift->id] ?? [[], [], 0]))
            ->groupBy('roomId');

        foreach ($rooms as $room) {
            $room->shifts = $shiftDTOs[$room->id] ?? collect();
        }

        return $rooms;
    }
}
