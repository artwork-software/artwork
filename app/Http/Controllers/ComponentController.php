<?php

namespace App\Http\Controllers;

use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Http\Requests\StoreComponentRequest;
use Artwork\Modules\Project\Http\Requests\UpdateComponentRequest;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Services\ComponentSelectionModeService;
use Artwork\Modules\Project\Services\ProjectArtistService;
use Artwork\Modules\Project\Services\ComponentUsageService;
use Artwork\Modules\Project\Services\ProjectPrintLayoutService;
use Artwork\Modules\SageApiSettings\Services\SageApiSettingsService;
use Artwork\Modules\Ticketing\Services\TicketingConnectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class ComponentController extends Controller
{
    public function index(ComponentUsageService $componentUsageService): Response
    {
        $tabComponentTypes = ProjectTabComponentEnum::getValues();
        // Komponentenlisten verschlankt und gecacht (10 Minuten)
        // Users und Departments werden nicht mehr eager geladen - stattdessen lazy loading beim Öffnen des Edit-Modals
        // Performance-Optimierung: $with-Array im Component Model wurde geleert, daher kein ->without() mehr nötig
        // Eigener Key: hier ohne BI-Felder (die verwaltet BiComponentSettingsController),
        // die Tab-Palette (settings_components_not_special_tab_palette) enthält sie dagegen
        $components = Cache::remember('settings_components_not_special_component_settings', 600, static function () {
            return Component::notSpecial()
                ->where('is_bi_field', false)
                ->select(['id', 'name', 'type', 'data', 'special', 'sidebar_enabled', 'permission_type'])
                ->orderBy('type')
                ->orderBy('name')
                ->get()
                ->groupBy('type');
        });

        $componentsSpecial = Cache::remember('settings_components_special', 600, static function () {
            return Component::isSpecial()
                ->select(['id', 'name', 'type', 'data', 'special', 'sidebar_enabled', 'permission_type'])
                ->orderBy('name')
                ->get();
        });

        // Sage-Rechnungsübersicht nur zeigen, wenn die Sage-Schnittstelle aktiv ist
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

        return Inertia::render('Settings/ComponentManagement/Index', [
            'components' => $components,
            'componentsSpecial' => $componentsSpecial,
            'tabComponentTypes' => $tabComponentTypes,
            'componentUsages' => $componentUsageService->getUsages()
        ]);
    }

    /**
     * Show a single component with its users and departments relations.
     * Used for lazy-loading when editing a component.
     */
    public function show(Component $component): JsonResponse
    {
        // Load relations only when needed (on-demand for edit modal)
        $component->load(['users', 'departments']);

        return response()->json($component);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreComponentRequest $request): void
    {
        /** @var Component $component */
        $component = Component::create([
            'name' => $request->name,
            'type' => $request->type,
            'data' => $request->input('data') ?? [],
            'permission_type' => $request->input('permission_type'),
            'edit_without_project_write' => $request->boolean('edit_without_project_write'),
            'special' => false,
            'sidebar_enabled' => true
        ]);

        foreach ($request->input('users') ?? [] as $user) {
            $component->users()->attach($user['user_id'], ['can_write' => $user['can_write'] ?? null]);
        }

        foreach ($request->input('departments') ?? [] as $department) {
            $component->departments()->attach(
                $department['department_id'],
                ['can_write' => $department['can_write'] ?? null]
            );
        }

        // Cache invalidieren, damit neue Komponenten sichtbar werden (Einstellungen + Tab-Palette)
        Cache::forget('settings_components_not_special_component_settings');
        Cache::forget('settings_components_not_special_tab_palette');
        Cache::forget('settings_components_special');
        // Verwendungs-Cache leeren (Ordner-Label kann sich geändert haben)
        ComponentUsageService::clearCache();
        // Auch Drucklayout-bezogene Caches leeren
        ProjectPrintLayoutService::clearComponentCaches();
    }

    public function update(UpdateComponentRequest $request, Component $component): void
    {
        // Mehrfachauswahl am DropDown umschalten: Werte umwandeln bzw. Ausschalten bei Mehrfachwerten verhindern
        app(ComponentSelectionModeService::class)->applyChange($component, $request->input('data'));

        $component->users()->detach();
        foreach ($request->input('users') ?? [] as $user) {
            $component->users()->attach($user['user_id'], ['can_write' => $user['can_write'] ?? null]);
        }

        $component->departments()->detach();
        foreach ($request->input('departments') ?? [] as $department) {
            $component->departments()->attach(
                $department['department_id'],
                ['can_write' => $department['can_write'] ?? null]
            );
        }

        $component->update($request->only('name', 'data', 'permission_type', 'edit_without_project_write'));

        // Cache invalidieren, damit Änderungen unmittelbar sichtbar werden (Einstellungen + Tab-Palette)
        Cache::forget('settings_components_not_special_component_settings');
        Cache::forget('settings_components_not_special_tab_palette');
        Cache::forget('settings_components_special');
        // Verwendungs-Cache leeren (Ordner-Label kann sich geändert haben)
        ComponentUsageService::clearCache();
        // Auch Drucklayout-bezogene Caches leeren
        ProjectPrintLayoutService::clearComponentCaches();
    }

    /**
     * Systemkomponenten gehören zum Programm und lassen sich nicht löschen.
     *
     * @throws ValidationException
     */
    public function destroy(Component $component, ProjectArtistService $projectArtistService): void
    {
        if ($component->special) {
            throw ValidationException::withMessages([
                'component' => __('System components cannot be deleted.'),
            ]);
        }

        $artistProjectIds = $projectArtistService->projectIdsOfComponent((int) $component->id);

        $component->users()->detach();
        $component->departments()->detach();
        $component->componentInDisclosures()->delete();
        // Ordner-Inhalte (disclosure_id hat kein ON DELETE CASCADE); die enthaltenen Komponenten bleiben bestehen
        $component->disclosureContents()->delete();

        // first check if the component has projectValues attached
        if ($component->projectValue) {
            $component->projectValue->delete();
        }

        $component->componentInPrintLayouts()->delete();


        // now check if the component is in the sidebar or in a tab
        if ($component->sidebarTabComponent()->exists()) {
            foreach ($component->sidebarTabComponent()->get() as $sidebarTabComponent) {
                $sidebarTabComponent->delete();
            }
        }

        if ($component->tabComponent()->exists()) {
            foreach ($component->tabComponent()->get() as $tabComponent) {
                $tabComponent->delete();
            }
        }

        $component->delete();

        $projectArtistService->refresh($artistProjectIds);

        // Cache invalidieren, damit gelöschte Komponenten nicht weiter angezeigt werden (Einstellungen + Tab-Palette)
        Cache::forget('settings_components_not_special_component_settings');
        Cache::forget('settings_components_not_special_tab_palette');
        Cache::forget('settings_components_special');
        // Tab-Settings-Cache leeren, damit gelöschte Komponenten aus Tab-Zuweisungen verschwinden
        Cache::forget('settings_tabs_with_relations');
        ComponentUsageService::clearCache();
        // Auch Drucklayout-bezogene Caches leeren
        ProjectPrintLayoutService::clearComponentCaches();
    }
}
