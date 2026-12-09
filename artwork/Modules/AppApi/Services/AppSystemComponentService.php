<?php

namespace Artwork\Modules\AppApi\Services;

use App\Settings\EventSettings;
use App\Settings\ShiftSettings;
use Artwork\Modules\AppApi\Enums\WorkerType;
use Artwork\Modules\AppApi\Support\CraftPayload;
use Artwork\Modules\AppApi\Support\WorkerContact;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\Craft\Services\CraftScopeService;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventProperty;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Comment;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Services\ProjectComponentVisibilityService;
use Artwork\Modules\Project\Services\ProjectDocumentPlacementService;
use Artwork\Modules\Project\Services\ProjectTabDocumentService;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\ServiceProvider\Models\ServiceProvider;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Shift\Models\ShiftQualification;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\URL;

/**
 * Builds the read-only `value` payloads of the system tab components
 * (schedule, shifts, checklists, comments, …) for the app tab renderer.
 * The data recipes mirror ProjectPrintLayoutController::show(); checklist
 * visibility mirrors ProjectTabChecklistService.
 */
class AppSystemComponentService
{
    private const EVENT_RELATIONS = [
        'room:id,name',
        // user_id: EventPolicy::update lässt Projektersteller:innen über ProjectPolicy::update zu
        'project:id,name,user_id',
        'event_type:id,name,abbreviation,hex_code',
        'eventStatus:id,name,color',
        'creator:id',
    ];

    private const SHIFT_RELATIONS = [
        'craft',
        'room:id,name',
        'project:id,name',
        'event:id,eventName',
        'users',
        'freelancer',
        'serviceProvider',
        'shiftsQualifications.shiftQualification',
    ];

    public function __construct(
        private readonly ShiftSettings $shiftSettings,
        private readonly ProjectComponentVisibilityService $visibility,
        private readonly ProjectTabDocumentService $documents,
        private readonly ProjectDocumentPlacementService $placements,
        private readonly CraftScopeService $craftScopeService,
        private readonly EventSettings $eventSettings,
        private readonly AppMaterialIssueService $materialIssues,
    ) {
    }

    /**
     * @param array<int, int> $scope ComponentInTab scope (tab ids) for checklist and document components.
     * @return array<string, mixed>|null Null for types the app renders from the project header itself.
     */
    public function valueFor(
        User $user,
        Project $project,
        ProjectTabComponentEnum $type,
        array $scope,
        ?string $placementKey = null,
    ): ?array {
        return match ($type) {
            // BULK_EDIT is the web's "Schedule" tab (bulk event editor) — on
            // app both render as the same event list.
            ProjectTabComponentEnum::CALENDAR,
            ProjectTabComponentEnum::BULK_EDIT => [
                'days' => $this->eventDays($user, $project),
                ...$this->eventEditorOptions(),
            ],
            ProjectTabComponentEnum::SHIFT_TAB => [
                'days' => $this->shiftDays($user, $project),
                // Instance setting — when false the app must not offer the
                // overbooking confirmation at all (parity with the web planner).
                'overbooking_allowed' => $this->shiftSettings->allow_shift_overbooking,
                ...$this->shiftEditorOptions($user),
            ],
            ProjectTabComponentEnum::CHECKLIST => ['checklists' => $this->checklists($user, $project, $scope)],
            ProjectTabComponentEnum::CHECKLIST_ALL => ['checklists' => $this->checklists($user, $project, [])],
            ProjectTabComponentEnum::COMMENT_TAB,
            ProjectTabComponentEnum::COMMENT_ALL_TAB => ['comments' => $this->comments($user, $project)],
            ProjectTabComponentEnum::PROJECT_DOCUMENTS => [
                'files' => $this->files($user, $project, $scope, $placementKey),
                'placement_key' => $placementKey,
            ],
            ProjectTabComponentEnum::PROJECT_ALL_DOCUMENTS => [
                'files' => $this->files($user, $project, []),
                'placement_key' => null,
            ],
            ProjectTabComponentEnum::PROJECT_ATTRIBUTES => [
                'categories' => $project->categories->pluck('name')->all(),
                'genres' => $project->genres->pluck('name')->all(),
                'sectors' => $project->sectors->pluck('name')->all(),
            ],
            ProjectTabComponentEnum::PROJECT_PERIOD => [
                'first' => $project->first_and_last_event_date['first_event_date'] ?? null,
                'last' => $project->first_and_last_event_date['last_event_date'] ?? null,
            ],
            ProjectTabComponentEnum::GENERAL_SHIFT_INFORMATION => [
                'text' => $project->shift_description,
            ],
            ProjectTabComponentEnum::SHIFT_CONTACT_PERSONS => [
                'names' => $project->shift_contact->map(static fn (User $contact) => $contact->full_name)->all(),
            ],
            ProjectTabComponentEnum::PROJECT_BUDGET_DEADLINE => [
                // ISO date on the wire — display formatting is the app's job.
                'date' => $project->budget_deadline
                    ? Carbon::parse($project->budget_deadline)->format('Y-m-d')
                    : null,
            ],
            ProjectTabComponentEnum::BUDGET_INFORMATIONS => [
                'cost_center' => $project->costCenter?->name,
                'description' => $project->cost_center_description ?: null,
                'gema' => (bool) $project->gema,
            ],
            ProjectTabComponentEnum::PROJECT_MATERIAL_ISSUE_COMPONENT => $this->materialIssues->value($user, $project),
            // Rendered client-side from the project header payload.
            default => null,
        };
    }

