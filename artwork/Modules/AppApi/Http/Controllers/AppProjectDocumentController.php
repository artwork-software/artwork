<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppStoreProjectFileRequest;
use Artwork\Modules\AppApi\Services\AppSystemComponentService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Services\ProjectFileUploadService;
use Illuminate\Http\JsonResponse;

class AppProjectDocumentController extends Controller
{
    public function __construct(
        private readonly ProjectFileUploadService $uploadService,
        private readonly AppSystemComponentService $systemComponentService,
    ) {
    }

    /**
     * Uploads a document like the web's document components (ProjectFileController::store): the same
     * right (ProjectFilePolicy::create, with sight of the tab), file settings and upload-area limits.
     * The uploader gets access to the file; nobody else is added.
     */
    public function store(AppStoreProjectFileRequest $request, Project $project): JsonResponse
    {
        $tabId = $request->filled('tab_id') ? $request->integer('tab_id') : null;
        $this->authorize('create', [ProjectFile::class, $project, $tabId]);
        $projectFile = $this->uploadService->store(
            $request->user(),
            $project,
            $request->uploadedFile('file'),
            $tabId,
            $request->validated('placement_key'),
        );

        return response()->json(
            ['file' => $this->systemComponentService->mapFile($request->user(), $projectFile)],
            201,
        );
    }
}
