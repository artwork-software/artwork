<?php

namespace Artwork\Modules\ExternalUserManagement\Service;

use Artwork\Modules\ExternalUserManagement\Models\ExternalUserGroupMapping;
use Artwork\Modules\ExternalUserManagement\Repository\ExternalUserGroupMappingRepository;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

class ExternalUserGroupMappingService
{
    public function __construct(
        private readonly ExternalUserGroupMappingRepository $repository
    ) {
    }

    public function getAllBySourceId(int $sourceId): Collection
    {
        return $this->repository->getAllBySourceId($sourceId);
    }

    public function getBySourceIdAndGroupDn(int $sourceId, string $groupDn): ?ExternalUserGroupMapping
    {
        return $this->repository->getBySourceIdAndGroupDn($sourceId, $groupDn);
    }

    public function create(array $data): ExternalUserGroupMapping
    {
        return $this->repository->create($data);
    }

    public function update(ExternalUserGroupMapping $mapping, array $data): ExternalUserGroupMapping
    {
        return $this->repository->update($mapping, $data);
    }

    public function delete(ExternalUserGroupMapping $mapping): bool
    {
        return $this->repository->delete($mapping);
    }

    /**
     * Grund, warum die Person diese Zuordnung nicht ändern oder löschen darf, sonst null.
     *
     * Zuordnungen, die die Admin-Rolle vergeben, ändern und löschen nur Admins: Löschen entzieht beim
     * nächsten Abgleich allen Personen der Gruppe die so vergebene Admin-Rolle; mit „Tool-Einstellungen
     * ändern“ allein hätte man so Admins absetzen können. Gleiches gilt für Zuordnungen mit Rechten,
     * die die handelnde Person selbst nicht besitzt.
     */
    public function managementDenialReason(ExternalUserGroupMapping $mapping, ?User $user): ?string
    {
        if ($user?->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return null;
        }

        $adminRoleId = Role::query()->where('name', RoleEnum::ARTWORK_ADMIN->value)->value('id');
        $grantsAdmin = $adminRoleId !== null
            && in_array((int) $adminRoleId, array_map('intval', $mapping->role_ids ?? []), true);

        if ($grantsAdmin) {
            return __('Only artwork admins can assign the admin role.');
        }

        $heldPermissionIds = $user?->getAllPermissions()->pluck('id')->map(fn ($id): int => (int) $id)->all() ?? [];
        $foreignPermissionIds = array_diff(array_map('intval', $mapping->permission_ids ?? []), $heldPermissionIds);

        if ($foreignPermissionIds !== []) {
            return __('Only artwork admins can change mappings with permissions you do not hold yourself.');
        }

        return null;
    }
}