    /**
     * Whether the user may write through a system component: create events on
     * the schedule (per-event editability is flagged on each event), edit
     * shifts, add comments, upload documents or add material issues. Mirrors the web's guards (EventPolicy,
     * ShiftController's shift-planner check, CommentPolicy::createInProject, ProjectFilePolicy::create,
     * MaterialIssuePolicy::create).
     */
    public function isWritable(User $user, Project $project, ProjectTabComponentEnum $type, Component $component): bool
    {
        return match ($type) {
            // The upload endpoint's own rule, like the web's upload area (every project writer)
            ProjectTabComponentEnum::PROJECT_DOCUMENTS,
            ProjectTabComponentEnum::PROJECT_ALL_DOCUMENTS => $user->can('create', [ProjectFile::class, $project]),
            ProjectTabComponentEnum::CALENDAR,
            ProjectTabComponentEnum::BULK_EDIT => $user->can('create', Event::class),
            ProjectTabComponentEnum::SHIFT_TAB => $user->can('plan-shifts'),
            ProjectTabComponentEnum::COMMENT_TAB,
            ProjectTabComponentEnum::COMMENT_ALL_TAB => $user->can('createInProject', [Comment::class, $project]),
            // New lists, where the web's checklist component offers them
            ProjectTabComponentEnum::CHECKLIST,
            ProjectTabComponentEnum::CHECKLIST_ALL => $user->can('writeComponent', [$project, $component]),
            // New issues for this project; editing each issue is flagged on the issue
            ProjectTabComponentEnum::PROJECT_MATERIAL_ISSUE_COMPONENT => $this->materialIssues
                ->canCreate($user, $project),
            default => false,
        };
    }

    /**
     * A single event with its relations loaded — the response of the event
     * endpoints, identical to an entry of the schedule component.
     *
     * @return array<string, mixed>
     */
    public function eventPayload(User $user, Event $event): array
    {
        return $this->mapEvent($user, $event->load(self::EVENT_RELATIONS));
    }

    /**
     * A single shift re-read from the database — the response of the shift
     * endpoints after a write, identical to an entry of the shift component.
     *
     * @return array<string, mixed>
     */
    public function shiftPayload(User $viewer, Shift $shift): array
    {
        return $this->mapShift($viewer, $shift->refresh()->load(self::SHIFT_RELATIONS));
    }

