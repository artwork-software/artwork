<?php

namespace Artwork\Modules\Scheduling\Services;

use Artwork\Core\Carbon\Service\CarbonService;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Services\ProjectTabService;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Scheduling\Models\Scheduling;
use Artwork\Modules\Scheduling\Repositories\SchedulingRepository;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

class SchedulingService
{
    public function __construct(
        private readonly SchedulingRepository $schedulingRepository,
        private readonly LoggerInterface $logger,
        private readonly CarbonService $carbonService,
    ) {
    }

    /**
     * Collects a public change of the project for everyone in its team (sent later as one notification).
     */
    public function schedulePublicChangesForTeam(Project $project): void
    {
        foreach ($project->users()->get() as $member) {
            $this->create($member->id, 'PUBLIC_CHANGES', 'PROJECTS', $project->id);
        }
    }

    public function create(
        int $userId,
        string $type,
        string $model,
        int $modelId,
        ?int $createdById = null
    ): bool {
        $createdById = $createdById ?? Auth::id();

        /** @var Scheduling $scheduling */
        $scheduling = $this->schedulingRepository->getByUserIdAndTypeAndModelAndModelId(
            $userId,
            $type,
            $model,
            $modelId
        );

        if ($scheduling instanceof Scheduling) {
            $scheduling->increment('count');
            // Urheber nur behalten, solange alle gesammelten Änderungen von derselben Person stammen.
            // Sonst gälte die zuletzt handelnde Person als Urheberin und bekäme die Änderungen der
            // anderen nicht gemeldet (keine Selbstbenachrichtigung) – gemischt = null = zustellen.
            $previousCreatorId = $scheduling->created_by_id === null ? null : (int) $scheduling->created_by_id;
            if ($previousCreatorId !== $createdById) {
                $scheduling->update(['created_by_id' => null]);
            }
            return true;
        }

        $this->schedulingRepository->save(
            new Scheduling(
                [
                    'user_id' => $userId,
                    'count' => 1,
                    'type' => $type,
                    'model' => $model,
                    'model_id' => $modelId,
                    'created_by_id' => $createdById,
                ]
            )
        );

        return true;
    }

