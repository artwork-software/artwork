<?php

namespace App\Http\Controllers;

use Artwork\Modules\Budget\Http\Middleware\EnsureUserCanAccessProjectBudget;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Services\SageNotAssignedDataService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class SageNotAssignedDataController extends Controller
{
    public function __construct(private readonly SageNotAssignedDataService $sageNotAssignedDataService)
    {
        $this->authorizeResource(SageNotAssignedData::class, 'sageNotAssignedData');
    }

    public function destroy(SageNotAssignedData $sageNotAssignedData): RedirectResponse
    {
        $this->sageNotAssignedDataService->delete($sageNotAssignedData);

        return Redirect::back();
    }

    /**
     * @throws AuthorizationException
     */
    public function getTrashed(Request $request): Response
    {
        $this->authorize('getTrashed', SageNotAssignedData::class);

        $search = trim((string) $request->input('search', ''));
        $perPage = (int) $request->input('entitiesPerPage', 25);

        $sageNotAssignedDataTrashed = SageNotAssignedData::onlyTrashed()
            ->where(fn (Builder $query) => $this->restrictToVisibleTrashedRows($query, $request->user()))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($subQuery) use ($search): void {
                    $subQuery->where('buchungstext', 'like', '%' . $search . '%')
                        ->orWhere('kreditor', 'like', '%' . $search . '%')
                        ->orWhere('belegnummer', 'like', '%' . $search . '%');
                });
            })
            ->orderByDesc('deleted_at')
            ->paginate($perPage)
            ->withQueryString();
        $trashInfo = app(\Artwork\Modules\Trash\Services\TrashInfoService::class)->forModels($sageNotAssignedDataTrashed->getCollection());
        $sageNotAssignedDataTrashed->through(static fn ($model) => $model->setAttribute('trash', $trashInfo[$model->id] ?? null));

        return Inertia::render(
            'Trash/SageNotAssignedData',
            [
                'sageNotAssignedDataTrashed' => $sageNotAssignedDataTrashed
            ]
        );
    }

    /**
     * Wie im Budget-Tab (BudgetService::resolveSageNotAssigned): globale Datensätze nur mit globalem
     * Sage-Recht, projektbezogene nur mit Projekt-Sage-Recht und Budgetzugriff auf genau dieses Projekt.
     *
     * @param Builder<SageNotAssignedData> $query
     */
    private function restrictToVisibleTrashedRows(Builder $query, User $user): void
    {
        $canViewGlobal = $user->can(PermissionEnum::VIEW_GLOBAL_SAGE_DATA->value);
        $canViewProject = $user->can(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value);

        if (!$canViewGlobal && !$canViewProject) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($canViewGlobal) {
            $query->orWhereNull('project_id');
        }

        if ($canViewProject) {
            $hasBudgetAccessEverywhere = $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
                || $user->can(PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value);

            $query->orWhere(function (Builder $projectQuery) use ($user, $hasBudgetAccessEverywhere): void {
                $projectQuery->whereNotNull('project_id');
                if (!$hasBudgetAccessEverywhere) {
                    $projectQuery->whereIn(
                        'project_id',
                        Project::query()
                            ->select('id')
                            ->whereHas('access_budget', fn ($budgetQuery) => $budgetQuery->where('users.id', $user->id))
                    );
                }
            });
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function restore(SageNotAssignedData $sageNotAssignedData): RedirectResponse
    {
        $this->authorize('restore', $sageNotAssignedData);

        $this->sageNotAssignedDataService->restore($sageNotAssignedData);

        return Redirect::back();
    }

    /**
     * @throws AuthorizationException
     */
    public function forceDelete(SageNotAssignedData $sageNotAssignedData): RedirectResponse
    {
        $this->authorize('forceDelete', $sageNotAssignedData);

        $this->sageNotAssignedDataService->forceDelete($sageNotAssignedData);

        return Redirect::back();
    }

    /**
     * Leert den Papierkorb nur um die Datensätze, die die Person auch einzeln endgültig löschen dürfte:
     * globale mit globalem Sage-Recht, projektbezogene nur mit Budgetzugriff auf genau dieses Projekt.
     */
    public function forceDeleteAll(Request $request): RedirectResponse
    {
        // Globale Aufräumaktion: nur wer den Sage-Papierkorb sehen darf; Budgetzugriff auf ein Projekt genügt nicht
        $this->authorize('getTrashed', SageNotAssignedData::class);

        $user = $request->user();
        $trashed = SageNotAssignedData::onlyTrashed()->with('project');
        $trashed->each(function (SageNotAssignedData $item) use ($user): void {
            $hasProjectAccess = $item->project_id === null
                || ($item->project !== null
                    && EnsureUserCanAccessProjectBudget::canAccessProjectBudget($user, $item->project));
            if ($hasProjectAccess && $user->can('forceDelete', $item)) {
                $this->sageNotAssignedDataService->forceDelete($item);
            }
        });
        return Redirect::route('sageNotAssignedData.trashed');
    }

    public function moveSageData(
        SageNotAssignedData $sageNotAssignedData,
        ColumnCell $columnCell
    ): RedirectResponse {
        $this->authorize('assignToProject', [
            $sageNotAssignedData,
            $columnCell->column?->table?->project_id,
        ]);

        $this->sageNotAssignedDataService->moveSageData($sageNotAssignedData, $columnCell);
        return Redirect::back();
    }
}
