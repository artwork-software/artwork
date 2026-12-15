<?php

namespace App\Http\Controllers;

use Artwork\Modules\Budget\Http\Middleware\EnsureUserCanAccessProjectBudget;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Services\BudgetModelProjectResolverService;
use Artwork\Modules\Budget\Services\SageAssignedDataService;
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
        private readonly BudgetModelProjectResolverService $projectResolverService
    ) {
        $this->authorizeResource(SageAssignedData::class, 'sageAssignedData');
    }

    /**
     * Hebt die Zuordnung einer Buchung zu ihrer Budgetzeile auf. Sie geht zurück unter „Projektbezogene
     * Sage-Daten“; andere Buchungen derselben Sage-Rechnung bleiben unberührt.
     */
    public function destroy(SageAssignedData $sageAssignedData): RedirectResponse
    {
        // Kopien dieser Buchung in Projektgruppen ohne eigenen Budgetzugriff bleiben stehen
        [$accessibleCopies] = $this->partitionByBudgetAccess(
            $this->sageAssignedDataService->findGroupCopies($sageAssignedData),
            Auth::user()
        );
        $removableCopyIds = $accessibleCopies->modelKeys();

        $this->sageAssignedDataService->unassign(
            $sageAssignedData,
            static fn (SageAssignedData $copy): bool => in_array($copy->getKey(), $removableCopyIds, true),
            true
        );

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