    //@todo: fix phpcs error - refactor function because nesting level and complexity is too high
    //phpcs:ignore Generic.Metrics.NestingLevel.TooHigh, Generic.Metrics.CyclomaticComplexity.MaxExceeded
    public function sendNotification(
        NotificationService $notificationService,
        ProjectTabService $projectTabService
    ): void {
        $this->logger->debug('Send notifications: ' . $this->carbonService->getNow()->format('Y-m-d H:i:s'));

        $schedulingsToNotify = $this->schedulingRepository->getAllWhereUpdatedAtLowerOrEqualThan(
            $this->carbonService->getNow()->addMinutes(30)->setTimezone(config('app.timezone'))
        );

        // Aggregate TASK_ADDED schedulings per user before processing
        $taskAddedByUser = [];
        $otherSchedulings = [];
        foreach ($schedulingsToNotify as $scheduling) {
            if ($scheduling->type === 'TASK_ADDED') {
                $taskAddedByUser[$scheduling->user_id][] = $scheduling;
            } else {
                $otherSchedulings[] = $scheduling;
            }
        }

        // Process aggregated TASK_ADDED notifications
        foreach ($taskAddedByUser as $userId => $userSchedulings) {
            try {
                // eine Service-Instanz für den ganzen Lauf: ohne Reset erbten Folgemeldungen Beschreibung,
                // Buttons, Termin-/Aufgaben-IDs und Verlauf der vorherigen (auch anderer Empfänger*innen)
                $notificationService->clearNotificationData();
                $user = User::query()->find($userId);
                if (!$user instanceof User) {
                    $this->logger->error('User with id: ' . $userId . ' not found.');
                    foreach ($userSchedulings as $scheduling) {
                        $scheduling->delete();
                    }
                    continue;
                }

                $totalCount = 0;
                $checklistNames = [];
                $projectLinks = [];
                foreach ($userSchedulings as $scheduling) {
                    $totalCount += $scheduling->count;
                    $checklist = Checklist::query()->find($scheduling->model_id);
                    if ($checklist instanceof Checklist) {
                        $checklistNames[] = $checklist->name;
                        if ($checklist->project_id) {
                            $project = $checklist->project;
                            if ($project && !isset($projectLinks[$project->id])) {
                                $projectLinks[$project->id] = [
                                    'name' => $project->name,
                                    'id' => $project->id,
                                ];
                            }
                        }
                    }
                }

                $checklistsString = !empty($checklistNames)
                    ? implode(', ', array_unique($checklistNames))
                    : '';

                $notificationTitle = __(
                    'notification.scheduling.new_tasks',
                    ['count' => $totalCount, 'checklists' => $checklistsString],
                    $user->language
                );

                // Build description with project links and timestamp
                $notificationDescription = [];
                $descIndex = 0;
                $now = Carbon::now();
                $notificationDescription[$descIndex++] = [
                    'type' => 'string',
                    'title' => $now->translatedFormat('d.m.Y H:i'),
                    'href' => null,
                ];
                foreach ($projectLinks as $projectData) {
                    $notificationDescription[$descIndex++] = [
                        'type' => 'link',
                        'title' => $projectData['name'],
                        'href' => route(
                            'projects.tab',
                            [
                                $projectData['id'],
                                $projectTabService->getFirstProjectTabWithTypeIdOrFirstProjectTabId(
                                    ProjectTabComponentEnum::CHECKLIST
                                ),
                            ]
                        ),
                    ];
                }

                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'success',
                    'message' => $notificationTitle
                ];
                // Urheber nur, wenn alle gesammelten Aufgaben von derselben Person stammen – sonst würde
                // die Meldung unterdrückt, sobald die erste davon von der Empfängerin selbst kommt
                $creatorIds = collect($userSchedulings)->pluck('created_by_id')->unique();
                $creatorId = $creatorIds->count() === 1 ? $creatorIds->first() : null;
                $creator = $creatorId ? User::find($creatorId) : null;

                $notificationService->setTitle($notificationTitle);
                $notificationService->setIcon('green');
                $notificationService->setPriority(3);
                $notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_NEW_TASK);
                $notificationService->setBroadcastMessage($broadcastMessage);
                $notificationService->setDescription($notificationDescription);
                $notificationService->setCreatedBy($creator?->withoutRelations());

                // Set projectId and show_project button only when projects exist
                $firstProjectId = array_key_first($projectLinks);
                if ($firstProjectId !== null) {
                    $notificationService->setProjectId($firstProjectId);
                    $notificationService->setButtons(['show_project']);
                } else {
                    $notificationService->setButtons([]);
                }

                $notificationService->setNotificationTo($user);
                $notificationService->createNotification();

                foreach ($userSchedulings as $scheduling) {
                    $scheduling->delete();
                }
            } catch (\Throwable $e) {
                $this->logger->error('Error sending TASK_ADDED notification for user ' . $userId, [
                    'message' => $e->getMessage(),
                    'exception' => $e,
                ]);
            }
        }

        foreach ($otherSchedulings as $schedulings) {
            try {
                // eine Service-Instanz für den ganzen Lauf: ohne Reset erbten Folgemeldungen Beschreibung,
                // Buttons, Termin-/Aufgaben-IDs und Verlauf der vorherigen (auch anderer Empfänger*innen)
                $notificationService->clearNotificationData();
                $user = User::query()->find($schedulings->user_id);
                if (!$user instanceof User) {
                    $this->logger->error('User with id: ' . $schedulings->user_id . ' not found.');
                    // Remove invalid scheduling to avoid repeated failures
                    $schedulings->delete();
                    continue;
                }

                $this->logger->debug('Attempt to send scheduling type: ' . $schedulings->type);

                // Load creator from scheduling for correct created_by in notification
                $schedulingCreatorId = $schedulings->created_by_id;
                $schedulingCreator = $schedulingCreatorId ? User::find($schedulingCreatorId) : null;
                $notificationService->setCreatedBy($schedulingCreator?->withoutRelations());

                switch ($schedulings->type) {
                    case 'PROJECT_CHANGES':
                        $project = Project::query()->find($schedulings->model_id);
                        if (!$project instanceof Project) {
                            $this->logger->error('Project with id: ' . $schedulings->model_id . ' not found.');
                            break;
                        }
                        $notificationTitle = __(
                            'notification.scheduling.changes_project',
                            ['project' => $project?->name ?? 'Project name not found'],
                            $user->language
                        );
                        $broadcastMessage = [
                            'id' => Str::uuid()->toString(),
                            'type' => 'success',
                            'message' => $notificationTitle
                        ];
                        $notificationService->setTitle($notificationTitle);
                        $notificationService->setIcon('green');
                        $notificationService->setPriority(3);
                        $notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_PROJECT);
                        $notificationService->setBroadcastMessage($broadcastMessage);
                        $notificationService->setShowHistory(true);
                        $notificationService->setHistoryType('project');
                        $notificationService->setModelId($project->id);
                        $notificationService->setProjectId($project->id);
                        $notificationService->setNotificationTo($user);
                        $notificationService->createNotification();
                        break;
                    case 'TASK_CHANGES':
                        $task = Task::query()->find($schedulings->model_id);
                        if (!$task instanceof Task) {
                            $this->logger->error('Task with id: ' . $schedulings->model_id . ' not found.');
                            break;
                        }
                        $notificationTitle = __(
                            'notification.scheduling.changes_task',
                            ['task' => $task?->name],
                            $user->language
                        );
                        $broadcastMessage = [
                            'id' => Str::uuid()->toString(),
                            'type' => 'success',
                            'message' => $notificationTitle
                        ];
                        $notificationService->setTitle($notificationTitle);
                        $notificationService->setIcon('blue');
                        $notificationService->setPriority(1);
                        $notificationService
                        ->setNotificationConstEnum(NotificationEnum::NOTIFICATION_TASK_CHANGED);
                        $notificationService->setBroadcastMessage($broadcastMessage);
                        $notificationService->setTaskId($task->id);
                        $notificationService->setButtons(['showInTasks']);
                        $notificationService->setNotificationTo($user);
                        $notificationService->createNotification();
                        break;
                    case 'ROOM_CHANGES':
                        $room = Room::query()->find($schedulings->model_id);
                        if (!$room instanceof Room) {
                            $this->logger->error('Room with id: ' . $schedulings->model_id . ' not found.');
                            break;
                        }
                        $notificationTitle = __(
                            'notification.scheduling.changes_room',
                            ['room' => $room?->name],
                            $user->language
                        );
                        $broadcastMessage = [
                            'id' => Str::uuid()->toString(),
                            'type' => 'success',
                            'message' => $notificationTitle
                        ];
                        $notificationService->setTitle($notificationTitle);
                        $notificationService->setIcon('green');
                        $notificationService->setPriority(3);
                        $notificationService
                        ->setNotificationConstEnum(NotificationEnum::NOTIFICATION_ROOM_CHANGED);
                        $notificationService->setBroadcastMessage($broadcastMessage);
                        $notificationService->setRoomId($room->id);
                        $notificationService->setNotificationTo($user);
                        $notificationService->createNotification();
                        break;
                    case 'EVENT_CHANGES':
                        $event = Event::query()->find($schedulings->model_id);
                        if (!$event instanceof Event) {
                            $this->logger->error('Event with id: ' . $schedulings->model_id . ' not found.');
                            break;
                        }
                        $notificationTitle = __(
                            'notification.scheduling.changes_event',
                            [],
                            $user->language
                        );
                        $broadcastMessage = [
                            'id' => Str::uuid()->toString(),
                            'type' => 'success',
                            'message' => $notificationTitle
                        ];
                        $room = $event->room()->first();

                        $notificationDescription = [
                        1 => [
                            'type' => 'link',
                            'title' => $room ? $room->name : '',
                            'href' => $room ? route('rooms.show', $room->id) : null
                        ],
                        2 => [
                            'type' => 'string',
                            'title' => (($event->event_type()->first()?->name) ?? '') . ', ' . $event->eventName,
                            'href' => null
                        ],
                        3 => [
                            'type' => 'link',
                            'title' => $event->project()->first() ? $event->project()->first()->name : '',
                            'href' => $event->project()->first() ?
                                route(
                                    'projects.tab',
                                    [
                                        $event->project->id,
                                        $projectTabService->getFirstProjectTabWithTypeIdOrFirstProjectTabId(
                                            ProjectTabComponentEnum::CALENDAR
                                        )
                                    ]
                                ) :
                                null
                        ],
                        4 => [
                            'type' => 'string',
                            'title' => Carbon::parse($event->start_time)->translatedFormat('d.m.Y H:i') . ' - ' .
                                Carbon::parse($event->end_time)->translatedFormat('d.m.Y H:i'),
                            'href' => null
                        ]
                        ];
                        $notificationService->setTitle($notificationTitle);
                        $notificationService->setIcon('green');
                        $notificationService->setPriority(3);
                        $notificationService
                        ->setNotificationConstEnum(NotificationEnum::NOTIFICATION_EVENT_CHANGED);
                        $notificationService->setBroadcastMessage($broadcastMessage);
                        $notificationService->setShowHistory(true);
                        $notificationService->setHistoryType('event');
                        $notificationService->setModelId($event->id);
                        $notificationService->setDescription($notificationDescription);
                        $notificationService->setEventId($event->id);
                        $notificationService->setNotificationTo($user);
                        $notificationService->createNotification();
                        break;
                    case 'PUBLIC_CHANGES':
                        $project = Project::query()->find($schedulings->model_id);
                        if (!$project instanceof Project) {
                            $this->logger->error('Project with id: ' . $schedulings->model_id . ' not found.');
                            break;
                        }
                        $notificationTitle = __(
                            'notification.scheduling.public_changes_project',
                            ['project' => $project?->name],
                            $user->language
                        );
                        $broadcastMessage = [
                            'id' => Str::uuid()->toString(),
                            'type' => 'success',
                            'message' => $notificationTitle
                        ];
                        $notificationService->setTitle($notificationTitle);
                        $notificationService->setIcon('green');
                        $notificationService->setPriority(3);
                        $notificationService
                        ->setNotificationConstEnum(NotificationEnum::NOTIFICATION_PUBLIC_RELEVANT);
                        $notificationService->setBroadcastMessage($broadcastMessage);
                        $notificationService->setProjectId($project->id);
                        $notificationService->setShowHistory(true);
                        $notificationService->setHistoryType('project');
                        $notificationService->setModelId($project->id);
                        $notificationService->setNotificationTo($user);
                        $notificationService->createNotification();
                        break;
                    case 'VACATION_CHANGES':
                        $user = User::query()->find($schedulings->model_id);
                        if (!$user instanceof User) {
                            $this->logger->error('User with id: ' . $schedulings->model_id . ' not found.');
                            break;
                        }
                        $notificationService->setIcon('green');
                        $notificationService->setPriority(3);
                        $notificationService
                        ->setNotificationConstEnum(NotificationEnum::NOTIFICATION_SHIFT_AVAILABLE);
                        $notificationService->setShowHistory(true);
                        $notificationService->setHistoryType('vacations');
                        $notificationService->setModelId($user->id);
                        // Die Person selbst und die Planer*innen der Gewerke, in denen sie arbeitet
                        // (vorher: crafts() = Gewerke, die SIE plant, und deren Arbeitskräfte – also
                        // Kolleg*innen statt Planer*innen, ohne Duplikat-Schutz)
                        $recipients = collect([$user]);
                        foreach ($user->assignedCrafts()->with('craftShiftPlaner')->get() as $craft) {
                            $recipients = $recipients->merge($craft->craftShiftPlaner);
                        }
                        /** @var User $recipient */
                        foreach ($recipients->unique('id') as $recipient) {
                            $notificationTitle = __(
                                'notification.scheduling.changes_vacation',
                                [],
                                $recipient->language
                            );
                            $notificationService->setTitle($notificationTitle);
                            $notificationService->setBroadcastMessage([
                                'id' => Str::uuid()->toString(),
                                'type' => 'success',
                                'message' => $notificationTitle
                            ]);
                            $notificationService->setNotificationTo($recipient);
                            $notificationService->createNotification();
                        }
                        break;
                }
                $schedulings->delete();
                $this->logger->debug(
                    sprintf(
                        'Successfully deleted scheduling model with id: %d after createNotification().',
                        $schedulings->id
                    )
                );
            } catch (\Throwable $e) {
                // Log the error and continue with next scheduling item to avoid failing the whole command
                $this->logger->error('Failed to process scheduling item', [
                    'scheduling_id' => $schedulings->id ?? null,
                    'type' => $schedulings->type ?? null,
                    'user_id' => $schedulings->user_id ?? null,
                    'model' => $schedulings->model ?? null,
                    'model_id' => $schedulings->model_id ?? null,
                    'message' => $e->getMessage(),
                    'exception' => $e,
                ]);

                // Do not delete the scheduling on failure to allow retry in next run
                // Optionally, one could implement a retry counter to prevent infinite retries
                continue;
            }
        }
        $this->logger->debug(__CLASS__ . ' done.');
    }
}
