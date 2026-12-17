<?php

namespace Artwork\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Accommodation\Models\Accommodation;
use Artwork\Modules\ArtistResidency\Models\ArtistResidency;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Services\CrmContactLinkService;
use Artwork\Modules\Crm\Services\CrmContactService;
use Artwork\Modules\Crm\Services\CrmContactTypeService;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectComponentCrmContact;
use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\Project\Services\ProjectTabService;
use Artwork\Modules\Ticketing\Services\TicketingConnectionService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CrmController extends Controller
{
    public function __construct(
        private readonly CrmContactTypeService $contactTypeService,
        private readonly CrmContactService $contactService,
        private readonly CrmPropertyGroupService $propertyGroupService,
        private readonly TicketingConnectionService $ticketingConnections,
    ) {
    }

    public function index(Request $request): Response
    {
        $contactTypes = $this->contactTypeService->getActive();
        $contactTypes->load('properties');
        $activeTypeSlug = $request->get('type') ?? $contactTypes->first()?->slug;
        $activeType = $activeTypeSlug
            ? $this->contactTypeService->getBySlug($activeTypeSlug) ?? $contactTypes->first()
            : $contactTypes->first();

        $rawFilters = $request->query('filters');
        $filters = is_string($rawFilters) ? json_decode($rawFilters, true) : null;
        $filters = is_array($filters) ? $filters : [];

        // Determine which property groups are visible to the current user
        $user = auth()->user();
        $isCrmManager = $user->can(PermissionEnum::CRM_MANAGER->value);
        $visibleGroupIds = $this->propertyGroupService->visibleGroupsFor($user)->pluck('id')->toArray();

        // Filter activeType properties to only include those from visible groups
        if ($activeType) {
            $activeType->load('properties');
            $activeType->setRelation(
                'properties',
                $activeType->properties
                    ->filter(fn ($p) => in_array($p->crm_property_group_id, $visibleGroupIds))
                    ->values()
            );
        }

        $allowedPropertyIds = $activeType
            ? $activeType->properties->pluck('id')->toArray()
            : [];

        // Frontend sendet per_page; perPage bleibt als Fallback für alte Aufrufer erhalten
        $perPage = $request->integer('per_page') ?: $request->integer('perPage', 15);
        $perPage = min(max($perPage, 1), 200);

        $contacts = $activeType
            ? $this->contactService->getByType(
                $activeType->id,
                $request->get('search'),
                $perPage,
                $filters,
                $allowedPropertyIds,
                $request->get('sort'),
                $request->get('direction', 'asc')
            )
            : null;

        return Inertia::render('CRM/Index', [
            'contactTypes' => $contactTypes,
            'activeType' => $activeType,
            'contacts' => $contacts,
            'canImport' => $isCrmManager,
            'importResult' => session('importResult'),
            'importError' => session('error'),
            'ticketingSync' => $activeType?->getAttribute('slug') === CrmSystemContactTypeEnum::TICKETING->value
                ? $this->ticketingSyncState()
                : null,
        ]);
    }

    public function show(CrmContact $crmContact, ProjectTabService $projectTabService): Response
    {
        $crmContact->load([
            'contactType.properties',
            'additionalTypes.properties',
            'propertyValues.property.group',
            'roomTypes',
        ]);

        $user = auth()->user();
        $isCrmManager = $user->can(PermissionEnum::CRM_MANAGER->value);
        $propertyGroups = $this->propertyGroupService->visibleGroupsFor($user);

        // Filter property values to only include those from visible groups
        $visiblePropertyIds = $propertyGroups->flatMap(fn ($g) => $g->properties)->pluck('id')->toArray();
        $crmContact->setRelation(
            'propertyValues',
            $crmContact->propertyValues->whereIn('crm_property_id', $visiblePropertyIds)->values()
        );

        // Protokoll der Projekte, mit denen dieser Kontakt verknüpft ist — über die
        // Künstler*innen-Verknüpfung, das Projektteam oder Künstler*innenaufenthalte
        $linkedProjects = $this->buildLinkedProjects($crmContact);
        $canChangeType = $isCrmManager
            && $crmContact->entity_type === null
            && !CrmSystemContactTypeEnum::isMirrored($crmContact->contactType?->slug);

        return Inertia::render('CRM/Show', [
            'contact' => $crmContact,
            'propertyGroups' => $propertyGroups,
            'externalAccessStatus' => $this->resolveExternalAccessStatus($crmContact),
            'linkedProjects' => $linkedProjects,
            'firstProjectTabId' => $linkedProjects->isNotEmpty()
                ? $projectTabService->getDefaultOrFirstProjectTabId()
                : null,
            'sourceProfileUrl' => $this->resolveSourceProfileUrl($crmContact),
            'accommodationUrl' => $this->resolveAccommodationUrl($crmContact),
            // Für den Typ-Wechsel: alle aktiven Typen inkl. zugewiesener Property-IDs
            'contactTypes' => $canChangeType ? $this->contactTypeService->getAllWithProperties() : [],
            'canChangeType' => $canChangeType,
            // Weitere Kontakttypen: nur freie Typen (keine System- oder gespiegelten Typen)
            'canManageTypes' => $isCrmManager && !$crmContact->isMirrored(),
            'additionalTypeOptions' => $isCrmManager && !$crmContact->isMirrored()
                ? $this->contactTypeService->getAllWithProperties()
                    ->filter(fn ($type) => $type->canBeAdditionalType())
                    ->values()
                : [],
            'contactLinks' => app(CrmContactLinkService::class)->overviewFor($crmContact),
        ]);
    }

    /**
     * Alle Projektverknüpfungen des Kontakts, pro Projekt zusammengeführt:
     * Künstler*innen-Verknüpfung ('artist'), Projektteam ('team', inkl. Rollennamen)
     * und Künstler*innenaufenthalte ('residency', inkl. zusammengefasstem Zeitraum).
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function buildLinkedProjects(CrmContact $crmContact): \Illuminate\Support\Collection
    {
        $entries = [];

        $ensureEntry = static function ($project) use (&$entries): int {
            if (!isset($entries[$project->id])) {
                $dates = $project->first_and_last_event_date;

                $entries[$project->id] = [
                    'id' => $project->id,
                    'name' => $project->name,
                    'first_event_date' => $dates['first_event_date'] ?? null,
                    'last_event_date' => $dates['last_event_date'] ?? null,
                    'linked_at' => null,
                    'sources' => [],
                    'team_roles' => [],
                    'residency_summary' => null,
                    // CRM-Kontaktlisten: Komponente, Rollen, Sonderrolle „Künstler*in“
                    'list_links' => [],
                ];
            }

            return $project->id;
        };

        foreach ($crmContact->projects()->orderByDesc('crm_contact_project.created_at')->get() as $project) {
            $id = $ensureEntry($project);
            $entries[$id]['sources'][] = 'artist';
            $entries[$id]['linked_at'] = $project->pivot?->created_at?->format('d.m.Y');
        }

        $roleNames = ProjectRole::query()->pluck('name', 'id');
        foreach ($crmContact->teamProjects()->get() as $project) {
            $id = $ensureEntry($project);
            $entries[$id]['sources'][] = 'team';
            $entries[$id]['team_roles'] = collect((array) ($project->pivot?->roles))
                ->map(static fn ($roleId) => $roleNames[$roleId] ?? null)
                ->filter()
                ->values()
                ->all();
            $entries[$id]['linked_at'] ??= $project->pivot?->created_at?->format('d.m.Y');
        }

        $listEntries = ProjectComponentCrmContact::query()
            ->where('crm_contact_id', $crmContact->id)
            ->with(['project', 'component:id,name,data'])
            ->orderByDesc('created_at')
            ->get();
        foreach ($listEntries as $entry) {
            if ($entry->project === null) {
                continue;
            }
            $id = $ensureEntry($entry->project);
            if (!in_array('crm_list', $entries[$id]['sources'], true)) {
                $entries[$id]['sources'][] = 'crm_list';
            }
            if ($entry->is_artist && !in_array('artist', $entries[$id]['sources'], true)) {
                $entries[$id]['sources'][] = 'artist';
            }
            $entries[$id]['list_links'][] = [
                'component' => (string) ($entry->component?->data['title'] ?? '') ?: (string) $entry->component?->name,
                'roles' => array_values((array) ($entry->roles ?? [])),
                'is_artist' => (bool) $entry->is_artist,
            ];
            $entries[$id]['linked_at'] ??= $entry->created_at?->format('d.m.Y');
        }

        $residenciesByProject = ArtistResidency::query()
            ->where('artist_crm_contact_id', $crmContact->id)
            ->whereNotNull('project_id')
            ->get()
            ->groupBy('project_id');

        if ($residenciesByProject->isNotEmpty()) {
            $residencyProjects = Project::query()
                ->whereIn('id', $residenciesByProject->keys())
                ->get()
                ->keyBy('id');

            foreach ($residenciesByProject as $projectId => $residencies) {
                $project = $residencyProjects->get($projectId);
                if ($project === null) {
                    continue;
                }

                $id = $ensureEntry($project);
                $entries[$id]['sources'][] = 'residency';
                $entries[$id]['residency_summary'] = [
                    'from' => $residencies->min('arrival_date')?->format('d.m.Y'),
                    'to' => $residencies->max('departure_date')?->format('d.m.Y'),
                    'count' => $residencies->count(),
                ];
            }
        }

        return collect($entries)->values();
    }

    /**
     * Stand des Käufer-Abgleichs aus Artwork-Tickets für den Kopf des Typs "Ticketing-Kunde".
     *
     * @return array{connected: bool, test_mode: bool, synced_at: string|null, running: bool, error: string|null}
     */
    private function ticketingSyncState(): array
    {
        $connection = $this->ticketingConnections->current();

        return [
            'connected' => $connection !== null,
            'test_mode' => $connection?->isTestMode() ?? false,
            'synced_at' => $connection?->customers_synced_at?->toIso8601String(),
            // Ein aufgegebener Lauf behält seine Stelle für den nächsten, darf den Knopf aber nicht sperren.
            'running' => $connection?->customers_sync_started_at !== null && $connection->customers_sync_error === null,
            'error' => $connection?->customers_sync_error,
        ];
    }

    /**
     * Link zum Quellprofil eines gespiegelten Kontakts (User/Freelancer/Dienstleister).
     */
    private function resolveSourceProfileUrl(CrmContact $crmContact): ?string
    {
        if ($crmContact->entity_type === null || $crmContact->entity_id === null) {
            return null;
        }

        return match ($crmContact->contactType?->slug) {
            'user' => route('user.edit.info', $crmContact->entity_id),
            'freelancer' => route('freelancer.show', $crmContact->entity_id),
            'service_provider' => route('service_provider.show', $crmContact->entity_id),
            default => null,
        };
    }

    /**
     * Link zur Unterkunftsseite eines Kontakts der Systemart Unterkunft: nur dort werden die Vorgaben Tagegeld
     * und Abzug pro Frühstück gepflegt. Nur, wenn die Person die Seite öffnen darf (AccommodationPolicy::view).
     */
    private function resolveAccommodationUrl(CrmContact $crmContact): ?string
    {
        if ($crmContact->contactType?->slug !== CrmSystemContactTypeEnum::ACCOMMODATION->value) {
            return null;
        }

        $accommodation = $crmContact->entity;
        if (!$accommodation instanceof Accommodation || !auth()->user()?->can('view', $accommodation)) {
            return null;
        }

        return route('accommodation.show', $accommodation->id);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveExternalAccessStatus(CrmContact $crmContact): ?array
    {
        // Nur mit freigeschaltetem Feature laden — sonst bleibt die Kontaktseite frei von Zugangs-Queries.
        if (!app(\Artwork\Modules\ExternalAccess\Services\ExternalAccessSettingsResolver::class)->isEnabled()) {
            return null;
        }

        // Ein Kontakt kann mehrere Zugänge (E-Mail-Adressen) haben; alle nicht widerrufenen anzeigen.
        $accesses = $crmContact->externalAccesses()
            ->whereNull('revoked_at')
            ->with(['scopes.project:id,name', 'scopes.projectTab:id,name'])
            ->orderByDesc('created_at')
            ->get();

        if ($accesses->isEmpty()) {
            return null;
        }

        $pendingStatus = \Artwork\Modules\ExternalAccess\Enums\ExternalSubmissionStatus::PENDING;

        return [
            'accesses' => $accesses->map(function ($external) use ($pendingStatus) {
                /** @var \Artwork\Modules\ExternalAccess\Models\ExternalAccess $external */
                $pending = $external->pendingSubmissions()
                    ->where('status', $pendingStatus)
                    ->latest('submitted_at')
                    ->first();

                return [
                    'id' => $external->id,
                    'email' => $external->email,
                    'crm_access_active' => $external->isCrmAccessActive(),
                    'crm_access_expires_at' => $external->crm_access_expires_at?->toIso8601String(),
                    'last_login_at' => $external->last_login_at?->toIso8601String(),
                    'has_pending_submission' => $pending !== null,
                    'pending_submission_id' => $pending?->id,
                    'scopes' => $external->scopes
                        ->filter(fn ($scope) => $scope->valid_to->isFuture())
                        ->sortBy('valid_to')
                        ->map(fn ($scope) => [
                            'id' => $scope->id,
                            'project_id' => $scope->project?->id,
                            'project' => $scope->project?->name,
                            'tab_id' => $scope->projectTab?->id,
                            'tab' => $scope->projectTab?->name,
                            'access_type' => $scope->access_type->value,
                            'valid_to' => $scope->valid_to->toIso8601String(),
                            'last_submitted_at' => $scope->last_submitted_at?->toIso8601String(),
                        ])->values()->all(),
                ];
            })->values()->all(),
        ];
    }
}
