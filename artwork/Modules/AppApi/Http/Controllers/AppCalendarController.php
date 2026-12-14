<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppDateRangeRequest;
use Artwork\Modules\AppApi\Services\AppCalendarService;
use Artwork\Modules\AppApi\Services\AppSystemComponentService;
use Artwork\Modules\Event\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AppCalendarController extends Controller
{
    public function __construct(
        private readonly AppCalendarService $calendarService,
    ) {
    }

    /**
     * Parity with the web calendar: no dedicated view permission exists, any
     * authenticated user may see the room occupancy calendar.
     */
    public function show(AppDateRangeRequest $request): JsonResponse
    {
        $startDate = $request->startDate();
        $endDate = $request->endDate();

        return response()->json([
            'start' => $startDate->format('Y-m-d'),
            'end' => $endDate->format('Y-m-d'),
            'days' => $this->calendarService->getDays($startDate, $endDate),
        ]);
    }

    /**
     * One date of the calendar; planning dates only with the planning calendar right, like in the web.
     */
    public function showEvent(Request $request, Event $event): JsonResponse
    {
        $this->authorize('view', $event);

        return response()->json($this->calendarService->eventDetail($request->user(), $event));
    }

    /** The date editor's options for a new date outside a project tab, the same lists the schedule tab carries. */
    public function eventEditorOptions(AppSystemComponentService $systemComponents): JsonResponse
    {
        return response()->json($systemComponents->eventEditorOptions());
    }
}
