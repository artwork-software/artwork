<?php

namespace App\Http\Controllers;

use Artwork\Modules\ExternalUserManagement\Models\ExternalUser;
use Artwork\Modules\ExternalUserManagement\Models\ExternalUserGroupMapping;
use Artwork\Modules\ExternalUserManagement\Models\ExternalUserSource;
use Artwork\Modules\ExternalUserManagement\Service\ExternalUserGroupMappingService;
use Artwork\Modules\ExternalUserManagement\Service\ExternalUserSourceService;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Role\Models\Role;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ToolSettingsExternalUserManagementController extends Controller
{
    public function __construct(
        private readonly ExternalUserSourceService $externalUserSourceService,
        private readonly ExternalUserGroupMappingService $externalUserGroupMappingService
    ) {
    }

    /**
     * @throws AuthorizationException
     */
    public function index(Request $request): Response
    {
        $this->authorize('view', GeneralSettings::class);

        $sources = $this->externalUserSourceService->getAllWithRelations()
            ->each(fn (ExternalUserSource $source): ExternalUserSource => $this->summarizeAccounts(
                $source,
                $request->user()
            ));

        return Inertia::render('ExternalUserManagement/Index', [
            'sources' => $sources,
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
            // Anlegen/Ändern/Löschen von Quellen nur für Admins (ExternalUserSourcePolicy::manage).
            'canManageSources' => (bool) $request->user()?->can('manage', ExternalUserSource::class),
        ]);
    }

    /**
     * Ersetzt die verknüpften Verzeichniskonten durch Zahlen: Konten der Quelle insgesamt und je
     * Gruppenzuordnung die Konten, die beim letzten Abgleich bzw. bei der letzten Anmeldung Mitglied
     * der Verzeichnisgruppe waren (meta_data.security_groups) und darüber Rollen und Rechte beziehen.
     * Die Konten selbst (mit ihren Verzeichnisdaten) braucht die Seite nicht. `can_delete` folgt
     * derselben Regel wie das Löschen im ExternalUserGroupMappingController.
     */
    private function summarizeAccounts(ExternalUserSource $source, ?User $user): ExternalUserSource
    {
        $linkedAccounts = $source->externalUsers->filter(
            static fn (ExternalUser $externalUser): bool => $externalUser->user_id !== null
        );

        $source->groupMappings->each(function (ExternalUserGroupMapping $mapping) use ($linkedAccounts, $user): void {
            $mapping->setAttribute(
                'can_delete',
                $this->externalUserGroupMappingService->managementDenialReason($mapping, $user) === null
            );
            $mapping->setAttribute(
                'affected_accounts_count',
                $linkedAccounts
                    ->filter(static fn (ExternalUser $externalUser): bool => in_array(
                        $mapping->ad_group_dn,
                        (array) ($externalUser->meta_data['security_groups'] ?? []),
                        true
                    ))
                    ->unique('user_id')
                    ->count()
            );
        });

        $source->setAttribute('external_users_count', $linkedAccounts->unique('user_id')->count());
        $source->unsetRelation('externalUsers');

        return $source;
    }
}
