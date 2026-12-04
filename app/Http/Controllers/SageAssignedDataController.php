<?php

namespace App\Http\Controllers;

use Artwork\Modules\Budget\Http\Middleware\EnsureUserCanAccessProjectBudget;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Services\BudgetModelProjectResolverService;
use Artwork\Modules\Budget\Services\SageAssignedDataService;
use Artwork\Modules\Budget\Services\SageNotAssignedDataService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;

class SageAssignedDataController extends Controller
{
    public function __construct(
        private readonly SageAssignedDataService $sageAssignedDataService,
        private readonly SageNotAssignedDataService $sageNotAssignedDataService,
        private readonly BudgetModelProjectResolverService $projectResolverService
    ) {
        $this->authorizeResource(SageAssignedData::class, 'sageAssignedData');
    }

    public function destroy(SageAssignedData $sageAssignedData): RedirectResponse
    {
        $columnCell = $sageAssignedData->columnCell;
        $projectId = $columnCell?->subPositionRow?->subPosition?->mainPosition?->table?->project_id;

        $assignedSageDataBySageIdExcluded = $this->sageAssignedDataService->findAllBySageIdExcluded(
            $sageAssignedData->getAttribute('sage_id'),
            [$sageAssignedData->getAttribute('id')]
        );

        // Kopien derselben Buchung in Projekten ohne eigenen Budgetzugriff bleiben unangetastet;
        // die Buchung ist dort weiter zugeordnet und kommt deshalb nicht in den globalen Pool.
        [$accessibleCopies, $inaccessibleCopies] = $this->partitionByBudgetAccess(
            $assignedSageDataBySageIdExcluded,
            Auth::user()
        );

        if ($inaccessibleCopies->isNotEmpty()) {
            $this->sageAssignedDataService->forceDelete($sageAssignedData);

            foreach ($accessibleCopies as $assignedSageData) {
                $this->sageAssignedDataService->forceDelete($assignedSageData);
            }
        } elseif ($accessibleCopies->count() > 0) {
            $this->sageNotAssignedDataService->createFromSageAssignedData($sageAssignedData);
            $this->sageAssignedDataService->forceDelete($sageAssignedData);

            foreach ($accessibleCopies as $assignedSageData) {
                $this->sageAssignedDataService->forceDelete($assignedSageData);
            }
        } else {
            $this->sageNotAssignedDataService->createFromSageAssignedData(
                $sageAssignedData,
                $projectId
            );
            $this->sageAssignedDataService->forceDelete($sageAssignedData);
        }

        return Redirect::back();
    }

    /**
     * Teilt die Kopien einer Buchung danach auf, ob die Person Budgetzugriff auf deren Projekt hat.
     * Kopien ohne Projekt (z. B. verwaiste Zellen) gelten als zugänglich.
     *
     * @param Collection<int, SageAssignedData> $copies
     * @return array{0: Collection<int, SageAssignedData>, 1: Collection<int, SageAssignedData>}
     */
    private function partitionByBudgetAccess(Collection $copies, ?User $user): array
    {
        $projectIdsByCopyId = $copies->mapWithKeys(
            fn (SageAssignedData $copy): array => [$copy->id => $this->projectResolverService->resolveProjectId($copy)]
        );
        $projects = Project::query()
            ->whereIn('id', $projectIdsByCopyId->filter()->unique()->values())
            ->get()
            ->keyBy('id');

        return $copies->partition(function (SageAssignedData $copy) use ($projectIdsByCopyId, $projects, $user): bool {
            $copyProjectId = $projectIdsByCopyId->get($copy->id);
            if ($copyProjectId === null) {
                return true;
            }

            $project = $projects->get($copyProjectId);

            return $project === null || EnsureUserCanAccessProjectBudget::canAccessProjectBudget($user, $project);
        })->all();
    }
}
