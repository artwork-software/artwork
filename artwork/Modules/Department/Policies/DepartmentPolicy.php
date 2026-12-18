<?php

namespace Artwork\Modules\Department\Policies;

use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class DepartmentPolicy
{
    use HandlesAuthorization;

    public const ROOM_ADMIN_TEAM_LOCKED_MESSAGE =
        'Members of teams with room admin access can only be changed by people who may edit rooms.';

    public const PERMISSION_TEAM_LOCKED_MESSAGE =
        'Members of teams that grant permissions can only be changed by people who hold all of these permissions.';

    public const OWN_TEAMS_LOCKED_MESSAGE =
        'Your own team membership can only be changed by another person with team management rights.';


    public function viewAny(User $user): bool
    {
        return $user->can(PermissionEnum::TEAM_UPDATE->value) ||
            $user->can(PermissionEnum::PROJECT_MANAGEMENT->value);
    }


    public function view(User $user): bool
    {
        return $user->can(PermissionEnum::TEAM_UPDATE->value) ||
            $user->can(PermissionEnum::PROJECT_MANAGEMENT->value);
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionEnum::TEAM_UPDATE->value);
    }


    public function update(User $user): bool
    {
        return $user->can(PermissionEnum::TEAM_UPDATE->value);
    }

    public function delete(User $user): bool
    {
        return $user->can(PermissionEnum::TEAM_UPDATE->value);
    }

    /**
     * Mitglieder eines Teams mit Raumadmin-Zugriff ändern gibt bzw. nimmt Raumadmin-Rechte. Teampflege allein
     * reicht dafür nicht (sonst könnte man sich selbst zum Raumadmin machen): es braucht das Recht, Räume zu
     * bearbeiten (Admins über Gate::before).
     */
    public function changeRoomAdminMembers(User $user, Department $department): bool
    {
        return !$department->administeredRooms()->exists()
            || $user->can(PermissionEnum::ROOM_UPDATE->value);
    }

    /**
     * Mitglieder eines Teams mit eigenen Rechten ändern gibt bzw. nimmt diese Rechte. Teampflege allein reicht
     * dafür nicht (sonst ließen sich über ein Team Rechte vergeben, die sonst nur Admins vergeben): die
     * handelnde Person muss jedes Recht des Teams selbst haben (Admins über Gate::before).
     */
    public function changePermissionTeamMembers(User $user, Department $department): bool
    {
        return $department->permissions()->pluck('name')
            ->every(fn (string $permission): bool => $user->can($permission));
    }

    /**
     * Meldung, warum die handelnde Person die Mitglieder dieses Teams nicht ändern darf, sonst null.
     */
    public function membersLockedMessage(User $user, Department $department): ?string
    {
        if ($user->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return null;
        }
        if (!$this->changeRoomAdminMembers($user, $department)) {
            return self::ROOM_ADMIN_TEAM_LOCKED_MESSAGE;
        }
        if (!$this->changePermissionTeamMembers($user, $department)) {
            return self::PERMISSION_TEAM_LOCKED_MESSAGE;
        }

        return null;
    }
}
