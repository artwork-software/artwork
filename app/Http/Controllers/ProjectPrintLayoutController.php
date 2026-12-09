<?php

namespace App\Http\Controllers;

use Artwork\Modules\ArtistResidency\Enums\TypOfRoom;
use Artwork\Modules\BusinessIntelligence\Services\BiProjectMetricsService;
use Artwork\Modules\Checklist\Http\Resources\ChecklistIndexResource;
use Artwork\Modules\Checklist\Services\ChecklistService;
use Artwork\Modules\Contract\Models\Contract;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\Event\Http\Resources\MinimalCalendarEventResource;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\InternalIssue\Models\InternalIssue;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectComponentValue;
use Artwork\Modules\Project\Models\ProjectCreateSettings;
use Artwork\Modules\Project\Models\ProjectState;
use Artwork\Modules\Project\Http\Requests\StoreProjectPrintLayoutRequest;
use Artwork\Modules\Project\Http\Requests\UpdateProjectPrintLayoutRequest;
use Artwork\Modules\Project\Models\PrintLayoutComponents;
use Artwork\Modules\Project\Models\ProjectPrintLayout;
use Artwork\Modules\Project\Services\ProjectPrintLayoutService;
use Artwork\Modules\Project\Support\PrintLayoutAppearance;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\ProjectComponentCrmContact;
use Artwork\Modules\Project\Services\ProjectComponentCrmContactService;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Services\ProjectComponentVisibilityService;
use Artwork\Modules\Project\Services\ProjectTabDocumentService;
use Artwork\Modules\Project\Services\ProjectTabService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\ServiceProvider\Enums\ServiceProviderTypes;
use Artwork\Modules\ServiceProvider\Models\ServiceProvider;
use Artwork\Modules\User\Services\UserService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use stdClass;

