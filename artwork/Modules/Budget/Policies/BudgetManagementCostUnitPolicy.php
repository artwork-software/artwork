<?php

namespace Artwork\Modules\Budget\Policies;

use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;

class BudgetManagementCostUnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny(
            [
                PermissionEnum::BUDGET_SETTINGS_UPDATE->value,
            ]
        );
    }

    public function create(User $user): bool
    {
        return $user->canAny(
            [
                PermissionEnum::BUDGET_SETTINGS_UPDATE->value,
            ]
        );
    }

    public function update(User $user): bool
    {
        return $user->canAny(
            [
                PermissionEnum::BUDGET_SETTINGS_UPDATE->value,
            ]
        );
    }

    public function delete(User $user): bool
    {
        return $user->canAny(
            [
                PermissionEnum::BUDGET_SETTINGS_UPDATE->value,
            ]
        );
    }
}
