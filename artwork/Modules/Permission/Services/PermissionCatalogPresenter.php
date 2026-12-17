<?php

namespace Artwork\Modules\Permission\Services;

use App\Settings\EventSettings;
use App\Settings\GeneralCalendarSettings;
use Artwork\Modules\ExternalAccess\Services\ExternalAccessSettingsResolver;
use App\Settings\ShiftSettings;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\Permission\Catalog\PermissionCatalog;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\SageApiSettings\Services\SageApiSettingsService;
use Artwork\Modules\Ticketing\Services\TicketingConnectionService;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Liefert den Rechte-Katalog plus Instanz- und Personenzustand an die Rechteseite, das Presets-Modal,
 * das Einladungsmodal und die Referenzseite. Texte bleiben Übersetzungsschlüssel ($t im Frontend).
 */
readonly class PermissionCatalogPresenter
{
    public function __construct(
        private PermissionCatalog $catalog,
        private ModuleSettingsService $moduleSettingsService,
        private TicketingConnectionService $ticketing,
    ) {
    }

    /**
     * @return array{
     *     modules: array<int,
     *     array<string,
     *     mixed>>,
     *     instance: array<string,
     *     mixed>,
     *     user: array<string,
     *     mixed>|null,
     * }
     */
    public function present(?User $user = null): array
    {
        return [
            // Die Artwork-Tickets-Rechte gibt es erst, wenn die Instanz dafür eingerichtet ist.
            'modules' => $this->catalog->toArray()
                ->reject(fn (array $module): bool => $module['key'] === 'ticketing' && !$this->ticketing->isConfigured())
                ->values()
                ->all(),
            'instance' => $this->instanceState(),
            'usage' => $this->usageCounts(),
            'user' => $user === null ? null : [
                'id' => $user->id,
                'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
                'is_admin' => $user->hasRole(RoleEnum::ARTWORK_ADMIN->value),
            ],
        ];
    }

    /**
     * Wie viele Personen ein Recht direkt besitzen (ohne Admin-Bypass) — für "Aktuell bei n Personen vergeben".
     *
     * @return array<string, int>
     */
    public function usageCounts(): array
    {
        $direct = DB::table('model_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->where('model_has_permissions.model_type', (new User())->getMorphClass())
            ->selectRaw('permissions.name as name, model_has_permissions.model_id as user_id');
        // Berechtigungs-Gruppen: wer das Recht über ein Team erbt, zählt mit (UNION entfernt Doppelte)
        $viaTeam = DB::table('department_permission')
            ->join('permissions', 'permissions.id', '=', 'department_permission.permission_id')
            ->join('department_user', 'department_user.department_id', '=', 'department_permission.department_id')
            ->selectRaw('permissions.name as name, department_user.user_id as user_id');

        return DB::query()
            ->fromSub($direct->union($viaTeam), 'holders')
            ->groupBy('name')
            ->selectRaw('name, COUNT(*) as count')
            ->pluck('count', 'name')
            ->map(static fn ($count): int => (int) $count)
            ->all();
    }

    /**
     * Modul-Schalter, relevante Einstellungen und Feature-Flags, gegen die Requirement-Chips geprüft werden.
     *
     * @return array{modules: array<string, bool>, settings: array<string, bool>, features: array<string, bool>}
     */
    public function instanceState(): array
    {
        $moduleSettings = $this->moduleSettingsService->getModuleSettings();
        $modules = [];
        foreach ($moduleSettings->toArray() as $key => $enabled) {
            $modules[$key] = (bool) $enabled;
        }

        $shiftSettings = app(ShiftSettings::class);
        $calendarSettings = app(GeneralCalendarSettings::class);
        $generalSettings = app(GeneralSettings::class);
        $eventSettings = app(EventSettings::class);

        $sageEnabled = false;
        if (config('services.sage.enabled')) {
            $sageApiSettings = app(SageApiSettingsService::class)->getFirst();
            $sageEnabled = $sageApiSettings !== null && (bool) $sageApiSettings->enabled;
        }

        return [
            'modules' => $modules,
            'settings' => [
                'shift_granular_permissions' => (bool) ($shiftSettings->granular_permissions_enabled ?? false),
                'hide_uncommitted_shifts' => (bool) ($shiftSettings->hide_uncommitted_shifts_from_own_roster ?? false),
                'day_remarks_enabled' => (bool) ($calendarSettings->day_remarks_enabled ?? false),
                'shift_commit_workflow' => (bool) ($generalSettings->shift_commit_workflow_enabled ?? false),
                // "Termine immer direkt buchbar": setzt Anfrage-/Direktbuchungsrechte außer Kraft (supersededBy)
                'event_direct_booking_only' => (bool) ($eventSettings->always_direct_booking ?? false),
            ],
            'features' => [
                'sage_api' => $sageEnabled,
                // Externe Zugänge: instanzweiter Schalter in den Einstellungen (Externe Zugänge)
                'external_access' => app(ExternalAccessSettingsResolver::class)->isEnabled(),
            ],
        ];
    }
}
