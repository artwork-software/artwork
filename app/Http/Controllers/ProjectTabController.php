<?php

namespace App\Http\Controllers;

use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Comment;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\DisclosureComponents;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\TabTemplates\ProjectTabTemplateCatalog;
use Artwork\Modules\Project\TabTemplates\ProjectTabTemplateService;
use Artwork\Modules\Project\Models\ProjectTabSidebarTab;
use Artwork\Modules\Project\Models\SidebarTabComponent;
use Artwork\Modules\Project\Services\ComponentUsageService;
use Artwork\Modules\Project\Services\ProjectPrintLayoutService;
use Artwork\Modules\Project\Services\ProjectDocumentPlacementService;
use Artwork\Modules\SageApiSettings\Services\SageApiSettingsService;
use Artwork\Modules\Ticketing\Services\TicketingConnectionService;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Inertia\ResponseFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ProjectTabController extends Controller
{
    private const CACHE_TTL = 600; // 10 Minuten
    private const CACHE_KEY_TABS = 'settings_tabs_with_relations';
    // Eigener Key: Tab-Palette enthält im Gegensatz zu den Komponenteneinstellungen auch BI-Felder
    private const CACHE_KEY_COMPONENTS = 'settings_components_not_special_tab_palette';
    private const CACHE_KEY_COMPONENTS_SPECIAL = 'settings_components_special';

    /**
     * Tab-Auswahl im To-do-Listen-Modal (AddEditChecklistModal, einziger Aufrufer): nur Tabs, die die
     * Person sehen darf – in andere lehnt ChecklistController das Anlegen ab (Admins sehen alle).
     */
    public function list(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(ProjectTab::query()
            ->without(['components', 'sidebarTabs'])
            ->visibleForUser($user)
            ->orderBy('order')
            ->get(['id', 'name'])
            // ohne Appends (hasSidebarTabs lüde sonst die Seitenleisten je Tab nach)
            ->map(fn (ProjectTab $tab): array => $tab->only(['id', 'name']))
            ->values());
    }

    public function index(ComponentUsageService $componentUsageService): ResponseFactory|Response
    {
        // Tabs mit allen Relationen cachen (Tab Settings ändern sich selten)
        $tabs = Cache::remember(self::CACHE_KEY_TABS, self::CACHE_TTL, function () {
            return ProjectTab::query()
                ->without(['components', 'sidebarTabs'])
                ->select(['id', 'name', 'order', 'default', 'visible_for_all'])
                ->orderBy('order')
                ->with([
                    'visibleUsers' => function ($q): void {
                        /** @var \Illuminate\Database\Eloquent\Builder $q */
                        $q->select('users.id', 'users.first_name', 'users.last_name');
                    },
                    'visibleDepartments' => function ($q): void {
                        /** @var \Illuminate\Database\Eloquent\Builder $q */
                        $q->select('departments.id', 'departments.name', 'departments.svg_name');
                    },
                    'editingUsers' => function ($q): void {
                        /** @var \Illuminate\Database\Eloquent\Builder $q */
                        $q->select('users.id', 'users.first_name', 'users.last_name');
                    },
                    'editingDepartments' => function ($q): void {
                        /** @var \Illuminate\Database\Eloquent\Builder $q */
                        $q->select('departments.id', 'departments.name', 'departments.svg_name');
                    },

                    // Haupt-Komponenten im Tab
                    'components' => function ($query): void {
                        /** @var \Illuminate\Database\Eloquent\Builder $query */
                        $query
                            ->without(['component', 'disclosureComponents']) // Standard-$with reduzieren
                            ->select(['id', 'project_tab_id', 'component_id', 'order', 'scope', 'note', 'upload_settings'])
                            ->orderBy('order')
                            ->with([
                                // Zugehörige Component minimal laden
                                'component' => function ($q): void {
                                    $q->without(['users', 'departments'])
                                        ->select(['id', 'name', 'type', 'data']);
                                },
                                // Disclosure-Komponenten inkl. zugehöriger Component
                                'disclosureComponents' => function ($q): void {
                                    $q->without(['component'])
                                        ->select(['id', 'disclosure_id', 'component_id', 'order', 'upload_settings'])
                                        ->orderBy('order')
                                        ->with([
                                            'component' => function ($qc): void {
                                                $qc->without(['users', 'departments'])
                                                    ->select(['id', 'name', 'type', 'data']);
                                            },
                                        ]);
                                },
                            ]);
                    },
                    // Sidebar-Tabs und deren Komponenten
                    'sidebarTabs' => function ($query): void {
                        /** @var \Illuminate\Database\Eloquent\Builder $query */
                        $query
                            ->without(['componentsInSidebar'])
                            ->select(['id', 'project_tab_id', 'name', 'order'])
                            ->orderBy('order')
                            ->with([
                                'componentsInSidebar' => function ($q): void {
                                    $q->without(['component'])
                                        ->select(['id', 'project_tab_sidebar_id', 'component_id', 'order'])
                                        ->orderBy('order')
                                        ->with([
                                            'component' => function ($qc): void {
                                                $qc->without(['users', 'departments'])
                                                    ->select(['id', 'name', 'type', 'data']);
                                            },
                                        ]);
                                },
                            ]);
                    },
                ])
                ->get();
        });

        // Komponentenlisten verschlankt und gecacht
        $components = Cache::remember(self::CACHE_KEY_COMPONENTS, self::CACHE_TTL, function () {
            return Component::notSpecial()
                ->without(['users', 'departments'])
                ->select(['id', 'name', 'type', 'data', 'sidebar_enabled', 'special'])
                ->orderBy('type')
                ->orderBy('name')
                ->get()
                ->groupBy('type');
        });

        $componentsSpecial = Cache::remember(self::CACHE_KEY_COMPONENTS_SPECIAL, self::CACHE_TTL, function () {
            return Component::isSpecial()
                ->without(['users', 'departments'])
                ->select(['id', 'name', 'type', 'data', 'sidebar_enabled', 'special'])
                ->orderBy('name')
                ->get();
        });

        // Sage-Rechnungsübersicht nur anbieten, wenn die Sage-Schnittstelle aktiv ist
        // (nach dem Cache gefiltert, damit der Schalter ohne Cache-Flush wirkt)
        if (!app(SageApiSettingsService::class)->isEnabled()) {
            $componentsSpecial = $componentsSpecial
                ->reject(
                    fn (Component $component) => $component->type === ProjectTabComponentEnum::SAGE_INVOICE_OVERVIEW->value
                )
                ->values();
        }

        // Artwork-Tickets nur anbieten, wenn diese Instanz verbunden ist
        if (!app(TicketingConnectionService::class)->isActive()) {
            $componentsSpecial = $componentsSpecial
                ->reject(fn (Component $component) => $component->type === ProjectTabComponentEnum::TICKETING->value)
                ->values();
        }

        return inertia('Settings/ProjectTab/Index', [
            'tabs' => $tabs,
            'components' => $components,
            'componentsSpecial' => $componentsSpecial,
            'componentUsages' => $componentUsageService->getUsages(),
            'tabTemplates' => app(ProjectTabTemplateService::class)->listForUi(),
            // Auswahl für die Upload-Einstellungen der Dateiupload-Komponente
            'documentUploadLimits' => app(ProjectDocumentPlacementService::class)->globalLimits(),
        ]);
    }

    /**
     * Tab aus einer Vorlage anlegen: Ergebnis ist ein ganz normaler Tab mit normalen Komponenten.
     */
    public function applyTemplate(string $template, ProjectTabTemplateService $templateService): RedirectResponse
    {
        if (ProjectTabTemplateCatalog::find($template) === null) {
            abort(404);
        }

        $tab = $templateService->apply($template);

        if (!ProjectTab::query()->where('default', true)->exists()) {
            $tab->update(['default' => true]);
        }

        $this->clearTabSettingsCache();
        Cache::forget(self::CACHE_KEY_COMPONENTS);
        Cache::forget('settings_components_not_special_component_settings');
        ProjectPrintLayoutService::clearComponentCaches();

        return redirect()->back()->with(
            'success',
            __('Tab ":name" has been created from the template.', ['name' => $tab->name]),
        );
    }

    /**
     * Der erste Tab wird sofort zum Standard-Tab: es gibt immer genau einen.
     */
    public function store(Request $request): void
    {
        $data = $this->validatedTab($request);

        $lastOrder = ProjectTab::orderBy('order', 'desc')->first();
        $order = $lastOrder ? $lastOrder->order + 1 : 1;

        /** @var ProjectTab $tab */
        $tab = ProjectTab::create([
            'name' => $data['name'],
            'order' => $order,
            'visible_for_all' => $data['visible_for_all'],
            'default' => !ProjectTab::query()->where('default', true)->exists(),
        ]);

        $this->syncTabVisibility($tab, $data);

        $this->clearTabSettingsCache();
    }

    public function update(Request $request, ProjectTab $projectTab): void
    {
        $data = $this->validatedTab($request, $projectTab);

        $projectTab->update([
            'name' => $data['name'],
            'visible_for_all' => $data['visible_for_all'],
        ]);

        $this->syncTabVisibility($projectTab, $data);

        $this->clearTabSettingsCache();
    }

    /**
     * Der Name muss nur dann eindeutig sein, wenn er neu vergeben oder geändert wird: Tabs mit bereits
     * doppeltem Namen (Altbestand, Vorlagen) lassen sich weiter bearbeiten.
     *
     * @return array{name: string, visible_for_all: bool, visible_user_ids?: array<int, int>,
     *     visible_department_ids?: array<int, int>, editing_user_ids?: array<int, int>,
     *     editing_department_ids?: array<int, int>}
     */
    private function validatedTab(Request $request, ?ProjectTab $projectTab = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'visible_for_all' => ['required', 'boolean'],
            'visible_user_ids' => ['array'],
            'visible_user_ids.*' => ['integer', 'exists:users,id'],
            'visible_department_ids' => ['array'],
            'visible_department_ids.*' => ['integer', 'exists:departments,id'],
            'editing_user_ids' => ['array'],
            'editing_user_ids.*' => ['integer', 'exists:users,id'],
            'editing_department_ids' => ['array'],
            'editing_department_ids.*' => ['integer', 'exists:departments,id'],
        ]);

        $data['name'] = trim($data['name']);
        $data['visible_for_all'] = (bool) $data['visible_for_all'];

        $nameChanged = $projectTab === null
            || mb_strtolower(trim((string) $projectTab->name)) !== mb_strtolower($data['name']);
        $nameTaken = $nameChanged && ProjectTab::query()
            ->when($projectTab !== null, fn ($query) => $query->where('id', '!=', $projectTab->id))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])
            ->exists();

        if ($nameTaken) {
            throw ValidationException::withMessages([
                'name' => __('A tab with this name already exists.'),
            ]);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function syncTabVisibility(ProjectTab $projectTab, array $data): void
    {
        // Bearbeiten-Rechte werden nur geändert, wenn die Anfrage sie mitschickt
        $editingUserIds = array_key_exists('editing_user_ids', $data)
            ? $data['editing_user_ids']
            : $projectTab->editingUsers()->pluck('users.id')->all();
        $editingDepartmentIds = array_key_exists('editing_department_ids', $data)
            ? $data['editing_department_ids']
            : $projectTab->editingDepartments()->pluck('departments.id')->all();
        $projectTab->editingUsers()->sync($editingUserIds);
        $projectTab->editingDepartments()->sync($editingDepartmentIds);

        if (!$data['visible_for_all']) {
            // Wer den Reiter bearbeiten darf, muss ihn auch sehen
            $projectTab->visibleUsers()->sync(
                array_values(array_unique(array_merge($data['visible_user_ids'] ?? [], $editingUserIds)))
            );
            $projectTab->visibleDepartments()->sync(
                array_values(array_unique(array_merge(
                    $data['visible_department_ids'] ?? [],
                    $editingDepartmentIds
                )))
            );

            return;
        }

        $projectTab->visibleUsers()->detach();
        $projectTab->visibleDepartments()->detach();
    }

    /**
     * Der Standard-Tab ist geschützt: erst einen anderen Tab zum Standard machen, dann löschen.
     *
     * @throws ValidationException
     */
    public function destroy(ProjectTab $projectTab): void
    {
        if ($projectTab->default) {
            throw ValidationException::withMessages([
                'tab' => __('The default tab cannot be deleted. Set another tab as default first.'),
            ]);
        }

        // Platzierungen, Tab-Bezug der Inhalte und Tab gemeinsam – ein Abbruch hinterlässt keinen Teilzustand
        DB::transaction(function () use ($projectTab): void {
            // check if tab in ComponentsInTab in scopes and delete them
            $componentsInTabWithTabAsScope = ComponentInTab::whereJsonContains('scope', $projectTab->id)->get();
            // now remove the tab from the scope
            foreach ($componentsInTabWithTabAsScope as $componentInTab) {
                $componentInTab->scope = array_diff($componentInTab->scope, [$projectTab->id]);
                $componentInTab->save();
            }

            // Nur die Platzierungen entfernen: Projektwerte hängen an (project_id, component_id) und gehören der
            // Komponente, die in anderen Tabs/Ordnern/der Sidebar weiter platziert sein kann. Werte werden
            // ausschließlich beim Löschen der Komponente selbst (Komponenteneinstellungen) entfernt.
            $projectTab->components()->delete();

            // Inhalte eines für alle sichtbaren Tabs bleiben für alle sichtbar („ohne Tab“). Inhalte eines
            // eingeschränkten Tabs behalten die alte tab_id und sind danach nur noch für Admins sichtbar,
            // damit sie nicht über „Alle Kommentare/Checklisten/Dokumente“ für alle frei werden.
            if ($projectTab->visible_for_all) {
                foreach ([Comment::class, Checklist::class, ProjectFile::class] as $model) {
                    $model::withTrashed()->where('tab_id', $projectTab->id)->update(['tab_id' => null]);
                }
            }

            $projectTab->delete();
        });

        $this->clearTabSettingsCache();
    }

    public function updateComponentOrder(ProjectTab $projectTab, Request $request): void
    {
        // Ohne Liste lief foreach auf null und endete in einem 500er
        $request->validate([
            'components' => ['required', 'array'],
            'components.*.id' => ['required', 'integer'],
        ]);

        $order = 1;
        foreach ($request->input('components') as $component) {
            ComponentInTab::where('id', $component['id'])->where('project_tab_id', $projectTab->id)->update([
                'order' => $order,
            ]);
            $order++;
        }

        $this->clearTabSettingsCache();
    }

    public function addComponent(ProjectTab $projectTab, Request $request): void
    {
        $this->validateComponentPlacement($request);

        $order = $request->input('order');
        ComponentInTab::where('project_tab_id', $projectTab->id)->where('order', '>=', $order)->increment('order');
        $projectTab->components()->create([
            'component_id' => $request->input('component_id'),
            'order' => $request->input('order'),
        ]);

        $this->clearTabSettingsCache();
    }

    public function removeComponent(ProjectTab $projectTab, Request $request): void
    {
        $projectTab->components()->where('id', $request->input('component_id'))->delete();

        $this->clearTabSettingsCache();
    }

    public function reorder(Request $request): void
    {
        // Ohne Liste lief foreach auf null und endete in einem 500er
        $request->validate([
            'components' => ['required', 'array'],
            'components.*.id' => ['required', 'integer'],
        ]);

        DB::transaction(function () use ($request): void {
            $order = 1;
            foreach ($request->input('components') as $component) {
                ProjectTab::where('id', $component['id'])->update([
                    'order' => $order,
                ]);
                $order++;
            }
        });

        $this->clearTabSettingsCache();
    }

    public function addComponentSidebar(ProjectTabSidebarTab $projectTabSidebarTab, Request $request)
    {
        $validated = $request->validate([
            'component_id' => 'required|exists:components,id',
            'order' => 'required|integer|min:1',
        ]);

        try {
            // Prüfe ob die Komponente bereits in diesem Sidebar-Tab existiert
            $exists = SidebarTabComponent::where('project_tab_sidebar_id', $projectTabSidebarTab->id)
                ->where('component_id', $validated['component_id'])
                ->exists();

            if ($exists) {
                return redirect()
                    ->back()
                    ->withErrors(['error' => 'Diese Komponente ist bereits im Sidebar-Tab vorhanden']);
            }

            // Prüfe ob die Komponente Sidebar-fähig ist
            $component = Component::find($validated['component_id']);
            if (!$component->sidebar_enabled) {
                return redirect()
                    ->back()
                    ->withErrors(['error' => 'Diese Komponente kann nicht in die Sidebar gelegt werden']);
            }

            // Prüfe ob es sich um eine Ordnerkomponente handelt
            if ($component->type === 'DisclosureComponent') {
                return redirect()
                    ->back()
                    ->withErrors(['error' => 'Ordnerkomponenten können nicht in die Sidebar gelegt werden']);
            }

            // Verschiebe alle Komponenten mit höherer Order um 1 nach oben
            $order = $validated['order'];
            SidebarTabComponent::where('project_tab_sidebar_id', $projectTabSidebarTab->id)
                ->where('order', '>=', $order)
                ->increment('order');

            // Erstelle die neue Komponente
            $projectTabSidebarTab->componentsInSidebar()->create([
                'component_id' => $validated['component_id'],
                'order' => $order,
            ]);

            $this->clearTabSettingsCache();

            return redirect()->back()->with('success', 'Komponente erfolgreich zur Sidebar hinzugefügt');
        } catch (\Exception $e) {
            Log::error('Fehler beim Hinzufügen der Komponente zur Sidebar: ' . $e->getMessage());
            return redirect()->back()->withErrors(['error' => 'Fehler beim Hinzufügen der Komponente zur Sidebar']);
        }
    }

    public function addComponentWithScopes(ProjectTab $projectTab, Request $request): void
    {
        $this->validateComponentPlacement($request);
        $request->validate([
            'scope' => ['nullable', 'array'],
            'scope.*' => ['integer'],
        ]);

        $order = $request->input('order');
        ComponentInTab::where('project_tab_id', $projectTab->id)->where('order', '>=', $order)->increment('order');
        $projectTab->components()->create([
            'component_id' => $request->input('component_id'),
            'order' => $request->input('order'),
            'scope' => $request->input('scope'),
        ]);

        $this->clearTabSettingsCache();
    }

    /**
     * Legt den Standard-Tab fest. Es gibt immer genau einen: der bisherige verliert das Kennzeichen,
     * abwählen ohne Ersatz ist nicht möglich.
     */
    public function updateDefault(ProjectTab $projectTab): void
    {
        DB::transaction(function () use ($projectTab): void {
            ProjectTab::query()
                ->where('default', true)
                ->where('id', '!=', $projectTab->id)
                ->update(['default' => false]);
            $projectTab->update(['default' => true]);
        });

        $this->clearTabSettingsCache();
    }

    public function updateComponentNote(ComponentInTab $componentInTab, Request $request): void
    {
        $request->validate(['note' => ['nullable', 'string', 'max:65535']]);

        $componentInTab->update($request->only('note'));

        $this->clearTabSettingsCache();
    }

    public function updateComponentScope(ComponentInTab $componentInTab, Request $request): void
    {
        // Das Frontend erwartet eine Liste von Tab-IDs, ein Text als Scope brach die Einstellungsseite
        $request->validate([
            'scope' => ['nullable', 'array'],
            'scope.*' => ['integer'],
        ]);

        $componentInTab->update([
            'scope' => $request->input('scope', []),
        ]);

        $this->clearTabSettingsCache();
    }

    /**
     * Einstellungen eines Upload-Bereichs der Dateiupload-Komponente (Tab-Platzierung).
     */
    public function updateUploadSettings(
        ComponentInTab $componentInTab,
        Request $request,
        ProjectDocumentPlacementService $placementService,
    ): RedirectResponse {
        $this->assertDocumentsPlacement($componentInTab->component);
        $componentInTab->update(['upload_settings' => $this->validatedUploadSettings($request, $placementService)]);

        $this->clearTabSettingsCache();

        return redirect()->back();
    }

    /**
     * Einstellungen eines Upload-Bereichs der Dateiupload-Komponente (Platzierung in einem Ordner).
     */
    public function updateFolderUploadSettings(
        DisclosureComponents $disclosureComponent,
        Request $request,
        ProjectDocumentPlacementService $placementService,
    ): RedirectResponse {
        $this->assertDocumentsPlacement($disclosureComponent->component);
        $disclosureComponent->update(['upload_settings' => $this->validatedUploadSettings($request, $placementService)]);

        $this->clearTabSettingsCache();

        return redirect()->back();
    }

    private function assertDocumentsPlacement(?Component $component): void
    {
        if ($component?->type !== ProjectTabComponentEnum::PROJECT_DOCUMENTS->value) {
            throw ValidationException::withMessages(['component' => __('validation.in', ['attribute' => 'component'])]);
        }
    }

    /**
     * @return array{allowed_extensions: list<string>, max_file_size_mb: int|null, max_files: int|null}
     */
    private function validatedUploadSettings(Request $request, ProjectDocumentPlacementService $placementService): array
    {
        $validated = $request->validate([
            'allowed_extensions' => ['present', 'array'],
            'allowed_extensions.*' => ['string', 'max:20'],
            'max_file_size_mb' => ['nullable', 'integer', 'min:1'],
            'max_files' => ['nullable', 'integer', 'min:1'],
        ]);

        // nur innerhalb der globalen Freigaben
        return $placementService->normalizeSettings($validated);
    }

    public function addDisclosureComponent(Request $request): void
    {
        $this->assertPlaceableInFolder($request);

        // Verschiebe alle bestehenden Elemente mit gleicher oder größerer Order nach oben
        DisclosureComponents::where('disclosure_id', $request->get('disclosure_id'))
            ->where('order', '>=', $request->get('order'))
            ->increment('order');

        // Erst danach das neue Element mit der übergebenen Order einfügen
        DisclosureComponents::create([
            'component_id' => $request->get('component_id'),
            'disclosure_id' => $request->get('disclosure_id'),
            'order' => $request->get('order'),
        ]);

        $this->clearTabSettingsCache();
    }

    public function addDisclosureComponentWithScopes(Request $request): void
    {
        $this->assertPlaceableInFolder($request);

        // Verschiebe alle bestehenden Elemente mit gleicher oder größerer Order nach oben
        DisclosureComponents::where('disclosure_id', $request->get('disclosure_id'))
            ->where('order', '>=', $request->get('order'))
            ->increment('order');

        // Erst danach das neue Element mit der übergebenen Order und Scope einfügen
        DisclosureComponents::create([
            'component_id' => $request->get('component_id'),
            'disclosure_id' => $request->get('disclosure_id'),
            'order' => $request->get('order'),
            'scope' => $request->get('scope'),
        ]);

        $this->clearTabSettingsCache();
    }

    /**
     * Ziel muss ein Ordner sein, und Ordner/große Layout-Komponenten dürfen nicht hinein – bisher
     * nur im Frontend geprüft.
     */
    private function assertPlaceableInFolder(Request $request): void
    {
        $request->validate([
            'component_id' => ['required', 'integer', 'exists:components,id'],
            'disclosure_id' => ['required', 'integer', 'exists:components,id'],
            'order' => ['required', 'integer', 'min:0'],
        ]);

        $types = Component::query()
            ->whereKey([$request->integer('component_id'), $request->integer('disclosure_id')])
            ->pluck('type', 'id');
        $componentType = ProjectTabComponentEnum::tryFrom((string) $types[$request->integer('component_id')]);

        if ($types[$request->integer('disclosure_id')] !== ProjectTabComponentEnum::DISCLOSURE_COMPONENT->value) {
            throw ValidationException::withMessages([
                'disclosure_id' => __('validation.exists', ['attribute' => 'disclosure_id']),
            ]);
        }
        if ($componentType !== null && !$componentType->canBePlacedInFolder()) {
            throw ValidationException::withMessages([
                'component_id' => __('This component cannot be placed inside a folder'),
            ]);
        }
    }

    public function removeComponentFormDisclosure(Request $request): void
    {
        // Doppelklick bzw. schon entfernter Eintrag: kein 500 (find()->delete() auf null)
        DisclosureComponents::query()->find($request->integer('id'))?->delete();

        $this->clearTabSettingsCache();
    }

    /**
     * Fehlende oder unbekannte Komponenten liefen bisher als 500er in die Datenbank.
     */
    private function validateComponentPlacement(Request $request): void
    {
        $request->validate([
            'component_id' => ['required', 'integer', 'exists:components,id'],
            'order' => ['required', 'integer', 'min:1'],
        ]);
    }

    /**
     * Invalidiert alle Tab-Settings-bezogenen Caches
     */
    private function clearTabSettingsCache(): void
    {
        Cache::forget(self::CACHE_KEY_TABS);
        Cache::forget(self::CACHE_KEY_COMPONENTS);
        Cache::forget(self::CACHE_KEY_COMPONENTS_SPECIAL);
        ComponentUsageService::clearCache();
    }
}
