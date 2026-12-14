<?php

namespace Artwork\Modules\Calendar\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;

/**
 * Kalendertage, die ein Termin belegt. Bewusst Tage statt 24-h-Schritte ab der Startuhrzeit —
 * sonst fiele der letzte Tag weg, sobald die Enduhrzeit vor der Startuhrzeit liegt
 * (24.10. 15:00 – 26.10. 14:00 ergab nur 24. und 25.10.). Ein Ende exakt um 00:00 belegt den
 * Folgetag nicht (22:00 – 00:00 bleibt eintägig). Spiegel im Frontend: getEventDaysInRange()
 * in calendarDateUtils.js.
 *
 * Mit $overnightUntil (H:i, Kalender-Einstellung „Nachttermine nur am Starttag“) zählt auch ein
 * Ende bis einschließlich dieser Uhrzeit noch zum Vortag: 20:00 – 04:00 bleibt bei „04:00“
 * eintägig, ein Termin von Fr 20:00 bis So 03:00 belegt Fr und Sa. Die Tagesansicht mit
 * Stundenraster übergibt bewusst null, dort muss der Block nach Mitternacht sichtbar bleiben.
 */
final class EventCalendarDays
{
    public static function between(string $start, string $end, ?string $overnightUntil = null): CarbonPeriod
    {
        $eventStart = Carbon::parse($start);
        $eventEnd = Carbon::parse($end);

        if ($eventEnd->gt($eventStart) && $eventEnd->isStartOfDay()) {
            $eventEnd->subMinute();
        }

        $firstDay = $eventStart->copy()->startOfDay();
        $lastDay = $eventEnd->copy()->startOfDay();

        if ($overnightUntil !== null && $lastDay->gt($firstDay) && $eventEnd->format('H:i') <= $overnightUntil) {
            $lastDay->subDay();
        }

        // Defekte Altdaten (Ende vor Start, z.B. 22:00–00:00 am selben Tag) ergäben eine
        // leere Periode — mindestens am Starttag anzeigen.
        if ($lastDay->lt($firstDay)) {
            $lastDay = $firstDay;
        }

        return CarbonPeriod::create($firstDay, $lastDay);
    }

    /**
     * Wie between() (inklusive $overnightUntil), aber nur die Tage innerhalb des angefragten Zeitraums. Ein Termin über Jahrtausende
     * wird so nicht Tag für Tag durchlaufen, sondern nur über die Schnittmenge mit dem Zeitraum.
     *
     * @return list<Carbon>
     */
    public static function betweenWithin(
        string $start,
        string $end,
        CarbonInterface $windowStart,
        CarbonInterface $windowEnd,
        ?string $overnightUntil = null
    ): array {
        $eventDays = self::between($start, $end, $overnightUntil);

        return self::clip(
            Carbon::instance($eventDays->getStartDate()),
            Carbon::instance($eventDays->getEndDate() ?? $eventDays->getStartDate()),
            $windowStart,
            $windowEnd
        );
    }

    /**
     * Tage von $firstDay bis $lastDay, beschnitten auf $windowStart bis $windowEnd (jeweils tagesgenau).
     * Ohne Überschneidung eine leere Liste.
     *
     * @return list<Carbon>
     */
    public static function clip(
        CarbonInterface $firstDay,
        CarbonInterface $lastDay,
        CarbonInterface $windowStart,
        CarbonInterface $windowEnd
    ): array {
        $from = Carbon::instance($firstDay)->startOfDay();
        $windowFrom = Carbon::instance($windowStart)->startOfDay();
        if ($from->lt($windowFrom)) {
            $from = $windowFrom;
        }

        $until = Carbon::instance($lastDay)->startOfDay();
        $windowUntil = Carbon::instance($windowEnd)->startOfDay();
        if ($until->gt($windowUntil)) {
            $until = $windowUntil;
        }

        $days = [];
        for ($day = $from; $day->lte($until); $day = $day->copy()->addDay()) {
            $days[] = $day;
        }

        return $days;
    }
}
