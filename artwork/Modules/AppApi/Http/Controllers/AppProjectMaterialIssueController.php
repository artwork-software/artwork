<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppStoreExternalIssueRequest;
use Artwork\Modules\AppApi\Http\Requests\AppStoreInternalIssueRequest;
use Artwork\Modules\AppApi\Http\Requests\AppUpdateExternalIssueRequest;
use Artwork\Modules\AppApi\Http\Requests\AppUpdateInternalIssueRequest;
use Artwork\Modules\AppApi\Services\AppMaterialIssueService;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\ExternalIssue\Services\ExternalIssueService;
use Artwork\Modules\InternalIssue\Models\InternalIssue;
use Artwork\Modules\InternalIssue\Services\InternalIssueService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What the web's "Materialausgaben" tab offers on a project's material issues — create, edit and delete
 * internal and external issues, close special items, confirm or decline a return — with the web's
 * requests, MaterialIssuePolicy and the issue services (activity log, overbooking notices). Files and
 * print stay in the web.
 */
class AppProjectMaterialIssueController extends Controller
{
    private const PICKER_LIMIT = 30;

    public function __construct(
        private readonly AppMaterialIssueService $materialIssues,
        private readonly InternalIssueService $internalIssueService,
        private readonly ExternalIssueService $externalIssueService,
    ) {
    }

    public function storeInternal(AppStoreInternalIssueRequest $request, Project $project): JsonResponse
    {
        $issue = $this->internalIssueService->store($request->validated());

        return $this->internalResponse($request, $issue, 201);
    }

    public function updateInternal(
        AppUpdateInternalIssueRequest $request,
        Project $project,
        InternalIssue $internalIssue,
    ): JsonResponse {
        $issue = $this->internalIssueService->update($internalIssue, $request->validated());

        return $this->internalResponse($request, $issue);
    }

    public function destroyInternal(Project $project, InternalIssue $internalIssue): Response
    {
        $this->authorize('delete', $internalIssue);
        $this->internalIssueService->delete($internalIssue);

        return response()->noContent();
    }

    public function closeInternalSpecialItems(
        Request $request,
        Project $project,
        InternalIssue $internalIssue,
    ): JsonResponse {
        $this->authorize('update', $internalIssue);

        return $this->internalResponse($request, $this->internalIssueService->markSpecialItemsDone($internalIssue));
    }

    public function storeExternal(AppStoreExternalIssueRequest $request, Project $project): JsonResponse
    {
        $issue = $this->externalIssueService->store($request->validated());

        return $this->externalResponse($request, $issue, 201);
    }

    public function updateExternal(
        AppUpdateExternalIssueRequest $request,
        Project $project,
        ExternalIssue $externalIssue,
    ): JsonResponse {
        $issue = $this->externalIssueService->update($externalIssue, $request->validated(), [], true);

        return $this->externalResponse($request, $issue);
    }

    public function destroyExternal(Project $project, ExternalIssue $externalIssue): Response
    {
        $this->authorize('delete', $externalIssue);
        $this->externalIssueService->delete($externalIssue);

        return response()->noContent();
    }

    public function closeExternalSpecialItems(
        Request $request,
        Project $project,
        ExternalIssue $externalIssue,
    ): JsonResponse {
        $this->authorize('update', $externalIssue);

        return $this->externalResponse($request, $this->externalIssueService->markSpecialItemsDone($externalIssue));
    }

    /** Confirms the return like the web (ExternalIssueController::returnExternal). */
    public function confirmReturn(Request $request, Project $project, ExternalIssue $externalIssue): JsonResponse
    {
        $this->authorize('handleReturn', $externalIssue);
        $validated = $request->validate(['return_remarks' => ['nullable', 'string']]);

        $issue = $this->externalIssueService->confirmReturn(
            $externalIssue,
            $validated['return_remarks'] ?? null,
            $request->exists('return_remarks'),
        );

        return $this->externalResponse($request, $issue);
    }

    public function declineReturn(Request $request, Project $project, ExternalIssue $externalIssue): JsonResponse
    {
        $this->authorize('handleReturn', $externalIssue);

        return $this->externalResponse($request, $this->externalIssueService->declineReturn($externalIssue));
    }

    /**
     * People for the responsible, issued-by and received-by fields: the web's user search offers every
     * user; here to whoever may create issues in the project.
     */
    public function people(Request $request, Project $project): JsonResponse
    {
        $this->authorize('create', [InternalIssue::class, $project->id]);

        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        $query = User::query()->active()->excludeDeletedPlaceholder();
        $search = trim((string) ($validated['q'] ?? ''));
        if ($search !== '') {
            $query->where(static function ($builder) use ($search): void {
                $builder->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%");
            });
        }

        $total = (clone $query)->count();
        $users = $query->orderBy('last_name')->limit(self::PICKER_LIMIT)->get(['id', 'first_name', 'last_name']);

        return response()->json([
            'users' => $users
                ->map(static fn (User $user): array => ['id' => $user->id, 'name' => $user->full_name])
                ->all(),
            'has_more' => $total > self::PICKER_LIMIT,
        ]);
    }

    private function internalResponse(Request $request, InternalIssue $issue, int $status = 200): JsonResponse
    {
        return response()->json(['issue' => $this->materialIssues->internalPayload($request->user(), $issue)], $status);
    }

    private function externalResponse(Request $request, ExternalIssue $issue, int $status = 200): JsonResponse
    {
        return response()->json(['issue' => $this->materialIssues->externalPayload($request->user(), $issue)], $status);
    }
}
