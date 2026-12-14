<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppStoreTaskRequest;
use Artwork\Modules\AppApi\Services\AppDashboardService;
use Artwork\Modules\AppApi\Services\AppSystemComponentService;
use Artwork\Modules\Checklist\Events\ChecklistUpdated;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\Task\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Artwork\Modules\Shift\Support\SafeBroadcast;

class AppProjectTaskController extends Controller
{
    public function __construct(
        private readonly AppSystemComponentService $systemComponentService,
        private readonly TaskService $taskService,
        private readonly AppDashboardService $dashboardService,
    ) {
    }

    /** All of the user's open tasks: the dashboard's rows without its limit of five. */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['tasks' => $this->dashboardService->openTasks($request->user())]);
    }

    public function store(AppStoreTaskRequest $request, Project $project, Checklist $checklist): JsonResponse
    {
        $this->authorize('view', $project);

        return $this->createTask($request, $checklist);
    }

    /** A task on any checklist the user may edit, e.g. a private one from the to-do page. */
    public function storeOwn(AppStoreTaskRequest $request, Checklist $checklist): JsonResponse
    {
        return $this->createTask($request, $checklist);
    }

    /** The new task is assigned to its creator (as in the web), so it lands on their to-do page. */
    private function createTask(AppStoreTaskRequest $request, Checklist $checklist): JsonResponse
    {
        $this->authorize('update', $checklist);

        $task = $this->taskService->createTaskByRequest(
            $checklist,
            $request->validated('name'),
            $request->user()->id,
            null,
            $request->validated('deadline'),
            [],
        );

        if ($checklist->project_id !== null) {
            SafeBroadcast::send(new ChecklistUpdated($checklist->project_id), true);
        }

        return response()->json(['task' => $this->systemComponentService->mapTask($task)], 201);
    }

    public function toggleDone(Request $request, Project $project, Task $task): JsonResponse
    {
        // Tasks hang off checklists, so the route cannot scope them through the project.
        abort_unless($task->checklist?->project_id === $project->id, 404);
        $this->authorize('view', $project);

        return $this->toggle($request, $task);
    }

    /** Any task the user may tick, e.g. from the dashboard, also on a personal checklist. */
    public function toggleOwnDone(Request $request, Task $task): JsonResponse
    {
        return $this->toggle($request, $task);
    }

    /** Ticks a task or opens it again; the right to do so is the checklist's, like in the web. */
    private function toggle(Request $request, Task $task): JsonResponse
    {
        $checklist = $task->checklist;
        abort_if($checklist === null, 404);
        $this->authorize('update', $checklist);

        $task = $this->taskService->doneOrUndoneTask($task, $request->user()->id);

        if ($checklist->project_id !== null) {
            SafeBroadcast::send(new ChecklistUpdated($checklist->project_id), true);
        }

        return response()->json(['task' => $this->systemComponentService->mapTask($task)]);
    }
}
