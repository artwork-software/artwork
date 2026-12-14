<?php

namespace App\Settings;

use Carbon\Carbon;
use Spatie\LaravelSettings\Settings;

class GeneralCalendarSettings extends Settings
{

    public string $start;
    public string $end;

    // Tagesbemerkungen: instanzweite Aktivierung der Spalte + Pflicht-Anzeige
    // (true = User können die Spalte nicht über die Anzeigeeinstellungen abwählen)
    public bool $day_remarks_enabled;
    public bool $day_remarks_mandatory;

    // false = im Termin-Dialog kann kein neues Projekt angelegt werden, nur bestehende verknüpft werden
    public bool $project_creation_from_events_enabled;

    // true = Termine eines Raums, die sich mindestens eine Minute überschneiden, rahmt der Kalender rot ein
    public bool $highlight_event_conflicts;

    // true = Termine, die am Folgetag bis spätestens overnight_events_until enden, stehen in den
    // Tagesspalten von Kalender, Planungskalender und PDF-Export nur an ihrem Starttag
    public bool $overnight_events_on_start_day_only;
    public string $overnight_events_until;

    /**
     * Uhrzeit (H:i), bis zu der ein Terminende noch zum Vortag zählt; null = Funktion aus.
     */
    public function overnightCutoff(): ?string
    {
        return $this->overnight_events_on_start_day_only ? $this->overnight_events_until : null;
    }

    public static function group(): string
    {
        return 'calendar';
    }
}
