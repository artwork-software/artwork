<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Budget\Services\BudgetService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\Auth;

class ProjectTabBudgetService
{
    public function __construct(
        private readonly BudgetService $budgetService,
        private readonly ProjectHistoryService $projectHistoryService,
    ) {
    }

    public function buildBudgetPayload(Project $project): array
    {
        $loadedProjectInformation = [];
        $loadedProjectInformation = $this->budgetService->getBudgetForProjectTab(
            $project,
            $loadedProjectInformation
        );

        // Private E-Mail/Telefon nur wie in UserIndexResource: maskiert je nach betrachtender Person
        $viewer = Auth::user();
        $usersData = $project->users->map(
            fn (User $user) => [
                'id'                  => $user->id,
                'first_name'          => $user->first_name,
                'last_name'           => $user->last_name,
                'profile_photo_url'   => $user->profile_photo_url,
                'deactivated_at'      => User::deactivatedAtFor($user),
                'email'               => $user->visibleEmailFor($viewer),
                'departments'         => $user->departments,
                'position'            => $user->position,
                'business'            => $user->business,
                'phone_number'        => $user->visiblePhoneNumberFor($viewer),
                'project_management'  => $user->can(PermissionEnum::PROJECT_MANAGEMENT->value),
                'pivot_access_budget' => (bool) ($user->pivot?->access_budget),
                'pivot_is_manager'    => (bool) ($user->pivot?->is_manager),
                'pivot_can_write'     => (bool) ($user->pivot?->can_write),
                'pivot_delete_permission' => (bool) ($user->pivot?->delete_permission),
            ]
        );

        return [
            'BudgetTab' => $loadedProjectInformation['BudgetTab'] ?? [],
            'users' => $usersData->values()->toArray(),
            'access_budget' => $usersData->filter(fn($u) => $u['pivot_access_budget'])->values()->toArray(),
            'managerUsers' => $usersData->filter(fn($u) => $u['pivot_is_manager'])->values()->toArray(),
            // Der Projektkopf kommt über die Seiten-Props und lädt beim Speichern im Budget nicht neu:
            // "zuletzt geändert" reist deshalb mit den Budgetdaten.
            'latestChange' => $viewer instanceof User
                ? $this->projectHistoryService->latestChange($project, $viewer)
                : null,
        ];
    }
}