    /**
     * @return array<string, mixed>
     */
    public function mapEvent(User $user, Event $event): array
    {
        return [
            'id' => $event->id,
            'name' => $event->eventName,
            'start' => $event->start_time->toIso8601String(),
            'end' => $event->end_time->toIso8601String(),
            'all_day' => (bool) $event->allDay,
            'event_type' => $event->event_type === null ? null : [
                'id' => $event->event_type->id,
                'name' => $event->event_type->name,
                'abbreviation' => $event->event_type->abbreviation,
                'hex_code' => $event->event_type->hex_code,
            ],
            'room' => $event->room === null ? null : ['id' => $event->room->id, 'name' => $event->room->name],
            'project' => $event->project === null
                ? null
                : ['id' => $event->project->id, 'name' => $event->project->name],
            'status_color' => $event->eventStatus?->color,
            'can_edit' => $user->can('update', $event),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mapShift(User $viewer, Shift $shift): array
    {
        $workers = collect([...$shift->users, ...$shift->freelancer, ...$shift->serviceProvider])
            ->map(static fn (User|Freelancer|ServiceProvider $worker): array => [
                'id' => $worker->id,
                'type' => WorkerType::of($worker)->value,
                'name' => WorkerType::displayName($worker),
                'qualification_id' => $worker->pivot->shift_qualification_id,
                'is_overbooked' => (bool) $worker->pivot->is_overbooked,
                ...WorkerContact::for($worker, $viewer),
            ])
            ->all();

        return [
            'id' => $shift->id,
            'date' => $shift->start_date === null
                ? null
                : Carbon::parse($shift->start_date)->toDateString(),
            'end_date' => $shift->end_date === null
                ? null
                : Carbon::parse($shift->end_date)->toDateString(),
            'start' => $shift->start,
            'end' => $shift->end,
            'break_minutes' => (int) $shift->break_minutes,
            'description' => $shift->description ?: null,
            'craft' => $shift->craft === null ? null : CraftPayload::of($shift->craft),
            'room' => $shift->room === null ? null : ['id' => $shift->room->id, 'name' => $shift->room->name],
            'project' => $shift->project === null
                ? null
                : ['id' => $shift->project->id, 'name' => $shift->project->name],
            'event' => $shift->event?->eventName,
            'is_committed' => (bool) $shift->is_committed,
            'required_count' => (int) $shift->shiftsQualifications->sum('value'),
            'assigned_count' => count($workers),
            'workers' => $workers,
            // The shift's qualification slots with their staffing, for the
            // detail view's open-slot lines and the assignment picker.
            // `assigned` counts regular bookings only — overbooked workers do
            // not occupy a regular slot (same rule as the web planner).
            'qualifications' => $shift->shiftsQualifications
                ->map(static function ($slot) use ($workers): array {
                    $onSlot = collect($workers)->where('qualification_id', $slot->shift_qualification_id);

                    return [
                        'id' => $slot->shift_qualification_id,
                        'name' => $slot->shiftQualification?->name,
                        'required' => (int) $slot->value,
                        'assigned' => $onSlot->where('is_overbooked', false)->count(),
                        'overbooked' => $onSlot->where('is_overbooked', true)->count(),
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{id: int, name: string, done: bool, deadline: string|null}
     */
    public function mapTask(Task $task): array
    {
        return [
            'id' => $task->id,
            'name' => $task->name,
            'done' => (bool) $task->done,
            'deadline' => $task->deadline?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mapComment(Comment $comment): array
    {
        return [
            'id' => $comment->id,
            'text' => $comment->text,
            'author' => $comment->user?->full_name,
            'date' => $comment->created_at?->toIso8601String(),
        ];
    }

    /**
     * Crafts, rooms and qualifications the shift editor offers as pickers. Like
     * the web shift dialog: only crafts the user may plan (CraftScopeService),
     * each with the functions linked to it (craft_shift_qualification).
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function shiftEditorOptions(User $user): array
    {
        $availableQualifications = ShiftQualification::query()
            ->available()
            ->orderBy('id')
            ->get(['id', 'name']);

        return [
            'crafts' => $this->craftScopeService
                ->applyPlannableScope(Craft::query()->without('craftShiftPlaner'), $user)
                ->with('qualifications')
                ->orderBy('name')
                ->get()
                ->map(static fn (Craft $craft): array => [
                    ...CraftPayload::of($craft),
                    'qualification_ids' => $craft->qualifications
                        ->pluck('id')
                        ->intersect($availableQualifications->pluck('id'))
                        ->values()
                        ->all(),
                ])
                ->all(),
            'rooms' => Room::query()->orderBy('name')->get(['id', 'name'])
                ->map(static fn (Room $room): array => ['id' => $room->id, 'name' => $room->name])
                ->all(),
            'shift_qualifications' => $availableQualifications
                ->map(static fn (ShiftQualification $qualification): array => [
                    'id' => $qualification->id,
                    'name' => $qualification->name,
                ])
                ->all(),
        ];
    }

    /**
     * Whether the user can create a date through the app: the app books directly, never as a room request
     * (AppProjectEventController::store), so this is EventPolicy::create plus a direct booking — without a
     * room ("Termine fest planen") or in at least one room (EventPolicy::book). Someone who may only
     * request rooms in the web gets false.
     */
    public function canCreateEvents(User $user): bool
    {
        $createsAnywhere = $user->can('create', Event::class);
        if ($createsAnywhere && $user->can('bookWithoutRoom', [Event::class, false])) {
            return true;
        }

        // The policies per room as one query: a room admin may both; otherwise creating needs a general right
        // or the room's request right, and booking directly the instance setting or a room everyone may book.
        $alwaysDirect = $this->eventSettings->always_direct_booking;
        if ($createsAnywhere && $alwaysDirect) {
            return Room::query()->exists();
        }

        return Room::query()
            ->where(static fn (Builder $query) => $query
                ->administeredBy($user->id)
                ->orWhere(static fn (Builder $room) => $room
                    ->when(!$createsAnywhere, static fn (Builder $q) => $q->requestableByUser($user->id))
                    ->when(!$alwaysDirect, static fn (Builder $q) => $q->where('everyone_can_book', true))))
            ->exists();
    }

    /**
     * The pickers of the event editor and which of the instance's optional
     * fields it shows, like the web dialog (EventSettings: status, admission).
     *
     * @return array<string, mixed>
     */
    public function eventEditorOptions(): array
    {
        return [
            'rooms' => Room::query()->orderBy('name')->get(['id', 'name'])
                ->map(static fn (Room $room): array => ['id' => $room->id, 'name' => $room->name])
                ->all(),
            'event_types' => EventType::query()->orderBy('name')->get()
                ->map(static fn (EventType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'abbreviation' => $type->abbreviation,
                    'hex_code' => $type->hex_code,
                    'individual_name' => (bool) $type->individual_name,
                ])
                ->all(),
            'status_enabled' => $this->eventSettings->enable_status,
            'admission_enabled' => $this->eventSettings->enable_admission,
            'event_statuses' => EventStatus::query()->orderBy('order')->get()
                ->map(static fn (EventStatus $status): array => [
                    'id' => $status->id,
                    'name' => $status->name,
                    'color' => $status->color,
                    'is_default' => (bool) $status->default,
                ])
                ->all(),
            'event_properties' => EventProperty::query()->orderBy('name')->get()
                ->map(static fn (EventProperty $property): array => [
                    'id' => $property->id,
                    'name' => $property->name,
                    'icon' => $property->icon,
                ])
                ->all(),
        ];
    }

    /**
     * Project files with short-lived signed download URLs, so the device can
     * open them without carrying the API token into a browser. Same rules as
     * the web document lists: visible tabs only, budget documents only for
     * people who would see them in the budget informations
     * (ProjectTabDocumentService). The URL carries the user id so the download
     * re-checks ProjectFilePolicy::view (AppProjectFileController).
     *
     * @param array<int, int> $scope
     * @return array<int, array<string, mixed>>
     */
    private function files(User $user, Project $project, array $scope, ?string $placementKey = null): array
    {
        return $project->project_files()
            ->tap(fn ($q) => $placementKey !== null && $scope !== []
                // Upload-Bereich der Dateiupload-Komponente: Standard über die Tab-Auswahl, sonst "Sichtbar in"
                ? $this->placements->constrainToPlacement(
                    $q,
                    $placementKey,
                    $this->visibility->restrictScopeToVisibleTabs($user, $scope)
                )
                : ($scope === []
                    ? $this->documents->constrainToVisibleDocumentTabs($q, $user)
                    : $this->constrainToVisibleScope($q, $user, $scope)))
            ->tap(fn ($q) => $this->documents->constrainToVisibleBudgetDocuments($q, $project, $user))
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ProjectFile $file): array => $this->mapFile($user, $file))
            ->all();
    }

    /**
     * @return array{id: int, name: string, created_at: string|null, url: string}
     */
    public function mapFile(User $user, ProjectFile $file): array
    {
        return [
            'id' => $file->id,
            'name' => $file->name,
            'created_at' => $file->created_at?->toIso8601String(),
            'url' => URL::temporarySignedRoute(
                'app.v1.files.download',
                now()->addMinutes(30),
                ['projectFile' => $file->id, 'user' => $user->id],
            ),
        ];
    }

    /**
     * The project's events grouped by start day (planned events excluded, like
     * the web calendar). Multi-day events appear once, on their start day.
     *
     * @return array<int, array<string, mixed>>
     */
    private function eventDays(User $user, Project $project): array
    {
        return $project->events()
            ->with(self::EVENT_RELATIONS)
            ->where('is_planning', false)
            ->orderBy('start_time')
            ->get()
            ->groupBy(static fn (Event $event): string => $event->start_time->format('Y-m-d'))
            ->map(fn ($events, string $date): array => [
                'date' => $date,
                'events' => $events
                    ->map(fn (Event $event): array => $this->mapEvent($user, $event))
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * The project's shifts grouped by day, with the staffing counter of the
     * web list view (workers vs. sum of qualification requirements).
     *
     * @return array<int, array<string, mixed>>
     */
    private function shiftDays(User $viewer, Project $project): array
    {
        return $project->shifts()
            ->with(self::SHIFT_RELATIONS)
            ->orderBy('start_date')
            ->orderBy('start')
            ->get()
            ->groupBy(static fn (Shift $shift): string => Carbon::parse($shift->start_date)->toDateString())
            ->map(fn ($shifts, string $date): array => [
                'date' => $date,
                'shifts' => $shifts
                    ->map(fn (Shift $shift): array => $this->mapShift($viewer, $shift))
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Checklist visibility mirrors ProjectTabChecklistService: public lists are
     * visible to everyone who sees the component (scoped to the component's tab
     * scope), private lists require involvement or project team membership.
     *
     * @param array<int, int> $scope
     * @return array<int, array<string, mixed>>
     */
    private function checklists(User $user, Project $project, array $scope): array
    {
        return $project->checklists()
            ->with(['users:id', 'tasks' => static fn ($q) => $q->orderBy('order'), 'tasks.task_users:id'])
            ->tap(fn ($q) => $this->constrainToVisibleScope($q, $user, $scope))
            ->get()
            ->filter(static function (Checklist $checklist) use ($user): bool {
                if (!$checklist->private) {
                    return true;
                }
                return $checklist->user_id === $user->id
                    || $checklist->users->contains('id', $user->id)
                    || $checklist->tasks->contains(
                        static fn (Task $task) => $task->task_users->contains('id', $user->id),
                    );
            })
            ->map(fn (Checklist $checklist): array => [
                'id' => $checklist->id,
                'name' => $checklist->name,
                'private' => (bool) $checklist->private,
                // ChecklistPolicy::update — adding and ticking tasks.
                'can_edit' => $user->can('update', $checklist),
                'tasks' => $checklist->tasks->map(fn (Task $task): array => $this->mapTask($task))->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * All project comments the user may see, newest first (both comment
     * components show the full project thread, like the web).
     *
     * @return array<int, array<string, mixed>>
     */
    private function comments(User $user, Project $project): array
    {
        return $project->comments()
            ->tap(fn ($q) => $this->visibility->constrainToVisibleTabs($q, $user))
            ->with('user:id,first_name,last_name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Comment $comment): array => $this->mapComment($comment))
            ->values()
            ->all();
    }

    /**
     * Like the web tab services: the component's tab scope without tabs the
     * user may not see; without a scope, content without a tab or from a
     * visible tab.
     *
     * @param array<int, int> $scope
     */
    private function constrainToVisibleScope(Builder|Relation $query, User $user, array $scope): void
    {
        if ($scope === []) {
            $this->visibility->constrainToVisibleTabs($query, $user);

            return;
        }

        $query->whereIn('tab_id', $this->visibility->restrictScopeToVisibleTabs($user, $scope));
    }
}
