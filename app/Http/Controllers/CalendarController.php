<?php

namespace App\Http\Controllers;

use App\Settings\GeneralCalendarSettings;
use Artwork\Modules\Area\Services\AreaService;
use Artwork\Modules\EventType\Services\EventTypeService;
use Artwork\Modules\Filter\Services\FilterService;
use Artwork\Modules\Room\Services\RoomService;
use Artwork\Modules\Room\Services\RoomAttributeService;
use Artwork\Modules\Room\Services\RoomCategoryService;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    /**
     * @return array<string, mixed>
     */
    public function getCalendarFilterDefinitions(
        FilterService $filterService,
    ): array {
        return $filterService->getCalendarFilterDefinitions();
    }


    public function settingIndex(): Response
    {
        $this->authorize('view', GeneralSettings::class);

        $calendarSettings = app(GeneralCalendarSettings::class);

        return Inertia::render('Settings/Calendar/Index', [
            'calendarSettings' => $calendarSettings,
        ]);
    }

    public function storeSettings(Request $request): RedirectResponse
    {
        $this->authorize('view', GeneralSettings::class);

        $validated = $request->validate([
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i'],
            'day_remarks_enabled' => ['sometimes', 'boolean'],
            'day_remarks_mandatory' => ['sometimes', 'boolean'],
            'project_creation_from_events_enabled' => ['sometimes', 'boolean'],
            'highlight_event_conflicts' => ['sometimes', 'boolean'],
            'overnight_events_on_start_day_only' => ['sometimes', 'boolean'],
            'overnight_events_until' => ['sometimes', 'date_format:H:i'],
        ]);

        $calendarSettings = app(GeneralCalendarSettings::class);
        $calendarSettings->start = $validated['start'];
        $calendarSettings->end = $validated['end'];
        $calendarSettings->day_remarks_enabled = $request->boolean('day_remarks_enabled');
        $calendarSettings->day_remarks_mandatory = $request->boolean('day_remarks_mandatory');
        $calendarSettings->project_creation_from_events_enabled = $request->boolean(
            'project_creation_from_events_enabled',
            true
        );
        $calendarSettings->highlight_event_conflicts = $request->boolean('highlight_event_conflicts', true);
        $calendarSettings->overnight_events_on_start_day_only = $request->boolean(
            'overnight_events_on_start_day_only',
            $calendarSettings->overnight_events_on_start_day_only
        );
        $calendarSettings->overnight_events_until = $validated['overnight_events_until']
            ?? $calendarSettings->overnight_events_until;
        $calendarSettings->save();

        return redirect()->back();
    }
}
