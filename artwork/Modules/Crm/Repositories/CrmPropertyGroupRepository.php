<?php

namespace Artwork\Modules\Crm\Repositories;

use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CrmPropertyGroupRepository
{
    public function getAll(): Collection
    {
        return CrmPropertyGroup::with(['properties.contactTypes', 'permissions.permissionable'])
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Zahl der Kontakte, die in mindestens einer Eigenschaft der Gruppe einen Wert haben.
     *
     * @return array<int, int>
     */
    public function filledContactCountsPerGroup(): array
    {
        return DB::table('crm_property_values')
            ->join('crm_properties', 'crm_properties.id', '=', 'crm_property_values.crm_property_id')
            ->whereNotNull('crm_property_values.value')
            ->where('crm_property_values.value', '!=', '')
            ->groupBy('crm_properties.crm_property_group_id')
            ->selectRaw(
                'crm_properties.crm_property_group_id as group_id, '
                . 'count(distinct crm_property_values.crm_contact_id) as filled_contacts'
            )
            ->pluck('filled_contacts', 'group_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function getVisibleForUser(int $userId, array $departmentIds = [], bool $isCrmManager = false): Collection
    {
        $query = CrmPropertyGroup::with('properties')->orderBy('sort_order');

        if ($isCrmManager) {
            return $query->get();
        }

        return $query->where(function ($q) use ($userId, $departmentIds): void {
            $q->where('is_confidential', false)
                ->orWhereHas('permissions', function ($sub) use ($userId, $departmentIds): void {
                    $sub->where('can_view', true)
                        ->where(function ($morph) use ($userId, $departmentIds): void {
                            $morph->where(function ($u) use ($userId): void {
                                $u->where('permissionable_type', (new User())->getMorphClass())
                                    ->where('permissionable_id', $userId);
                            });
                            if (!empty($departmentIds)) {
                                $morph->orWhere(function ($d) use ($departmentIds): void {
                                    $d->where('permissionable_type', (new Department())->getMorphClass())
                                        ->whereIn('permissionable_id', $departmentIds);
                                });
                            }
                        });
                });
        })->get();
    }

    public function create(array $data): CrmPropertyGroup
    {
        return CrmPropertyGroup::create($data);
    }

    public function update(CrmPropertyGroup $group, array $data): bool
    {
        return $group->update($data);
    }

    public function delete(CrmPropertyGroup $group): ?bool
    {
        return $group->delete();
    }
}
