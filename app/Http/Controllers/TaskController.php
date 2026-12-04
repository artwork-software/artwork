<?php

namespace App\Http\Controllers;

use Artwork\Modules\Change\Services\ChangeService;
use Artwork\Modules\Checklist\Events\ChecklistUpdated;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Checklist\Services\ChecklistService;
use Artwork\Modules\MoneySource\Services\MoneySourceTaskService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Services\ProjectTabService;
use Artwork\Modules\Scheduling\Services\SchedulingService;
use Artwork\Modules\Task\Http\Requests\FilterOwnTasksRequest;
use Artwork\Modules\Task\Http\Requests\StoreTaskRequest;
use Artwork\Modules\Task\Http\Requests\UpdateTaskOrderInChecklistRequest;
use Artwork\Modules\Task\Http\Requests\UpdateTaskRequest;
use Artwork\Modules\Task\Http\Resources\TaskIndexResource;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\Task\Services\TaskService;
use Illuminate\Auth\AuthManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Response;
use Inertia\ResponseFactory;
use Artwork\Modules\Shift\Support\SafeBroadcast;

class TaskController extends Controller
{
    public function __construct(
        private readonly ChangeService $changeService,
        private readonly SchedulingService $schedulingService,
        private readonly TaskService $taskService,
        private readonly ChecklistService $checklistService,
        private readonly AuthManager $authManager,
        private readonly MoneySourceTaskService $moneySourceTaskService,
    ) {
    }

    public function create(): Response|ResponseFactory
    {
        return inertia('Tasks/Create');
    }

    public function indexOwnTasks(
        ProjectTabService $projectTabService,
        FilterOwnTasksRequest $request
    ): Response|ResponseFactory {
        $userId = $this->authManager->id();
        $sort = $request->integer('filter');

        $checklistPayload = $this->checklistService->buildOwnTasksChecklistPayload($userId, $sort);

        $moneySourceTasks = $this->moneySourceTaskService->getMyMoneySourceTasks($userId, $sort);

        return inertia('Tasks/OwnTasksManagement', [
            'opened_checklists' => $checklistPayload['opened_checklists'],
            'checklist_templates' => $checklistPayload['checklist_templates'],
            'public_checklists' => $checklistPayload['public_checklists'],
            'private_checklists' => $checklistPayload['private_checklists'],
            'money_source_task' => $moneySourceTasks,
            'first_project_tasks_tab_id' => $projectTabService->getFirstProjectTabWithTypeIdOrFirstProjectTabId(
                ProjectTabComponentEnum::CHECKLIST
            ),
        ]);
    }

    public function store(
        StoreTaskRequest $request
    ): JsonResponse|RedirectResponse {
        /** @var Checklist $checklist */
        $checklist = $this->checklistService->getById($request->integer('checklist_id'));
        $this->authorize('update', $checklist);

        $this->taskService->createTaskByRequest(
            $checklist,
            $request->string('name'),
            $this->authManager->id(),
            $request->string('description'),
            $request->string('deadlineDate'),
            $request->collect('users')->toArray(),
        );

        if ($checklist->belongsInProjectHistory()) {
            $this->changeService->saveFromBuilder(
                $this->changeService
                    ->createBuilder()
                    ->setModelClass(Project::class)
                    ->setModelId($checklist->project_id)
                    ->setTranslationKey('Task added to')
                    ->setTranslationKeyPlaceholderValues([
                        $request->name,
                        $checklist->name
                    ])
            );
        }
        if ($checklist->hasProject()) {
            SafeBroadcast::send(new ChecklistUpdated($checklist->project_id), true);
        }

        $this->createNotificationForAllChecklistUser($checklist);

        return Redirect::back();
    }

    private function createNotificationForAllChecklistUser(Checklist $checklist): void
    {
        $uniqueTaskUsers = [];
        if ($checklist->user_id === null) {
            $checklistUsers = $checklist->users()->get();
            foreach ($checklistUsers as $checklistUser) {
                $uniqueTaskUsers[$checklistUser->id] = $checklistUser->id;
            }
            foreach ($uniqueTaskUsers as $uniqueTaskUser) {
                $this->schedulingService->create($uniqueTaskUser, 'TASK_ADDED', 'TASKS', $checklist->id);
            }
        } else {
            $this->schedulingService->create(Auth::id(), 'TASK_ADDED', 'TASKS', $checklist->id);
        }
    }


