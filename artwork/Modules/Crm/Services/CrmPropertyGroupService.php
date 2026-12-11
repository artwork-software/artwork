<?php

namespace Artwork\Modules\Crm\Services;

use Artwork\Modules\Crm\Exceptions\CrmSettingLockedException;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Crm\Repositories\CrmPropertyGroupRepository;
use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

readonly class CrmPropertyGroupService
{
    public function __construct(
        private CrmPropertyGroupRepository $repository,
        private CrmPropertyFileService $fileService,
    ) {
    }

    public function getAll(): Collection
    {
        return $this->repository->getAll();
    }

    /**
     * The property groups the user sees, with their properties and `can_edit` set: confidential groups only
     * with a grant to the user or one of their departments, the CRM management sees and edits all.
     *
     * @return Collection<int, CrmPropertyGroup>
     */
    public function visibleGroupsFor(User $user): Collection
    {
        $departmentIds = $user->departments->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $isCrmManager = $user->can(PermissionEnum::CRM_MANAGER->value);

        $groups = $this->repository->getVisibleForUser($user->id, $departmentIds, $isCrmManager);
        $this->annotateEditPermissions($groups, $user->id, $departmentIds, $isCrmManager);

        return $groups;
    }

    /**
     * Without a user only the properties of groups that are not confidential.
     *
     * @return list<int>
     */
    public function visiblePropertyIdsFor(?User $user): array
    {
        return $this->propertyIdsOf(
            $user === null ? $this->repository->getVisibleForUser(0, [], false) : $this->visibleGroupsFor($user)
        );
    }

    /**
     * @return list<int>
     */
    public function editablePropertyIdsFor(User $user): array
    {
        return $this->editablePropertyIdsOf($this->visibleGroupsFor($user));
    }

    /**
     * @param Collection<int, CrmPropertyGroup> $visibleGroups the user's, from visibleGroupsFor()
     * @return list<int>
     */
    public function editablePropertyIdsOf(Collection $visibleGroups): array
    {
        $editableGroups = $visibleGroups
            ->filter(static fn (CrmPropertyGroup $group): bool => $group->getAttribute('can_edit') === true);

        return $this->propertyIdsOf($editableGroups);
    }

    /**
     * 403 unless the user may edit every one of these properties.
     *
     * @param Collection<int, CrmPropertyGroup> $visibleGroups the user's, from visibleGroupsFor()
     * @param array<int, int|string> $propertyIds
     */
    public function authorizeEdits(Collection $visibleGroups, array $propertyIds): void
    {
        $forbidden = array_diff(array_map('intval', $propertyIds), $this->editablePropertyIdsOf($visibleGroups));
        abort_if($forbidden !== [], 403, 'Keine Berechtigung zum Bearbeiten dieser Eigenschaften.');
    }

    public function store(array $data): CrmPropertyGroup
    {
        return $this->repository->create($data);
    }

    public function update(CrmPropertyGroup $group, array $data): bool
    {
        return $this->repository->update($group, $data);
    }

    public function reorder(array $groups): void
    {
        foreach ($groups as $item) {
            CrmPropertyGroup::where('id', $item['id'])->update(['sort_order' => $item['sort_order']]);
        }
    }

    /**
     * Die Gruppen der Einstellungsseite mit den Angaben für Liste und Löschrückfrage: je Eigenschaft
     * `filled_contacts_count`, `can_delete` und `delete_blocked_reason`; je Gruppe `properties_count`,
     * `filled_contacts_count` (Kontakte mit mindestens einem Wert in der Gruppe), `can_delete` und
     * `delete_blocked_reason`.
     *
     * @param array<int, int> $filledContactCounts Kontakte mit Wert je Eigenschaft
     * @return Collection<int, CrmPropertyGroup>
     */
    public function getAllForSettings(CrmPropertyService $propertyService, array $filledContactCounts): Collection
    {
        $groups = $this->repository->getAll();
        $contactsPerGroup = $this->repository->filledContactCountsPerGroup();

        foreach ($groups as $group) {
            foreach ($group->properties as $property) {
                $propertyBlockReason = $propertyService->deleteBlockReason($property);
                $property->setAttribute('filled_contacts_count', $filledContactCounts[$property->id] ?? 0);
                $property->setAttribute('can_delete', $propertyBlockReason === null);
                $property->setAttribute('delete_blocked_reason', $propertyBlockReason);
            }

            $blockReason = $this->deleteBlockReason($group);
            $group->setAttribute('properties_count', $group->properties->count());
            $group->setAttribute('filled_contacts_count', $contactsPerGroup[$group->id] ?? 0);
            $group->setAttribute('can_delete', $blockReason === null);
            $group->setAttribute('delete_blocked_reason', $blockReason);
        }

        return $groups;
    }

    /**
     * Grund, aus dem die Gruppe nicht gelöscht werden darf, oder null. Nutzt bereits geladene Eigenschaften,
     * damit die Einstellungsseite keine Abfrage je Gruppe braucht.
     */
    public function deleteBlockReason(CrmPropertyGroup $group): ?string
    {
        if ($group->is_system) {
            return __('System property groups cannot be deleted.');
        }

        // Eigenschaften hängen per FK-Cascade an der Gruppe: Systemeigenschaften würden mitgelöscht
        $holdsSystemProperties = $group->relationLoaded('properties')
            ? $group->properties->contains(static fn (CrmProperty $property): bool => (bool) $property->is_system)
            : $group->properties()->where('is_system', true)->exists();

        return $holdsSystemProperties ? __('Groups containing system properties cannot be deleted.') : null;
    }

    public function destroy(CrmPropertyGroup $group): void
    {
        $blockReason = $this->deleteBlockReason($group);
        if ($blockReason !== null) {
            throw new CrmSettingLockedException($blockReason);
        }

        // Eigenschaften und Werte verschwinden per FK-Cascade; ihre Dateien würden sonst liegen bleiben.
        $files = $this->fileService->collectPathsOfProperties($group->properties()->pluck('id')->all());

        DB::transaction(function () use ($group, $files): void {
            $this->repository->delete($group);
            DB::afterCommit(fn () => $this->fileService->deleteMany($files));
        });
    }

    public function updatePermissions(CrmPropertyGroup $group, array $permissions): void
    {
        DB::transaction(function () use ($group, $permissions): void {
            $group->permissions()->delete();

            foreach ($permissions as $permission) {
                $group->permissions()->create([
                    'permissionable_type' => $permission['permissionable_type'],
                    'permissionable_id' => $permission['permissionable_id'],
                    'can_view' => $permission['can_view'] ?? false,
                    'can_edit' => $permission['can_edit'] ?? false,
                ]);
            }
        });
    }

    private function annotateEditPermissions(
        Collection $groups,
        int $userId,
        array $departmentIds,
        bool $isCrmManager
    ): void {
        // Eager-load permissions to avoid N+1
        $groups->loadMissing('permissions');

        $userMorphClass = (new User())->getMorphClass();
        $departmentMorphClass = (new Department())->getMorphClass();

        foreach ($groups as $group) {
            if ($isCrmManager || !$group->is_confidential) {
                $group->setAttribute('can_edit', true);
                continue;
            }

            $canEdit = $group
                ->permissions
                ->contains(function ($perm) use ($userId, $departmentIds, $userMorphClass, $departmentMorphClass) {
                    if (!$perm->can_edit) {
                        return false;
                    }

                    if ($perm->permissionable_type === $userMorphClass && $perm->permissionable_id === $userId) {
                        return true;
                    }

                    if (
                        $perm->permissionable_type === $departmentMorphClass
                         && in_array($perm->permissionable_id, $departmentIds)
                    ) {
                        return true;
                    }

                    return false;
                });

            $group->setAttribute('can_edit', $canEdit);
        }
    }

    /**
     * @param Collection<int, CrmPropertyGroup> $groups
     * @return list<int>
     */
    public function propertyIdsOf(Collection $groups): array
    {
        return $groups
            ->flatMap(static fn (CrmPropertyGroup $group) => $group->properties)
            ->map(static fn (CrmProperty $property): int => (int) $property->id)
            ->values()
            ->all();
    }
}
