<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppStoreChecklistRequest;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Checklist\Services\ChecklistService;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectComponentVisibilityService;
use Artwork\Modules\Project\Services\ProjectTabService;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The checklists behind the to-do page, like "Meine Aufgaben" in the web. */
class AppChecklistController extends Controller
{
    public function __construct(
        private readonly ChecklistService $checklistService,
        private readonly ProjectTabService $projectTabService,
        private readonly ProjectComponentVisibilityService $visibilityService,
    ) {
    }

    /** The user's checklists that take new tasks: private ones first, then by project. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $checklists = $this->checklistService->ownTasksChecklists($user->id)
            ->filter(static fn (Checklist $checklist): bool => Gate::forUser($user)->allows('update', $checklist))
            ->sortBy([
                static fn (Checklist $a, Checklist $b): int => $b->private <=> $a->private,
                static fn (Checklist $a, Checklist $b): int => strnatcasecmp(
                    $a->project?->name ?? '',
                    $b->project?->name ?? ''
                ),
                static fn (Checklist $a, Checklist $b): int => strnatcasecmp($a->name, $b->name),
            ])
            ->map($this->mapChecklist(...))
            ->values();

        return response()->json(['checklists' => $checklists]);
    }

    /** A new empty checklist; a project's lands on the first tab with to-do lists, as in the web. */
    public function store(AppStoreChecklistRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $project = $request->validated('project_id') === null
            ? null
            : Project::findOrFail($request->validated('project_id'));

        $tabId = null;
        if ($project !== null) {
            $this->authorize('createProperties', $project);
            // The tab it was created in, else where the web's "Meine Aufgaben" puts it
            $field = $request->filled('tab_id') ? 'tab_id' : 'project_id';
            $tabId = $request->filled('tab_id')
                ? $request->integer('tab_id')
                : $this->projectTabService->getFirstProjectTabWithTypeIdOrFirstProjectTabId(
                    ProjectTabComponentEnum::CHECKLIST
                );
            if (!$this->visibilityService->canSeeTab($user, $tabId)) {
                throw ValidationException::withMessages([
                    $field => __('You do not have permission to access this project tab.'),
                ]);
            }
        }

        $checklist = $this->checklistService->createForUser(
            $request->validated('name'),
            $project?->id,
            $tabId,
            $request->boolean('private'),
            $user,
        );
        $this->checklistService->announceInProject($checklist);

        return response()->json(['checklist' => $this->mapChecklist($checklist->load('project'))], 201);
    }

    /**
     * @return array{id: int, name: string, private: bool, project: array{id: int, name: string}|null}
     */
    private function mapChecklist(Checklist $checklist): array
    {
        return [
            'id' => $checklist->id,
            'name' => $checklist->name,
            'private' => $checklist->private,
            'project' => $checklist->project === null
                ? null
                : ['id' => $checklist->project->id, 'name' => $checklist->project->name],
        ];
    }
}