    public function edit(Task $task): Response|ResponseFactory
    {
        $this->authorize('view', $task->checklist);

        return inertia('Tasks/Edit', [
            'task' => new TaskIndexResource($task),
        ]);
    }

    public function update(UpdateTaskRequest $request, Task $task): RedirectResponse
    {
        $this->authorize('manage', $task->checklist);

        $this->taskService->updateByRequest(
            $task,
            $request->collect()
        );

        if ($checklist = $task->checklist()->first()) {
            if ($checklist->belongsInProjectHistory()) {
                $this->changeService->saveFromBuilder(
                    $this->changeService
                        ->createBuilder()
                        ->setModelClass(Project::class)
                        ->setModelId($checklist->project_id)
                        ->setTranslationKey('Task modified in')
                        ->setTranslationKeyPlaceholderValues([
                            $task->name,
                            $checklist->name
                        ])
                );
            }
            if ($checklist->hasProject()) {
                SafeBroadcast::send(new ChecklistUpdated($checklist->project_id), true);
            }

            $this->createNotificationUpdateTask($task);
        }

        return Redirect::back();
    }

    private function createNotificationUpdateTask(Task $task): void
    {
        $taskUser = $task->checklist()->first()->user_id;
        $users = $task->task_users()->get();
        $uniqueTaskUsers = [];
        if ($taskUser === null) {
            foreach ($users as $user) {
                $uniqueTaskUsers[$user->id] = $user->id;
            }
            foreach ($uniqueTaskUsers as $uniqueTaskUser) {
                $this->schedulingService->create($uniqueTaskUser, 'TASK_CHANGES', 'TASKS', $task->id);
            }
        } else {
            $this->schedulingService->create($taskUser, 'TASK_CHANGES', 'TASKS', $task->id);
        }
    }

    public function updateOrder(UpdateTaskOrderInChecklistRequest $request): RedirectResponse
    {
        $tasks = Task::with('checklist')->whereIn('id', $request->collect('checklistTasks')->pluck('id'))->get();
        foreach ($tasks as $task) {
            $this->authorize('manage', $task->checklist);
        }

        $this->taskService->reorderTasks(
            $request->collect('checklistTasks')
        );

        return Redirect::back();
    }

    public function destroy(Task $task): RedirectResponse
    {
        $this->authorize('manage', $task->checklist);

        /** @var Checklist $checklist */
        $checklist = $task->checklist()->first();

        if ($checklist && $checklist->belongsInProjectHistory()) {
            $this->changeService->saveFromBuilder(
                $this->changeService
                    ->createBuilder()
                    ->setModelClass(Project::class)
                    ->setModelId($checklist->project_id)
                    ->setTranslationKey('Task deleted from')
                    ->setTranslationKeyPlaceholderValues([
                        $task->name,
                        $checklist->name
                    ])
            );
        }
        if ($checklist && $checklist->hasProject()) {
            SafeBroadcast::send(new ChecklistUpdated($checklist->project_id), true);
        }

        $task->forceDelete();

        return Redirect::back();
    }

    public function updateDoneStatus(Task $task): RedirectResponse
    {
        $this->authorize('update', $task->checklist);

        $this->taskService->doneOrUndoneTask(
            $task,
            $this->authManager->id()
        );

        $checklist = $task->checklist()->first();
        if ($checklist && $checklist->hasProject()) {
            SafeBroadcast::send(new ChecklistUpdated($checklist->project_id), true);
        }

        return Redirect::back();
    }

    public function changeTaskChecklist(Checklist $checklist, Task $task): void
    {
        $this->authorize('manage', $task->checklist);
        $this->authorize('manage', $checklist);

        $oldChecklist = $task->checklist()->first();
        $task->update([
            'checklist_id' => $checklist->id
        ]);

        // Broadcast for old checklist's project
        if ($oldChecklist && $oldChecklist->hasProject()) {
            SafeBroadcast::send(new ChecklistUpdated($oldChecklist->project_id), true);
        }

        // Broadcast for new checklist's project
        if ($checklist->hasProject()) {
            SafeBroadcast::send(new ChecklistUpdated($checklist->project_id), true);
        }
    }
}
