<?php

namespace Tests\Feature\ExternalAccess;

use Artwork\Modules\ExternalAccess\Settings\ExternalAccessSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Basis für alle Tests des Moduls: Das Feature ist instanzweit per Einstellung abschaltbar
 * (Standard: aus) und wird hier für die Dauer des Tests freigeschaltet. DatabaseTransactions
 * rollt die Einstellung nach jedem Test zurück.
 */
abstract class ExternalAccessTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->enableExternalAccess();
    }

    protected function enableExternalAccess(bool $enabled = true): void
    {
        $settings = app(ExternalAccessSettings::class);
        $settings->enabled = $enabled;
        $settings->save();
    }

    /**
     * Einladende Person, die die eingereichten Stammdaten intern auch selbst ändern dürfte
     * (Freie/Dienstleister verwalten, CRM verwalten). Nur dann darf sie Änderungen freigeben.
     */
    protected function inviterWithEditRights(): User
    {
        $user = User::factory()->create();
        foreach ([PermissionEnum::EXTERNAL_MANAGER, PermissionEnum::CRM_VIEW, PermissionEnum::CRM_MANAGER] as $permission) {
            Permission::findOrCreate($permission->value, 'web');
            $user->givePermissionTo($permission->value);
        }

        return $user;
    }
}
