<?php

namespace Artwork\Modules\AppApi\Services;

use Artwork\Modules\AppApi\Support\WorkerContact;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Shift\Serializers\ShiftListViewSerializer;
use Artwork\Modules\Shift\Services\ShiftListViewService;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Collection;

class AppShiftListService
{
    public function __construct(
        private readonly ShiftListViewService $shiftListViewService,
        private readonly ShiftListViewSerializer $serializer,
        private readonly ModuleSettingsService $moduleSettingsService,
    ) {
    }

    /**
     * Same conditions as the shift-list endpoints: "view shift plan" and the
     * shift plan module switched on (admins like in the web).
     */
    public function canViewShiftList(User $user): bool
    {
        if (!$user->can(PermissionEnum::VIEW_SHIFT_PLAN->value)) {
            return false;
        }

        return $this->moduleSettingsService->isModuleOpenFor($user, 'shift_plan');
    }

    /**
     * One shift of the Dienstplan with its date, room and date it belongs to.
     *
     * @return array{shift: array<string, mixed>, can_edit: bool}
     */
    public function shiftDetail(User $viewer, Shift $shift): array
    {
        $shift->load($this->shiftListViewService->listViewRelations(
            Carbon::parse($shift->start_date),
            Carbon::parse($shift->end_date ?? $shift->start_date),
        ));
        $serialized = $this->serializer->serializeShift($shift);
        $mapped = $this->shiftMapper($viewer, [$serialized])($serialized);

        return [
            'shift' => [
                ...$mapped,
                'event' => $shift->event !== null
                    ? ['id' => $shift->event->id, 'name' => $shift->event->eventName ?? '']
                    : null,
                'room' => $shift->room !== null ? ['id' => $shift->room->id, 'name' => $shift->room->name] : null,
            ],
            'can_edit' => $mapped['can_edit'],
        ];
    }

    /**
     * The shifts of a date in the list shape, ordered by day and start.
     *
     * @return array<int, array<string, mixed>>
     */
    public function shiftsOfEvent(User $viewer, Event $event): array
    {
        $shifts = $event->shifts()
            ->with($this->shiftListViewService->listViewRelations($event->start_time, $event->end_time))
            ->orderBy('start_date')
            ->orderBy('start')
            ->get()
            ->map(fn (Shift $shift): array => $this->serializer->serializeShift($shift))
            ->values()
            ->all();

        return array_map($this->shiftMapper($viewer, $shifts), $shifts);
    }

    /**
     * The Dienstplan-Listenansicht (day → room → shifts) in the app contract
     * shape. Wraps the web list view's aggregation with the user's persisted web
     * settings and filters — app mirrors exactly what the user sees on the
     * web — and slims the payload to the fields the app renders. The app
     * validates this shape on the device, so keys are load-bearing.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDays(User $user, Carbon $startDate, Carbon $endDate): array
    {
        // Same settings and filter rows the web list view uses; only the date
        // range comes from the request.
        $groupedShifts = $this->shiftListViewService->getGroupedShifts(
            $startDate,
            $endDate,
            $this->shiftListViewService->settingsFor($user),
            $this->shiftListViewService->filterFor($user),
        );

        $mapShift = $this->shiftMapper(
            $user,
            collect($groupedShifts)->flatMap(static fn (array $group): array => array_merge(
                ...array_map(static fn (array $room): array => $room['shifts'], $group['rooms']),
            ))->all(),
        );

        $days = [];
        foreach ($groupedShifts as $group) {
            $rooms = [];
            foreach ($group['rooms'] as $room) {
                // Appointment-only room buckets (settings.show_appointments) carry
                // no shifts — the app calendar screen covers events instead.
                if ($room['shifts'] === []) {
                    continue;
                }

                $rooms[] = [
                    // Core groups roomless shifts under a sentinel id 0 — the
                    // wire promises a real id or null.
                    'id' => ($room['room']['id'] ?? 0) === 0 ? null : $room['room']['id'],
                    'name' => $room['room']['name'],
                    'shifts' => array_map($mapShift, $room['shifts']),
                ];
            }

            if ($rooms === []) {
                continue;
            }

            $days[] = [
                'date' => $group['day'],
                'holidays' => array_map(
                    static fn (array $holiday): array => [
                        'name' => $holiday['name'],
                        'color' => $holiday['color'],
                    ],
                    $group['holidays'],
                ),
                'rooms' => $rooms,
                'open_count' => array_sum(array_map(
                    static fn (array $room): int => array_sum(array_column($room['shifts'], 'open_count')),
                    $rooms,
                )),
            ];
        }

        return $days;
    }

    /**
     * Maps serialized list shifts with what they need from outside the list view in one go: the
     * staff's contact data (the list view loads names only, contacts need the privacy flags) and
     * whether the viewer may open each shift in its project's shift editor.
     *
     * @param list<array<string, mixed>> $shifts
     * @return Closure(array<string, mixed>): array<string, mixed>
     */
    private function shiftMapper(User $viewer, array $shifts): Closure
    {
        $contacts = User::query()
            ->whereKey(collect($shifts)->flatMap(static fn (array $shift): array => array_column(
                array_filter($shift['workers'], static fn (array $worker): bool => $worker['type'] === 'user'),
                'id',
            ))->unique()->all())
            ->get()
            ->keyBy('id');
        // The editor is project-scoped (shift.project_id), like the web shift tab.
        $editableProjectIds = $viewer->can('plan-shifts')
            ? Project::query()
                ->whereKey(collect($shifts)->pluck('project_id')->filter()->unique()->all())
                ->get()
                ->filter(static fn (Project $project): bool => $viewer->can('view', $project))
                ->modelKeys()
            : [];

        return fn (array $shift): array => $this->mapShift(
            $shift,
            $contacts,
            $viewer,
            in_array($shift['project_id'], $editableProjectIds, true),
        );
    }

    /**
     * Slims a ShiftListViewSerializer shift down to what the app renders.
     * required_count/assigned_count reproduce the web list view's staffing
     * counter (workers vs. sum of the qualification requirements).
     *
     * @param array<string, mixed> $shift
     * @param Collection<int, User> $contacts
     * @return array<string, mixed>
     */
    private function mapShift(array $shift, Collection $contacts, User $viewer, bool $canEdit): array
    {
        $requiredCount = (int) array_sum(array_column($shift['shifts_qualifications'], 'value'));
        $assignedCount = count($shift['workers']);

        return [
            'id' => $shift['id'],
            'date' => $shift['start_date'],
            'start' => $shift['start'],
            'end' => $shift['end'],
            'break_minutes' => (int) $shift['break_minutes'],
            'description' => $shift['description'],
            'is_committed' => (bool) $shift['is_committed'],
            'in_workflow' => (bool) $shift['in_workflow'],
            'craft' => $shift['craft'],
            'project' => $shift['project'] ?? $shift['event']['project'] ?? null,
            'required_count' => $requiredCount,
            'assigned_count' => $assignedCount,
            'open_count' => max($requiredCount - $assignedCount, 0),
            'workers' => array_map(
                static fn (array $worker): array => [
                    'id' => $worker['id'],
                    'type' => $worker['type'],
                    'name' => $worker['name'],
                    'is_unavailable' => (bool) $worker['is_unavailable'],
                    ...WorkerContact::for(
                        $worker['type'] === 'user' ? $contacts->get($worker['id']) : null,
                        $viewer,
                    ),
                ],
                $shift['workers'],
            ),
            'can_edit' => $canEdit,
        ];
    }
}
