<?php

namespace Artwork\Modules\Calendar\Services;

use Carbon\Carbon;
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
}
