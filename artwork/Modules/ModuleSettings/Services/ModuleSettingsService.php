<?php

namespace Artwork\Modules\ModuleSettings\Services;

use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\ModuleSettings\Repositories\ModuleSettingsRepository;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;

class ModuleSettingsService
{
    public function __construct(
        private readonly ModuleSettingsRepository $moduleSettingsRepository
    ) {
    }

    public function getModuleSettings(): ModuleSettings
    {
        return $this->moduleSettingsRepository->getModuleSettings();
    }

    public function update(string $menu, bool $enabled): ModuleSettings
    {
        return $this->moduleSettingsRepository->setMenuEnabled($menu, $enabled);
    }

    public function isModuleVisible(string $moduleSetting): bool
    {
        return $this->getModuleSettings()->{$moduleSetting};
    }

    /** Like ModuleSettingsMiddleware: admins keep using a disabled module. */
    public function isModuleOpenFor(User $user, string $moduleSetting): bool
    {
        return $this->isModuleVisible($moduleSetting) || $user->hasRole(RoleEnum::ARTWORK_ADMIN->value);
    }
}
