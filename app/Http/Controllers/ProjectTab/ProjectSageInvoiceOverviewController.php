<?php

namespace App\Http\Controllers\ProjectTab;

use App\Http\Controllers\Controller;
use Artwork\Modules\Budget\Http\Middleware\EnsureUserCanAccessProjectBudget;
use Artwork\Modules\Budget\Services\SageCollectiveBookingService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectTabSageInvoiceOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectSageInvoiceOverviewController extends Controller
{
    public function __construct(
        private readonly ProjectTabSageInvoiceOverviewService $projectTabSageInvoiceOverviewService,
        private readonly SageCollectiveBookingService $sageCollectiveBookingService,
    ) {
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        return response()->json(
            $this->projectTabSageInvoiceOverviewService->buildPayload($project, $request->user())
        );
    }

    /**
     * Die ganze Sammelbuchung zu einer Sage-ID: Gesamtbetrag und alle Einzelbuchungen mit ihrer Zuordnung.
     * Nur mit Budgetzugriff auf das Projekt und Sage-Recht, und nur wenn eine der Einzelbuchungen zu
     * diesem Projekt gehört.
     */
    public function collectiveBooking(Request $request, Project $project, int $sageId): JsonResponse
    {
        $user = $request->user();
        $canViewGlobalSageData = $user->can(PermissionEnum::VIEW_GLOBAL_SAGE_DATA->value);

        abort_unless(
            EnsureUserCanAccessProjectBudget::canAccessProjectBudget($user, $project)
            && ($canViewGlobalSageData || $user->can(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value)),
            403
        );
        abort_unless(
            $this->sageCollectiveBookingService->belongsToProject($sageId, $project, $canViewGlobalSageData),
            404
        );

        return response()->json($this->sageCollectiveBookingService->overview($sageId, $project, $user));
    }
}
