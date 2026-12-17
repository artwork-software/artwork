<?php

namespace App\Http\Controllers;

use Artwork\Core\Http\Requests\SearchRequest;
use Artwork\Modules\Department\Http\Requests\StoreDepartmentRequest;
use Artwork\Modules\Department\Http\Requests\UpdateDepartmentRequest;
use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Department\Policies\DepartmentPolicy;
use Artwork\Modules\Department\Services\DepartmentPermissionService;
use Artwork\Modules\Department\Services\DepartmentService;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Permission\Services\PermissionCatalogPresenter;
use Artwork\Modules\Permission\Services\PermissionChangeLogService;
use Artwork\Modules\Permission\Services\PermissionPresetService;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use Inertia\ResponseFactory;

class DepartmentController extends Controller
{
    public function __construct(
        private readonly DepartmentService $departmentService,
    ) {
        $this->authorizeResource(Department::class);
    }

    public function index(): Response|ResponseFactory
    {
        return inertia(
            'Departments/DepartmentManagement',
            [
                // keine Liste aller Personen: die Seite sucht über /users/search (vorher ~2 KB je Person ungenutzt)
                'departments' => $this->departmentService->getDepartmentIndexResource(),
            ]
        );
    }

    public function store(
        StoreDepartmentRequest $storeDepartmentRequest,
        NotificationService $notificationService
    ): RedirectResponse {
        // Wie beim Bearbeiten: ins eigene Team setzt nur eine andere Person, Admins ausgenommen.
        $actor = $storeDepartmentRequest->user();
        $addsSelf = collect($storeDepartmentRequest->get('assigned_users'))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->contains($actor->id);
        if ($addsSelf && !$actor->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            // Validierungsfehler statt Flash: sonst meldet das Modal trotzdem "Team angelegt".
            throw ValidationException::withMessages([
                'assigned_users' => __(DepartmentPolicy::OWN_TEAMS_LOCKED_MESSAGE),
            ]);
        }

        $this->departmentService->createByRequest($storeDepartmentRequest, $notificationService);
        return Redirect::route('departments');
    }

    public function show(
        Department $department,
        DepartmentPermissionService $departmentPermissionService,
        PermissionCatalogPresenter $catalogPresenter,
        PermissionChangeLogService $changeLogService,
        PermissionPresetService $permissionPresetService,
    ): Response|ResponseFactory {
        $isAdmin = Auth::user()?->hasRole(RoleEnum::ARTWORK_ADMIN->value) ?? false;

        return inertia(
            'Departments/Show',
            [
                'department' => $this->departmentService->createDepartmentShowResource($department),
                // Berechtigungs-Gruppe: Rechte, die die Mitglieder erben, und besondere Zugriffe des Teams
                'team_permissions' => $departmentPermissionService->permissionNames($department),
                'team_access' => $departmentPermissionService->accessOverview($department),
                'catalog' => $catalogPresenter->present(),
                'can_edit_team_permissions' => $isAdmin,
                'permission_history' => $isAdmin ? $changeLogService->historyFor($department) : [],
                // Rollenbilder als Vorlage für die Team-Rechte
                'permission_presets' => $isAdmin
                    ? $permissionPresetService->getPermissionPresets()
                        ->map(static fn ($preset): array => [
                            'id' => $preset->id,
                            'name' => $preset->name,
                            'permissions' => $preset->permissionNames(),
                        ])->values()
                    : [],
            ]
        );
    }

    /**
     * Rechte der Berechtigungs-Gruppe setzen: wie die Rechte einer Person nur für Admins.
     */
    public function updatePermissions(
        Request $request,
        Department $department,
        DepartmentPermissionService $departmentPermissionService,
    ): RedirectResponse {
        $validated = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string'],
            'source' => ['nullable', 'string', 'max:30'],
        ]);

        $departmentPermissionService->sync(
            $department,
            $validated['permissions'],
            $request->user(),
            $validated['source'] ?? null
        );

        return Redirect::back();
    }

    /**
     * Was eine Person verliert, wenn sie aus dem Team entfernt wird (Hinweis vor dem Entfernen).
     */
    public function removalImpact(
        Department $department,
        User $user,
        DepartmentPermissionService $departmentPermissionService,
    ): JsonResponse {
        $this->authorize('update', $department);

        return new JsonResponse($departmentPermissionService->removalImpact($department, $user));
    }

    public function edit(Department $department): Response|ResponseFactory
    {
        return inertia(
            'Departments/Edit',
            [
                'department' => $this->departmentService->createDepartmentShowResource($department),
            ]
        );
    }

    public function update(
        UpdateDepartmentRequest $updateDepartmentRequest,
        Department $department,
        UserService $userService,
        NotificationService $notificationService
    ): RedirectResponse {
        $requestedUserIds = collect($updateDepartmentRequest->get('users'))->pluck('id')->map(fn ($id) => (int) $id);
        $currentUserIds = $department->users()->pluck('users.id')->map(fn ($id) => (int) $id);
        $membersChange = $requestedUserIds->diff($currentUserIds)->isNotEmpty()
            || $currentUserIds->diff($requestedUserIds)->isNotEmpty();
        $lockedMessage = $membersChange
            ? app(DepartmentPolicy::class)->membersLockedMessage($updateDepartmentRequest->user(), $department)
            : null;
        if ($lockedMessage !== null) {
            return Redirect::back()->with('error', __($lockedMessage));
        }

        // Teams tragen Rechte: die eigene Zugehörigkeit ändert nur eine andere Person, Admins ausgenommen.
        $actor = $updateDepartmentRequest->user();
        $ownMembershipChange = $requestedUserIds->contains($actor->id) !== $currentUserIds->contains($actor->id);
        if ($ownMembershipChange && !$actor->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return Redirect::back()->with('error', __(DepartmentPolicy::OWN_TEAMS_LOCKED_MESSAGE));
        }

        $this->departmentService->updateByRequest(
            $updateDepartmentRequest,
            $department,
            $userService,
            $notificationService
        );
        return Redirect::route('departments.show', $department->id);
    }

    public function removeAllMembers(Department $department)
    {
        $this->authorize('update', $department);
        $lockedMessage = app(DepartmentPolicy::class)->membersLockedMessage(request()->user(), $department);
        if ($lockedMessage !== null) {
            return Redirect::back()->with('error', __($lockedMessage));
        }

        $this->departmentService->removeAllMembers($department);
        return Redirect::route('departments.show', $department->id);
    }

    public function destroy(Department $department, NotificationService $notificationService): RedirectResponse
    {
        $this->departmentService->deleteDepartment($department, $notificationService);
        return Redirect::route('departments');
    }

    public function search(SearchRequest $request): Collection
    {
        return $this->departmentService->searchDepartments($request->get('query'));
    }
}
