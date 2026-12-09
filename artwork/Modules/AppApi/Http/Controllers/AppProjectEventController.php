<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppEventRequest;
use Artwork\Modules\AppApi\Services\AppEventDetailsService;
use Artwork\Modules\AppApi\Services\AppSystemComponentService;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\Event\Services\EventChangeApprovalService;
use Artwork\Modules\Event\Services\EventRoomBookingService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Room\Services\RoomRequestNotificationService;
use Artwork\Modules\Ticketing\Services\TicketingLock;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppProjectEventController extends Controller
{
    public function __construct(
        private readonly AppSystemComponentService $systemComponentService,
        private readonly AppEventDetailsService $eventDetailsService,
        private readonly RoomRequestNotificationService $roomRequestNotificationService,
        private readonly TicketingLock $ticketingLock,
        private readonly EventChangeApprovalService $changeApprovalService,
        private readonly EventRoomBookingService $eventRoomBookingService,
    ) {
    }

    /**
     * One event with the editor's picker options — deeplinks do not have to
     * load the whole tab payload to edit a single event. A date on sale tells
     * the editor to ask before moving it (TicketingLock::MOVE_CONFIRMED_HEADER).
     */
    public function show(Request $request, Project $project, Event $event): JsonResponse
    {
        $this->authorize('view', $project);
        // Planungstermine nur mit Planungskalender-Recht (EventPolicy::view).
        $this->authorize('view', $event);

        return response()->json([
            ...$this->eventResponse($request->user(), $event),
            'ticketing_on_sale' => $this->ticketingLock->isOnSale($event),
            ...$this->systemComponentService->eventEditorOptions(),
        ]);
    }

    /**
     * Also the calendar's "new date": the app picks the project there and posts to it.
     */
    public function store(AppEventRequest $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        $room = $request->validated('room_id') !== null
            ? Room::query()->find($request->validated('room_id'))
            : null;
        $this->authorize('create', [Event::class, $room]);
        if ($room !== null) {
            // The app always books directly, never as an option/request.
            $this->authorize('book', [Event::class, $room]);
        } else {
            // Like EventController::storeEvent: events without a room need
            // their own right (calendar, not planning calendar).
            $this->authorize('bookWithoutRoom', [Event::class, false]);
        }

        $event = Event::create([
            'event_status_id' => EventStatus::query()->where('default', true)->value('id'),
            ...$this->eventAttributes($request),
            'project_id' => $project->id,
            'user_id' => $request->user()->id,
            'is_planning' => false,
            'occupancy_option' => false,
            'audience' => false,
            'is_loud' => false,
            'is_series' => false,
            'accepted' => false,
            'option_string' => '',
        ]);
        $this->syncProperties($request, $event);

        return response()->json($this->eventResponse($request->user(), $event), 201);
    }

    /**
     * Room and time changes follow the web (EventController::update): without
     * the right to book the room directly, a room change or a period beyond
     * the confirmed booking makes the event a room request
     * (EventChangeApprovalService) and the room admins are notified. A pending request whose details
     * changed refreshes the admins' notification. Moving a date that is on
     * sale needs the ticketing confirmation header (TicketingLock, 422). The
     * app edits a single date: a date of a series moved on its own becomes a
     * series exception, like the web's "only this date".
     *
     * `project_id` moves the date like the web's project field, which only
     * needs the right to edit the date; the app also needs to see the target.
     */
    public function update(AppEventRequest $request, Project $project, Event $event): JsonResponse
    {
        $this->authorize('view', $project);
        $this->authorize('view', $event);
        $this->authorize('update', $event);
        $targetProject = $request->has('project_id')
            ? Project::query()->findOrFail($request->integer('project_id'))
            : $project;
        $this->authorize('view', $targetProject);

        // Raumwechsel: im Zielraum dieselben Rechte wie beim Anlegen dort (wie im Web-Termin-Dialog)
        $targetRoomId = $request->validated('room_id');
        if ($targetRoomId !== null && (int) $targetRoomId !== (int) $event->room_id) {
            $targetRoom = Room::query()->find($targetRoomId);
            abort_if(
                $targetRoom !== null && !$this->eventRoomBookingService->mayMoveInto(
                    $request->user(),
                    (bool) $event->is_planning,
                    $targetRoom
                ),
                403
            );
        }

        $approvalBefore = $this->changeApprovalService->snapshot($event);
        $event->fill([...$this->eventAttributes($request), 'project_id' => $targetProject->id]);
        if ($event->is_series && $event->isDirty(['start_time', 'end_time', 'room_id'])) {
            $event->is_series_exception = true;
        }
        // One save, so a ticketing lock rejects the whole change
        $this->changeApprovalService->evaluate($request->user(), $event, $approvalBefore);
        $event->save();
        $this->syncProperties($request, $event);
        // The policy loaded the OLD room — the request must reach the new room's admins
        if ($event->wasChanged('room_id')) {
            $event->unsetRelation('room');
        }
        if ($event->wasChanged('project_id')) {
            $event->unsetRelation('project');
        }

        if (!$event->is_planning && $event->occupancy_option && $event->room_id !== null) {
            $this->roomRequestNotificationService->notifyRoomAdmins($event);
        }

        return response()->json($this->eventResponse($request->user(), $event));
    }

    /**
     * @return array{event: array<string, mixed>, details: array<string, mixed>}
     */
    private function eventResponse(User $user, Event $event): array
    {
        return [
            'event' => $this->systemComponentService->eventPayload($user, $event),
            'details' => $this->eventDetailsService->details($user, $event),
        ];
    }

    /**
     * Only the fields sent; the others keep their value (the name excepted, see AppEventRequest).
     *
     * @return array<string, mixed>
     */
    private function eventAttributes(AppEventRequest $request): array
    {
        return [
            'eventName' => $request->validated('name'),
            // The columns hold the app time zone's wall clock; the app sends
            // UTC, so convert like EventStoreRequest does for the web.
            'start_time' => Carbon::parse($request->validated('start'))->setTimezone(config('app.timezone')),
            'end_time' => Carbon::parse($request->validated('end'))->setTimezone(config('app.timezone')),
            'allDay' => $request->validated('all_day'),
            'event_type_id' => $request->validated('event_type_id'),
            ...$request->safe()->only(['room_id', 'description', 'admission_time', 'event_status_id']),
        ];
    }

    private function syncProperties(AppEventRequest $request, Event $event): void
    {
        if ($request->has('event_property_ids')) {
            $event->eventProperties()->sync($request->validated('event_property_ids'));
            $event->unsetRelation('eventProperties');
        }
    }
}
