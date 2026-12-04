<?php

namespace Artwork\Modules\User\Policies;

use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Support\Facades\Auth;

class UserPolicy
{
    use HandlesAuthorization;


    public function viewAny(): bool
    {
        return true;
    }


    public function view(): bool
    {
        return true;
    }
    public function update(User $user): bool
    {
        return Auth::user()->id === $user->id;
    }

    public function updateOwnPreferences(User $user, User $targetUser): bool
    {
        return $user->is($targetUser);
    }

    /**
     * Rechte, die den Blick auf FREMDE Einsatzpläne erlauben — wer den Dienstplan
     * ohnehin sehen oder planen darf, darf auch die Einzel-Einsatzpläne öffnen.
     * Eine Quelle für User-/Freelancer-/Dienstleister-Pläne und den PDF-Export;
     * Frontend-Spiegel: canViewForeignRoster() in Composeables/Permission.js.
     */
    public const FOREIGN_ROSTER_PERMISSIONS = [
        PermissionEnum::SHIFT_PLANNER,
        PermissionEnum::MA_MANAGER,
        PermissionEnum::VIEW_SHIFT_PLAN,
    ];

    public function viewOperationPlan(User $user, User $targetUser): bool
    {
        // Eigener Einsatzplan nur mit "can view own roster" — wer fremde Pläne sehen
        // darf, sieht auch den eigenen (Dienstplan-Sichtrechte schließen ihn ein).
        if ($user->is($targetUser) && $user->can(PermissionEnum::CAN_VIEW_OWN_ROSTER->value)) {
            return true;
        }

        return self::canViewForeignRoster($user);
    }

    /**
     * Kennzahlen-Endpunkte (shift-info/*): fremde Personen nur mit "can view shift user kpis";
     * die eigene Person zusätzlich mit "can view own roster" ("Meine Zahlen" im Einsatzplan).
     * Stundenkonto/Überstunden bleiben zusätzlich über authorizeHourAccountAccess geschützt.
     */
    public function viewShiftKpis(User $user, User $targetUser): bool
    {
        if ($user->can(PermissionEnum::CAN_VIEW_SHIFT_USER_KPIS->value)) {
            return true;
        }

        return $user->is($targetUser) && $user->can(PermissionEnum::CAN_VIEW_OWN_ROSTER->value);
    }

    public static function canViewForeignRoster(User $user): bool
    {
        // canAny() läuft pro Recht durchs Gate — Admins passieren via Gate::before.
        return $user->canAny(
            array_map(static fn (PermissionEnum $permission) => $permission->value, self::FOREIGN_ROSTER_PERMISSIONS)
        );
    }

    /**
     * Freelancer-/Dienstleister-PROFILSEITEN (freelancer.show/service_provider.show):
     * zusätzlich zu den Dienstplan-Sichtrechten öffnet auch "can view private user info" —
     * für Endnutzer sind Freelancer/Dienstleister Teil der Nutzer*innenverwaltung, deren
     * Kontaktdaten dieses Recht sichtbar macht. Reine Einsatzplan-Endpunkte (PDF-Export,
     * user.edit.shiftplan) bleiben bewusst Roster-Rechten vorbehalten.
     * Frontend-Spiegel: canViewExternalWorkerProfile() in Composeables/Permission.js.
     */
    public static function canViewExternalWorkerProfile(User $user): bool
    {
        return self::canViewForeignRoster($user)
            || $user->canAny([
                PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO->value,
                PermissionEnum::EXTERNAL_MANAGER->value,
            ]);
    }

    /**
     * Nutzer*innen-Übersicht: "Nutzer*innen-Übersicht sehen" oder ein Personal-Recht, das es im Katalog enthält
     * (Personalverwaltung, Externe, Teams, private Kontaktdaten). Admins via Gate::before. Ein reiner
     * Bildschirm-Zugang sieht die Liste nicht. Frontend-Spiegel: Menüpunkt „Nutzer*innen“ in Layouts/SubMenu.vue.
     */
    public const STAFF_LIST_PERMISSIONS = [
        PermissionEnum::USERS_VIEW,
        PermissionEnum::MA_MANAGER,
        PermissionEnum::EXTERNAL_MANAGER,
        PermissionEnum::TEAM_UPDATE,
        PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO,
    ];

    public function viewStaffList(User $user): bool
    {
        return $user->canAny(
            array_map(static fn (PermissionEnum $permission) => $permission->value, self::STAFF_LIST_PERMISSIONS)
        );
    }

    /**
     * Profilseite einer Person: die eigene immer, fremde nur mit Zugang zur Nutzer*innen-Übersicht.
     */
    public function viewProfile(User $user, User $targetUser): bool
    {
        return $user->is($targetUser) || $this->viewStaffList($user);
    }

    public function delete(User $user, User $model): bool
    {
        return $user->id === $model->id;
    }

    /**
     * Deaktivieren/Reaktivieren: Personalverwaltung (Admins via Gate::before). Admin-Accounts nur durch
     * Admins; den eigenen Account sperrt der Controller zusätzlich, weil Gate::before Admins durchlässt.
     */
    public function deactivate(User $user, User $targetUser): bool
    {
        if ($user->is($targetUser) || $targetUser->getAttribute('is_deleted_placeholder')) {
            return false;
        }

        if ($targetUser->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return $user->hasRole(RoleEnum::ARTWORK_ADMIN->value);
        }

        return $user->can(PermissionEnum::MA_MANAGER->value);
    }

    public function reactivate(User $user, User $targetUser): bool
    {
        return $this->deactivate($user, $targetUser);
    }

    /**
     * Reiter "Deaktiviert" in der Nutzer*innenliste – für alle anderen bleiben deaktivierte Accounts unsichtbar.
     */
    public function viewDeactivated(User $user): bool
    {
        return $user->can(PermissionEnum::MA_MANAGER->value);
    }

    public function updateWorkProfile(User $user): bool
    {
        return $user->can(PermissionEnum::MA_MANAGER->value);
    }

    public function updateTerms(User $user): bool
    {
        return $user->can(PermissionEnum::MA_MANAGER->value);
    }
}
