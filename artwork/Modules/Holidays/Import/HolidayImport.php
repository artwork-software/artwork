<?php

namespace Artwork\Modules\Holidays\Import;

use App\Settings\HolidaySettings;
use Artwork\Modules\Holidays\Models\Holiday;
use Artwork\Modules\Holidays\Models\Subdivision;
use Artwork\Modules\Holidays\Services\HolidayService;
use Illuminate\Bus\Queueable;

class HolidayImport
{
    use Queueable;

    public function __construct()
    {
    }

    public function handle(
        HolidayService $holidayService
    ): void {
        $settings = app(HolidaySettings::class);
        $subdivisions = Subdivision::whereIn('id', $settings->subdivisions)->get();
        $responses = $holidayService->getHolidaysFromAPI(
            selectedSubdivisions: $subdivisions,
            publicHolidays: $settings->public_holidays,
            schoolHolidays: $settings->school_holidays,
        );

        $mergedHolidays = $holidayService->mergeHolidays(
            responses: $responses,
            selectedSubdivisions: $subdivisions,
        );

        // Erst nach erfolgreichem Abruf abgleichen: fällt die Schnittstelle aus, bleiben die bisherigen Feiertage.
        // Bestehende Einträge behalten dabei ihren Sondertag-Haken.
        $holidayService->applyImport(
            $holidayService->planImport($mergedHolidays),
            Holiday::query()->where('from_api', true)->value('color') ?? '#333'
        );
    }
}
