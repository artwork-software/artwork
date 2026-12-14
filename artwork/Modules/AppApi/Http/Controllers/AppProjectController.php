<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppProjectPickerRequest;
use Artwork\Modules\AppApi\Http\Requests\AppProjectsRequest;
use Artwork\Modules\AppApi\Services\AppProjectListService;
use Artwork\Modules\AppApi\Services\AppProjectService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectTab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppProjectController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly AppProjectService $projectService,
        private readonly AppProjectListService $projectListService,
    ) {
    }

    public function index(AppProjectsRequest $request): JsonResponse
    {
        return response()->json($this->projectListService->projectPage(
            $request->user(),
            $request->boolean('mine'),
            trim((string) $request->validated('q', '')),
            self::PER_PAGE,
        ));
    }

    /**
     * Projects to move a date or shift to, or to create a date in from the calendar.
     */
    public function picker(AppProjectPickerRequest $request): JsonResponse
    {
        return response()->json(
            $this->projectListService->picker($request->user(), (string) $request->validated('q', '')),
        );
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json([
            'project' => $this->projectService->getProject($request->user(), $project),
        ]);
    }

    public function showTab(Request $request, Project $project, ProjectTab $projectTab): JsonResponse
    {
        $this->authorize('view', $project);
        abort_unless(
            $projectTab->visibleForUser($request->user()),
            403,
            'You are not allowed to view this tab.',
        );

        return response()->json(
            $this->projectService->getTabComponents($request->user(), $project, $projectTab),
        );
    }
}