class ProjectPrintLayoutController extends Controller
{
    public function __construct(
        private readonly ProjectPrintLayoutService $projectService,
        private readonly ProjectTabService $projectTabService,
        private readonly UserService $userService,
        private readonly BiProjectMetricsService $biProjectMetricsService,
        private readonly ProjectComponentVisibilityService $projectComponentVisibilityService,
        private readonly ProjectTabDocumentService $projectTabDocumentService,
    ) {
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // Single source of truth: only offer component types that actually have a
        // print renderer + backend data (see ProjectTabComponentEnum::PRINTABLE).
        // Replaces the fragile hardcoded ID exclusion list, whose IDs differ per
        // installation. Cache keys bumped to _v2 to drop any stale cached lists.
        $printable = ProjectTabComponentEnum::printableValues();

        // Komponentenlisten verschlankt und gecacht (10 Minuten)
        $components = Cache::remember(
            ProjectPrintLayoutService::CACHE_KEY_COMPONENTS_NOT_SPECIAL,
            600,
            function () use ($printable) {
                return Component::notSpecial()
                    ->without(['users', 'departments'])
                    ->whereIn('type', $printable)
                    ->select(['id', 'name', 'type', 'data', 'special', 'sidebar_enabled'])
                    ->orderBy('type')
                    ->orderBy('name')
                    ->get()
                    ->groupBy('type');
            }
        );

        $componentsSpecial = Cache::remember(
            ProjectPrintLayoutService::CACHE_KEY_COMPONENTS_SPECIAL,
            600,
            function () use ($printable) {
                return Component::isSpecial()
                    ->without(['users', 'departments'])
                    ->whereIn('type', $printable)
                    ->select(['id', 'name', 'type', 'data', 'special', 'sidebar_enabled'])
                    ->orderBy('name')
                    ->get();
            }
        );

        $allComponents = Cache::remember(
            ProjectPrintLayoutService::CACHE_KEY_ALL_COMPONENTS,
            600,
            function () use ($printable) {
                return Component::query()
                    ->without(['users', 'departments'])
                    ->whereIn('type', $printable)
                    ->select(['id', 'name', 'type', 'data', 'special', 'sidebar_enabled'])
                    ->orderBy('type')
                    ->orderBy('name')
                    ->get();
            }
        );

        return Inertia::render('Settings/ProjectPrintLayout/Index', [
            'components' => $components,
            'componentsSpecial' => $componentsSpecial,
            'layouts' => $this->projectService->getProjectPrintLayouts(),
            'allComponents' => $allComponents,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): void
    {
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProjectPrintLayoutRequest $request): void
    {
        $this->projectService->storeProjectPrintLayout($request->validated());
    }

    /**
     * Display the specified resource.
     */
    public function show(Project $project, ProjectPrintLayout $projectPrintLayout): \Inertia\Response
    {
        /** @var \Artwork\Modules\User\Models\User $user */
        $user = Auth::user();

        // Deaktivierte Layouts stehen im Projekt nicht zur Auswahl; nur wer Drucklayouts
        // verwaltet, darf sie (zum Testen) weiterhin aufrufen.
        abort_unless(
            $projectPrintLayout->is_active || $user->can(PermissionEnum::PROJECT_SETTINGS_UPDATE->value),
            404
        );

        $projectPrintLayout->load([
            'headerComponents',
            'bodyComponents',
            'footerComponents',
            'headerComponents.component',
            'bodyComponents.component',
            'footerComponents.component',
            'components.component',
        ]);
        $this->removeComponentsHiddenFromUser($projectPrintLayout, $user);
        $loadedProjectInformation = [];
        $projectComponents = collect([$project])->map(function ($project) use (
            $projectPrintLayout,
            $user
        ) {
            /** @var Project $project */
            $projectData = new stdClass(); // needed for the ProjectShowHeaderComponent
            $projectData->id = $project->id;
            $projectData->firstTabId = $this->projectTabService->getFirstProjectTabId();
            $projectData->project_managers = $project->managerUsers;
            $projectData->write_auth = $project->writeUsers;
            $projectData->delete_permission_users = $project->delete_permission_users;
            $projectData->projectGroups = $project->groups;
            // Für Titelblock und Fenstertitel immer vorhanden, nicht nur mit platzierter Titelkomponente
            $projectData->title = $project->name;
            $projectData->key_visual_path = $project->key_visual_path;
            $projectData->is_group = $project->is_group;
            $projectData->projectsOfGroup = $project->projectsOfGroup()->get();
            // Projektwerte aller Komponenten des Layouts in einer Abfrage statt je Komponente
            $componentValues = ProjectComponentValue::query()
                ->where('project_id', $project->id)
                ->whereIn('component_id', $projectPrintLayout->components->pluck('component_id'))
                ->get()
                ->keyBy('component_id');
            foreach ($projectPrintLayout->components as $component) {
                /** @var Component|null $componentFullData */
                $componentFullData = $component->component;
                if ($componentFullData === null) {
                    // Komponente inzwischen gelöscht: Platzierung überspringen statt Null-Zugriff
                    continue;
                }
                switch ($componentFullData->type) {
                    case ProjectTabComponentEnum::PROJECT_TITLE->value:
                        $projectData->title = $project->name;
                        $projectData->key_visual_path = $project->key_visual_path;
                        $projectData->is_group = $project->is_group;
                        break;
                    case ProjectTabComponentEnum::PROJECT_STATUS->value:
                        $projectData->state = ProjectState::find($project->state);
                        break;
                    case ProjectTabComponentEnum::PROJECT_GROUP->value:
                        $projectData->group = $project->groups;
                        $projectData->is_group = $project->is_group;
                        break;
                    case ProjectTabComponentEnum::PROJECT_TEAM->value:
                        $projectData->team = $project->users;
                        $projectData->teamCrmContacts = app(ProjectCreateSettings::class)->crm_contacts_in_team
                            ? $project->teamCrmContacts()->with('contactType')->get()
                            : collect();
                        break;
                    case ProjectTabComponentEnum::PROJECT_ATTRIBUTES->value:
                        $categories = $project->categories;
                        $genres = $project->genres;
                        $sectors = $project->sectors;
                        $projectData->attributes = [
                            'Categories' => $categories,
                            'Genres' => $genres,
                            'Sectors' => $sectors
                        ];
                        break;
                    case ProjectTabComponentEnum::RELEVANT_DATES_FOR_SHIFT_PLANNING->value:
                        $projectData->shift_relevant_event_types = $project->shiftRelevantEventTypes;
                        break;
                    case ProjectTabComponentEnum::SHIFT_CONTACT_PERSONS->value:
                        $projectData->shift_contact = $project->shift_contact;
                        break;
                    case ProjectTabComponentEnum::GENERAL_SHIFT_INFORMATION->value:
                        $projectData->shift_description = $project->shift_description;
                        break;
                    case ProjectTabComponentEnum::SHIFT_TAB->value:
                        $shifts = $project->shifts()
                            // users/freelancer/serviceProvider/committedBy kamen vorher über das
                            // (entfernte) globale $with des Shift-Models in den Payload
                            ->with(['craft', 'room', 'users', 'freelancer', 'serviceProvider', 'committedBy'])
                            ->orderBy('start_date')
                            ->orderBy('start')
                            ->get();
                        // time_span_label is a computed accessor, not in $appends
                        $shifts->each->append('time_span_label');
                        $projectData->shifts = $shifts;
                        break;
                    case ProjectTabComponentEnum::PROJECT_BUDGET_DEADLINE->value:
                        $projectData->budget_deadline = $project->budget_deadline ?
                            Carbon::parse($project->budget_deadline)->translatedFormat('D, d F Y') : null;
                        break;
                    case ProjectTabComponentEnum::BUDGET_INFORMATIONS->value:
                        $projectData->cost_center = $project->costCenter;
                        $projectData->gema = $project->gema;
                        $projectData->cost_center_description = $project->cost_center_description;
                        break;
                    case ProjectTabComponentEnum::BULK_EDIT->value:
                        $eventsUnSorted = $project->events()->without([
                            'series',
                            'event_type',
                            'subEvents',
                            'creator',
                            'status'
                        ])
                            // Planungstermine nur mit Planungskalender-Recht (wie die Terminliste im Tab)
                            ->visiblePlanningFor($this->userService->getAuthUser())
                            ->get()->map(
                        /** @return array<string, mixed> */
                            function (Event $event): array {
                                return array_merge(
                                    $event->toArray(),
                                    MinimalCalendarEventResource::make($event)->resolve()
                                );
                            }
                        );

                        $userBulkSortId = (int)$this->userService->getAuthUser()->getAttribute('bulk_sort_id');
                        $eventsSorted = $eventsUnSorted;

                        // userBulkSortId = 1 sort by room name asc
                        switch ($userBulkSortId) {
                            case 1:
                                $eventsSorted = $eventsUnSorted->sortBy('roomName');
                                break;
                            case 2:
                                // sort by event type name asc
                                $eventsSorted = $eventsUnSorted->sortBy('eventTypeName');
                                break;
                            case 3:
                                // sort by start time asc
                                $eventsSorted = $eventsUnSorted->sortBy('startTime');
                                break;
                        }
                        $eventsSorted = $eventsSorted->values();
                        $projectData->events = $eventsSorted;
                        $projectData->event_types = EventType::all();
                        $projectData->rooms = Room::all();
                        $projectData->event_statuses = EventStatus::all();
                        break;
                    case ProjectTabComponentEnum::ARTIST_RESIDENCIES->value:
                        $projectData->artist_residencies = $project->artistResidencies()
                            ->with(['accommodation'])->get();
                        break;
                    case ProjectTabComponentEnum::BUSINESS_INTELLIGENCE->value:
                        $projectData->bi_data = $project->biData;
                        break;
                    case ProjectTabComponentEnum::BI_KEY_FIGURES->value:
                        $tickets = $this->biProjectMetricsService->soldTickets($project);
                        $capacity = $this->biProjectMetricsService->seatsCapacity($project);
                        $projectData->bi_key_figures = [
                            'visitors' => $this->biProjectMetricsService->visitors($project),
                            'revenue' => $this->biProjectMetricsService->revenue($project),
                            'occupancy' => $this->biProjectMetricsService->occupancyRate($tickets, $capacity),
                        ];
                        break;
                    case ProjectTabComponentEnum::PROJECT_PERIOD->value:
                        // Derived from the project's events (event types flagged
                        // relevant_for_project_period, falling back to all events).
                        $projectData->project_period = $project->first_and_last_event_date;
                        break;
                    case ProjectTabComponentEnum::PROJECT_ALL_DOCUMENTS->value:
                        // wie "Alle Dokumente" im Projekt: nur Dateien aus Tabs, die die Person sieht
                        $projectData->project_files_all = $this->projectTabDocumentService
                            ->loadVisibleDocuments($project, $user);
                        break;
                    case ProjectTabComponentEnum::COMMENT_ALL_TAB->value:
                        $commentsQuery = $project->comments()
                            ->with('user')
                            ->orderBy('created_at', 'DESC');
                        $this->projectComponentVisibilityService->constrainToVisibleTabs($commentsQuery, $user);
                        $projectData->comments_all = $commentsQuery->get();
                        break;

                    case ProjectTabComponentEnum::CHECKLIST_ALL->value:
                        // change user checklist style temporary to kanban style
                        Inertia::share([
                            'user' => array_merge(session('user', []), ['checklist_style' => 'kanban'])
                        ]);
                        // canSeeTab wie constrainToVisibleTabs: Admins sehen auch Checklisten gelöschter Tabs
                        $checklists = $project->checklists->filter(
                            fn ($checklist) => $checklist->tab_id === null ||
                                $this->projectComponentVisibilityService->canSeeTab($user, $checklist->tab_id)
                        );
                        $projectData->opened_checklists = $checklists->pluck('id');
                        $userId = Auth::id();
                        $projectData->public_all_checklists = ChecklistIndexResource::collection(
                            $checklists
                                ->where('private', false)
                                ->filter(function ($checklist) use ($userId) {
                                    $isInChecklistUsers = $checklist->users->contains('id', $userId);
                                    $isInTaskUsers = $checklist->tasks->contains(function ($task) use ($userId) {
                                        return $task->task_users->contains('id', $userId);
                                    });
                                    $isCreator = $checklist->user_id === $userId;
                                    return $isInChecklistUsers || $isInTaskUsers || $isCreator;
                                })
                        )->resolve();
                        $projectData->private_all_checklists = ChecklistIndexResource::collection(
                            $checklists
                                ->where('private', true)
                                ->filter(function ($checklist) use ($userId) {
                                    $isInChecklistUsers = $checklist->users->contains('id', $userId);
                                    $isInTaskUsers = $checklist->tasks->contains(function ($task) use ($userId) {
                                        return $task->task_users->contains('id', $userId);
                                    });
                                    $isCreator = $checklist->user_id === $userId;
                                    return $isInChecklistUsers || $isInTaskUsers || $isCreator;
                                })
                        )->resolve();
                        break;
                    case ProjectTabComponentEnum::ARTIST_NAME_DISPLAY->value:
                        // Freitext plus verknüpfte CRM-Künstler*innen
                        $projectData->artists = $project->artistDisplayText();
                        break;
                    case ProjectTabComponentEnum::PROJECT_BASIC_DATA_DISPLAY->value:
                        $projectData->basic_data = [
                            'name' => $project->name,
                            'artists' => $project->artistDisplayText(),
                            'description' => $project->description,
                            'number_of_participants' => $project->number_of_participants,
                            'state' => ProjectState::find($project->state),
                            'categories' => $project->categories,
                            'genres' => $project->genres,
                            'sectors' => $project->sectors,
                        ];
                        break;
                    case ProjectTabComponentEnum::PROJECT_COST_CENTER_DISPLAY->value:
                        $projectData->cost_center = $project->costCenter;
                        break;
                    case ProjectTabComponentEnum::PROJECT_MATERIAL_ISSUE_COMPONENT->value:
                        // Internal material issues (Materialausgaben) are InternalIssue
                        // records linked by project_id — NOT contracts (the old
                        // contracts.is_material_issue column no longer exists).
                        $projectData->material_issues = [
                            'internal' => InternalIssue::query()
                                ->where('project_id', $project->id)
                                ->orderBy('start_date')
                                ->get(),
                        ];
                        break;
                    case ProjectTabComponentEnum::PROJECT_CONTRACTS_DOCUMENTS->value:
                        // wie im Projekt-Tab: nur Verträge, die die Person laut ContractPolicy öffnen darf
                        $projectData->contracts_documents = $project->contracts
                            ->filter(fn (Contract $contract): bool => $user->can('view', $contract))
                            ->values();
                        break;
                    case ProjectTabComponentEnum::CRM_CONTACT_LIST->value:
                        // Kontakte der Liste mit den Feldern, die die druckende Person sehen darf
                        $projectData->crm_contact_lists[$componentFullData->id] = $this->crmContactListPrintData(
                            $project,
                            $componentFullData,
                        );
                        break;
                }



                if (!$componentFullData->special) {
                    $projectData->{$componentFullData->type}[$componentFullData->id] =
                        $componentValues->get($componentFullData->id) ?? $componentFullData->data;
                }
            }

            return $projectData;
        });

        return Inertia::render('Projects/ProjectPrintLayoutWindow', [
            'project' => $projectComponents[0],
            'layout' => $projectPrintLayout,
            'appearance' => PrintLayoutAppearance::normalize($projectPrintLayout->appearance),
            'components' => Component::query()
                ->whereIn('id', $projectPrintLayout->components->pluck('component_id'))
                ->get(),
            'loadedProjectInformation' => $loadedProjectInformation
        ]);
    }

    /**
     * Druck folgt derselben Sichtregel wie die Projektansicht: Komponenten mit
     * "Sehen dürfen nur die Folgenden" und Komponenten, die nur in für die Person unsichtbaren Tabs
     * liegen, werden samt Werten weggelassen (die Zelle bleibt leer).
     */
    private function removeComponentsHiddenFromUser(ProjectPrintLayout $projectPrintLayout, User $user): void
    {
        // Gesammelt geprüft: canSeeInProject je Komponente kostete ~5 Abfragen pro Baustein
        $visibleComponentIds = $this->projectComponentVisibilityService->visibleInProjectComponentIds(
            $user,
            $projectPrintLayout->components->pluck('component')
        );

        foreach (['components', 'headerComponents', 'bodyComponents', 'footerComponents'] as $relation) {
            $projectPrintLayout->setRelation(
                $relation,
                $projectPrintLayout->{$relation}
                    ->filter(fn (PrintLayoutComponents $placement) => $visibleComponentIds
                        ->contains($placement->component_id))
                    ->values()
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function crmContactListPrintData(Project $project, Component $component): array
    {
        /** @var \Artwork\Modules\User\Models\User $user */
        $user = auth()->user();
        $service = app(ProjectComponentCrmContactService::class);
        $visiblePropertyIds = app(CrmPropertyGroupService::class)->visiblePropertyIdsFor($user);

        return $service->entries($project, $component)
            ->map(fn (ProjectComponentCrmContact $entry) => $service->serializeEntry(
                $entry,
                $visiblePropertyIds,
                $user,
                false,
            ))
            ->values()
            ->all();
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateProjectPrintLayoutRequest $request, ProjectPrintLayout $projectPrintLayout): void
    {
        if ($projectPrintLayout->exists) {
            $projectPrintLayout->update($request->safe()->except(['id']));
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ProjectPrintLayout $projectPrintLayout): void
    {
        // first remove all components
        $projectPrintLayout->components()->delete();
        $projectPrintLayout->delete();
    }

    public function addComponent(ProjectPrintLayout $projectPrintLayout, Request $request): void
    {
        // Ohne Validierung endeten fehlende Komponenten als 500er und beliebige Bereiche als Datenmüll
        $validated = $request->validate([
            'component_id' => ['required', 'integer', 'exists:components,id'],
            'type' => ['required', 'string', Rule::in(ProjectPrintLayoutService::SECTIONS)],
            'row' => ['required', 'integer', 'min:1'],
            'col' => ['required', 'integer', 'min:1'],
            'insert_row' => ['sometimes', 'boolean'],
        ]);

        $this->projectService->addComponent(
            $projectPrintLayout,
            Component::query()->findOrFail($validated['component_id']),
            $validated['type'],
            (int) $validated['row'],
            (int) $validated['col'],
            $request->boolean('insert_row'),
        );
    }

    public function destroyComponent(PrintLayoutComponents $printLayoutComponent): void
    {
        $this->projectService->removeComponent($printLayoutComponent);
    }

    public function moveComponent(PrintLayoutComponents $printLayoutComponent, Request $request): void
    {
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(ProjectPrintLayoutService::SECTIONS)],
            'row' => ['required', 'integer', 'min:1'],
            'col' => ['required', 'integer', 'min:1'],
            'insert_row' => ['sometimes', 'boolean'],
        ]);

        $this->projectService->moveComponent(
            $printLayoutComponent,
            $validated['type'],
            (int) $validated['row'],
            (int) $validated['col'],
            $request->boolean('insert_row'),
        );
    }

    /**
     * Speichert das Erscheinungsbild (Farbe, Schrift, Stil, Seite). Unbekannte Werte fallen auf den Standard zurück.
     */
    public function updateAppearance(ProjectPrintLayout $projectPrintLayout, Request $request): void
    {
        $validated = $request->validate(PrintLayoutAppearance::rules());

        $projectPrintLayout->update([
            'appearance' => PrintLayoutAppearance::normalize($validated['appearance']),
        ]);
    }

    /**
     * Tauscht eine Zeile des Hauptteils mit ihrer Nachbarzeile (Reihenfolge ohne Drag & Drop).
     */
    public function moveRow(ProjectPrintLayout $projectPrintLayout, Request $request): void
    {
        $validated = $request->validate([
            'row' => ['required', 'integer', 'min:1'],
            'direction' => ['required', 'string', Rule::in(['up', 'down'])],
        ]);

        $this->projectService->moveBodyRow($projectPrintLayout, (int) $validated['row'], $validated['direction']);
    }

    public function updateHeaderNote(Request $request, ProjectPrintLayout $projectPrintLayout): void
    {
        $projectPrintLayout->update([
            'notes' => [
                'header' => collect($request->input('header_note', [])),
                'footer' => collect($request->input('footer_note', [])),
            ]
        ]);
    }
}
