<?php

namespace Artwork\Modules\Calendar\Support;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Gemeinsame Obergrenze für Zeiträume von Kalender, Planungskalender, Dienstplan und deren PDF-Exporten:
 * höchstens fünf Jahre zwischen Start und Ende (wie MaxSeriesLength bei Abwesenheitsserien). Die
 * Oberfläche selbst fordert deutlich weniger an (Kalender monatsweise, Seiten höchstens zwei Jahre,
 * Dienstplan sechs Monate); die Grenze fängt nur Anfragen über Jahrhunderte ab, die je Tag Objekte
 * bauen und so Worker und Speicher aufbrauchen.
 *
 * Zeiträume aus der Anfrage: validatedRange()/assertWithinLimit() melden 422. Zeiträume aus
 * gespeicherten Filtern oder dem Projektzeitraum: clamp() kappt still, damit eine Seite nach dem
 * Update nicht wegen alter Einstellungen mit einem Fehler endet.
 */
final class CalendarPeriodLimit
{
    public const MAX_YEARS = 5;

    public const MAX_MONTHS = self::MAX_YEARS * 12;

    /**
     * Liegt das Ende mehr als MAX_YEARS nach dem Start (tagesgenau)?
     */
    public static function exceeds(CarbonInterface $start, CarbonInterface $end): bool
    {
        return Carbon::instance($end)->startOfDay()
            ->gt(Carbon::instance($start)->startOfDay()->addYears(self::MAX_YEARS));
    }

    /**
     * Kappt das Ende auf Start + MAX_YEARS (Tagesende). Kürzere Zeiträume bleiben unverändert.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function clamp(CarbonInterface $start, CarbonInterface $end): array
    {
        $start = Carbon::instance($start);
        $end = Carbon::instance($end);

        if (self::exceeds($start, $end)) {
            $end = $start->copy()->addYears(self::MAX_YEARS)->endOfDay();
        }

        return [$start, $end];
    }

    /**
     * Wirft eine ValidationException (422) auf $field, wenn der Zeitraum länger als MAX_YEARS ist.
     */
    public static function assertWithinLimit(CarbonInterface $start, CarbonInterface $end, string $field): void
    {
        if (self::exceeds($start, $end)) {
            throw ValidationException::withMessages([
                $field => __('The period may cover at most :years years.', ['years' => self::MAX_YEARS]),
            ]);
        }
    }

    /**
     * Validiert Start und Ende aus der Anfrage (Pflicht, Datum, Ende nicht vor Start, höchstens MAX_YEARS)
     * und liefert [Start (Tagesanfang), Ende (Tagesende)].
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function validatedRange(
        Request $request,
        string $startKey = 'start_date',
        string $endKey = 'end_date'
    ): array {
        $validated = $request->validate([
            $startKey => ['required', 'date'],
            $endKey => ['required', 'date', 'after_or_equal:' . $startKey],
        ]);

        $start = Carbon::parse($validated[$startKey])->startOfDay();
        $end = Carbon::parse($validated[$endKey])->endOfDay();

        self::assertWithinLimit($start, $end, $endKey);

        return [$start, $end];
    }

    /**
     * Wirft eine ValidationException (422) auf $field, wenn mehr als MAX_MONTHS Monate angefragt werden.
     */
    public static function assertMonthCountWithinLimit(int $monthCount, string $field): void
    {
        if ($monthCount > self::MAX_MONTHS) {
            throw ValidationException::withMessages([
                $field => __('The period may cover at most :years years.', ['years' => self::MAX_YEARS]),
            ]);
        }
    }

    /**
     * Anzahl der Kalendermonate von $start bis $end (beide Monate eingeschlossen), ohne über die Monate
     * zu iterieren.
     */
    public static function monthCount(CarbonInterface $start, CarbonInterface $end): int
    {
        return ($end->year - $start->year) * 12 + ($end->month - $start->month) + 1;
    }
}
