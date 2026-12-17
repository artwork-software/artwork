<?php

namespace Artwork\Modules\Department\Services;

use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Permission\Models\Permission;
use Artwork\Modules\Permission\Services\PermissionChangeLogService;
use Artwork\Modules\Permission\Services\PermissionImplicationService;
use Artwork\Modules\Permission\Services\TeamPermissionResolver;
use Artwork\Modules\Project\Enum\ProjectTabComponentPermissionEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Berechtigungs-Gruppen: ein Team trägt Rechte, die seine Mitglieder zusätzlich zu ihren eigenen erben.
 * Hier liegen das Setzen der Team-Rechte (mit Protokoll), die Übersicht der besonderen Zugriffe eines Teams
 * (Komponenten, Reiter, Räume, Inventar-Schlagworte) und die Frage, was eine Person beim Verlassen verliert.
 */
readonly class DepartmentPermissionService
{
    public function __construct(
        private PermissionImplicationService $implicationService,
        private PermissionChangeLogService $changeLogService,
        private TeamPermissionResolver $teamPermissionResolver,
    ) {
    }

    /**
     * @return list<string>
     */
    public function permissionNames(Department $department): array
    {
        return $department->permissions()->orderBy('name')->pluck('name')->values()->all();
    }

    /**
     * Setzt die Rechte des Teams auf genau diese Liste (samt der davon eingeschlossenen Stufen) und protokolliert
     * die Änderung. Wirkt für alle Mitglieder sofort.
     *
     * @param array<int, mixed> $permissionNames
     * @return list<string> die gespeicherten Rechte
     */
    public function sync(Department $department, array $permissionNames, ?User $causer, ?string $source = null): array
    {
        $known = array_map(
            static fn (PermissionEnum $permission): string => $permission->value,
            PermissionEnum::cases()
        );
        $wanted = $this->implicationService->expand(
            array_values(array_intersect($known, array_filter($permissionNames, 'is_string')))
        );

        $before = DB::transaction(function () use ($department, $wanted): array {
            Department::query()->whereKey($department->getKey())->lockForUpdate()->first();
            $before = $this->permissionNames($department);
            $department->permissions()->sync(Permission::query()->whereIn('name', $wanted)->pluck('id')->all());

            return $before;
        });

        $after = $this->permissionNames($department);
        User::forgetCachedShareDataForIds($department->users()->pluck('users.id')->all());
        $this->changeLogService->log($department, $causer, $before, $after, [], [], $source);

        return $after;
    }

    /**
     * Besondere Zugriffe des Teams außerhalb des Rechtekatalogs, also alles, was nicht ohnehin jede Person darf.
     *
     * @return array{
     *     components: list<array{id: int, name: string, type: string, access: string}>,
     *     project_tabs: list<array{id: int, name: string, access: string}>,
     *     rooms: list<array{id: int, name: string, is_admin: bool, can_request: bool}>,
     *     inventory_tags: list<array{id: int, name: string}>
     * }
     */
    public function accessOverview(Department $department): array
    {
        $restricted = [
            ProjectTabComponentPermissionEnum::PERMISSION_TYPE_ALL_SEE_SOME_EDIT->value,
            ProjectTabComponentPermissionEnum::PERMISSION_TYPE_SOME_SEE_SOME_EDIT->value,
        ];

        $components = DB::table('component_department')
            ->join('components', 'components.id', '=', 'component_department.component_id')
            ->where('component_department.department_id', $department->getKey())
            ->whereIn('components.permission_type', $restricted)
            ->orderBy('components.name')
            ->get(['components.id', 'components.name', 'components.type', 'components.permission_type', 'can_write'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'access' => self::componentAccess((string) $row->permission_type, (bool) $row->can_write),
            ])
            ->values()
            ->all();

        // Tabs, die nur bestimmte sehen, und Tabs, die das Team als Ganzes bearbeiten darf
        $editableTabIds = DB::table('project_tab_editing_departments')
            ->where('department_id', $department->getKey())
            ->pluck('project_tab_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $restrictedTabIds = DB::table('project_tab_visible_departments')
            ->join('project_tabs', 'project_tabs.id', '=', 'project_tab_visible_departments.project_tab_id')
            ->where('project_tab_visible_departments.department_id', $department->getKey())
            ->where('project_tabs.visible_for_all', false)
            ->pluck('project_tabs.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $projectTabs = DB::table('project_tabs')
            ->whereIn('id', array_unique(array_merge($editableTabIds, $restrictedTabIds)))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'access' => in_array((int) $row->id, $editableTabIds, true) ? 'edit' : 'view',
            ])
            ->values()
            ->all();

        $rooms = DB::table('department_room')
            ->join('rooms', 'rooms.id', '=', 'department_room.room_id')
            ->where('department_room.department_id', $department->getKey())
            ->whereNull('rooms.deleted_at')
            ->where(static fn ($query) => $query
                ->where('department_room.is_admin', true)
                ->orWhere('department_room.can_request', true))
            ->orderBy('rooms.name')
            ->get(['rooms.id', 'rooms.name', 'department_room.is_admin', 'department_room.can_request'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'is_admin' => (bool) $row->is_admin,
                'can_request' => (bool) $row->can_request,
            ])
            ->values()
            ->all();

        $inventoryTags = $department->inventoryTagsWithEditPermission()
            ->orderBy('name')
            ->get(['inventory_tags.id', 'inventory_tags.name'])
            ->map(static fn ($tag): array => ['id' => (int) $tag->id, 'name' => (string) $tag->name])
            ->values()
            ->all();

        return [
            'components' => $components,
            'project_tabs' => $projectTabs,
            'rooms' => $rooms,
            'inventory_tags' => $inventoryTags,
        ];
    }

    /**
     * Was eine Person verliert, wenn sie das Team verlässt: nur, was sie nicht auch selbst, über eine Rolle oder
     * über ein anderes Team hat. Admins verlieren nichts.
     *
     * @return array{
     *     permissions: list<string>,
     *     components: list<array{id: int, name: string, access: string}>,
     *     project_tabs: list<array{id: int, name: string, access: string}>,
     *     rooms: list<array{id: int, name: string, is_admin: bool, can_request: bool}>
     * }
     */
    public function removalImpact(Department $department, User $user): array
    {
        if ($user->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return ['permissions' => [], 'components' => [], 'project_tabs' => [], 'rooms' => []];
        }

        $own = $user->permissions()->pluck('name')
            ->merge($user->getPermissionsViaRoles()->pluck('name'))
            ->all();
        $lostPermissions = [];
        foreach ($this->teamPermissionResolver->sourcesFor($user) as $name => $teams) {
            $onlyThisTeam = count($teams) === 1 && $teams[0]['id'] === (int) $department->getKey();
            if ($onlyThisTeam && !in_array($name, $own, true)) {
                $lostPermissions[] = $name;
            }
        }
        sort($lostPermissions);

        $otherTeamIds = $user->departments()
            ->where('departments.id', '!=', $department->getKey())
            ->pluck('departments.id')
            ->all();
        $overview = $this->accessOverview($department);

        $lostComponents = [];
        foreach ($overview['components'] as $component) {
            $model = Component::query()->with(['users', 'departments'])->find($component['id']);
            if ($model === null) {
                continue;
            }
            $hasOwnAccess = $model->users->contains('id', $user->getKey());
            $hasOtherTeam = $model->departments->contains(
                static fn (Department $other): bool => in_array((int) $other->getKey(), $otherTeamIds, true)
            );
            if (!$hasOwnAccess && !$hasOtherTeam) {
                $lostComponents[] = [
                    'id' => $component['id'],
                    'name' => $component['name'],
                    'access' => $component['access'],
                ];
            }
        }

        $ownRoomIds = DB::table('room_user')->where('user_id', $user->getKey())->pluck('room_id')->all();
        $otherTeamRoomIds = $otherTeamIds === [] ? [] : DB::table('department_room')
            ->whereIn('department_id', $otherTeamIds)
            ->where(static fn ($query) => $query->where('is_admin', true)->orWhere('can_request', true))
            ->pluck('room_id')
            ->all();
        $keptRoomIds = array_map('intval', [...$ownRoomIds, ...$otherTeamRoomIds]);
        $lostRooms = array_values(array_filter(
            $overview['rooms'],
            static fn (array $room): bool => !in_array($room['id'], $keptRoomIds, true)
        ));

        return [
            'permissions' => $lostPermissions,
            'components' => $lostComponents,
            'project_tabs' => $this->lostProjectTabs($overview['project_tabs'], $user, $otherTeamIds),
            'rooms' => $lostRooms,
        ];
    }

    /**
     * Projekt-Tabs, die die Person nur über dieses Team bearbeiten ("edit") oder sehen ("view") darf. Geht nur
     * das Bearbeiten-Recht verloren, bleibt der Tab mit "edit" in der Liste; sieht die Person einen
     * eingeschränkten Tab danach gar nicht mehr, ebenfalls.
     *
     * @param list<array{id: int, name: string, access: string}> $teamTabs
     * @param array<int, int|string> $otherTeamIds
     * @return list<array{id: int, name: string, access: string}>
     */
    private function lostProjectTabs(array $teamTabs, User $user, array $otherTeamIds): array
    {
        $tabIds = array_column($teamTabs, 'id');
        if ($tabIds === []) {
            return [];
        }

        $keptIds = static function (string $userTable, string $teamTable) use ($tabIds, $user, $otherTeamIds): array {
            $direct = DB::table($userTable)
                ->where('user_id', $user->getKey())
                ->whereIn('project_tab_id', $tabIds)
                ->pluck('project_tab_id');
            $viaOtherTeams = $otherTeamIds === [] ? collect() : DB::table($teamTable)
                ->whereIn('department_id', $otherTeamIds)
                ->whereIn('project_tab_id', $tabIds)
                ->pluck('project_tab_id');

            return $direct->merge($viaOtherTeams)->map(static fn ($id): int => (int) $id)->unique()->all();
        };
        $stillEditable = $keptIds('project_tab_editing_users', 'project_tab_editing_departments');
        $stillVisible = $keptIds('project_tab_visible_users', 'project_tab_visible_departments');

        return array_values(array_filter(
            $teamTabs,
            static fn (array $tab): bool => $tab['access'] === 'edit'
                ? !in_array($tab['id'], $stillEditable, true)
                : !in_array($tab['id'], $stillVisible, true)
        ));
    }

    private static function componentAccess(string $permissionType, bool $canWrite): string
    {
        if ($permissionType === ProjectTabComponentPermissionEnum::PERMISSION_TYPE_ALL_SEE_SOME_EDIT->value) {
            return 'edit';
        }

        return $canWrite ? 'edit' : 'view';
    }
}
