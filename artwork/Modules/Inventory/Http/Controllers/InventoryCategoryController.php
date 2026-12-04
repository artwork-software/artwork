<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Exports\InventoryArticleListExport;
use Artwork\Modules\Inventory\Http\Requests\StoreInventoryCategoryRequest;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryCategoryRequest;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleFilterPreset;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Inventory\Models\InventoryTagGroup;
use Artwork\Modules\Inventory\Repositories\InventoryPropertyRepository;
use Artwork\Modules\Inventory\Services\InventoryArticleFilterResolver;
use Artwork\Modules\Inventory\Services\InventoryArticleService;
use Artwork\Modules\Inventory\Services\InventoryCategorySchemaService;
use Artwork\Modules\Inventory\Services\InventoryCategoryService;
use Artwork\Modules\Inventory\Services\InventoryUserFilterService;
use Artwork\Modules\Inventory\Services\ProductBasketService;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Room\Models\Room;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InventoryCategoryController extends Controller
{
    public function __construct(
        protected InventoryCategoryService $categoryService,
        protected InventoryArticleService $articleService,
        protected InventoryPropertyRepository $propertyRepository,
        protected InventoryArticleService $inventoryArticleService,
        protected ProductBasketService $productBasketService,
        protected InventoryUserFilterService $filterService,
        protected InventoryArticleFilterResolver $filterResolver,
    ) {
    }

    /**
     * @throws \JsonException
     */
    public function index(
        ?InventoryCategory $inventoryCategory = null,
        ?InventorySubCategory $inventorySubCategory = null
    ): \Inertia\Response {
        $resolved = $this->filterResolver->resolve($inventoryCategory?->id, $inventorySubCategory?->id);
        $statusId = request()->integer('status_id') ?: null;
        $searchPropertyId = request()->integer('search_property_id') ?: null;
        $search = $this->stringInput('search');

        // Ist überhaupt ein Filter/eine Suche aktiv? Nur dann blenden wir leere
        // Kategorien aus – ohne Filter bleibt die vollständige Sidebar erhalten.
        $hasActiveFilter = !empty($resolved['filters'])
            || !empty($resolved['tag_ids'])
            || !empty($search)
            || $statusId !== null;

        // Globale (kategorieübergreifende) Menge der zu den Filtern passenden Artikel.
        // null = kein Filter aktiv → keine Einschränkung der Sidebar-Artikel.
        $filteredArticleIds = $hasActiveFilter
            ? $this->articleService->getFilteredArticleIds(
                $search,
                $resolved['filters'],
                $resolved['tag_ids'],
                $statusId,
                $searchPropertyId,
            )
            : null;

        $restrictArticles = static function ($query) use ($filteredArticleIds): void {
            if ($filteredArticleIds !== null) {
                $query->whereIn('inventory_articles.id', $filteredArticleIds);
            }
        };

        // currentCategory/currentSubCategory dienen nur Seitenleiste (Anzahl je Unterkategorie) und
        // Breadcrumb; die Artikel selbst kommen paginiert über $articles.
        $inventoryCategory?->load([
            'subcategories' => function ($query) use ($restrictArticles): void {
                $query->orderBy('name')->withCount(['articles' => $restrictArticles]);
            },
            'subcategories.properties' => function ($query): void {
                $query->orderBy('name');
            },
            'properties' => function ($query): void {
                $query->orderBy('name');
            }
        ]);

        $inventorySubCategory?->load([
            'properties' => function ($query): void {
                $query->orderBy('name');
            },
        ]);

        $filterableProperties = collect();

        if ($inventoryCategory) {
            $filterableProperties = $inventoryCategory->properties()
                ->filterable()
                ->orderBy('inventory_article_properties.order')
                ->get();
        }

        if ($inventorySubCategory) {
            $subProperties = $inventorySubCategory->properties()
                ->filterable()
                ->orderBy('inventory_article_properties.order')
                ->get();

            $filterableProperties = $filterableProperties
                ->merge($subProperties)
                ->unique('id');
        }

        if (!$inventoryCategory && !$inventorySubCategory) {
            $filterableProperties = $this->propertyRepository->filterable();
        }

        $articles = $this->articleService->getArticleList(
            $inventoryCategory,
            $inventorySubCategory,
            $search,
            $resolved['filters'],
            $resolved['tag_ids'],
            $statusId,
            $searchPropertyId,
            null,
            $this->stringInput('sort'),
            $this->stringInput('direction'),
        );

        $articles->appends([
            'filters' => json_encode($resolved['filters']),
            'tag_ids' => $resolved['tag_ids'],
            'filter_preset_id' => $resolved['filter_preset_id'],
            'status_id' => $statusId,
            'search_property_id' => $searchPropertyId,
            'sort' => $this->stringInput('sort'),
            'direction' => $this->stringInput('direction'),
        ]);

        $categories = $this->categoryService->getAllWithRelations($filteredArticleIds);
        // Raum-/Hersteller-Lookups der Artikel-$appends für die ganze Seite in je einer Query
        InventoryArticle::preloadPropertyLookupsDeep(
            [$categories, $articles, $inventoryCategory, $inventorySubCategory]
        );

        // Stammdaten als Closures: Teil-Reloads (Warenkorb, Suche, Filter) berechnen nur die angefragten Props
        return Inertia::render('Inventory/Index', [
            'categories' => $categories,
            'hasActiveFilter' => $hasActiveFilter,
            'currentCategory' => $inventoryCategory,
            'currentSubCategory' => $inventorySubCategory,
            'articles' => $articles,
            'articlesCount' => fn () => $this->articleService->count(),
            'filterableProperties' => $filterableProperties->values(), // Reset keys
            'properties' => fn () => $this->propertyRepository->all(),
            // Ohne die Standard-Relationen des Raums (Raum-Admins, Ersteller): gebraucht werden nur id und name
            'rooms' => fn () => Room::without(['admins', 'creator'])->select('id', 'name')->orderBy('name')->get(),
            'manufacturers' => fn () => CrmContact::query()
                    ->whereHas(
                        'contactType',
                        fn ($q) => $q->where('slug', CrmSystemContactTypeEnum::MANUFACTURER->value)
                    )
                    ->select('id', 'display_name as name')
                    ->orderBy('display_name')
                    ->get(),
            // order + default mitliefern: Clients sortieren nach `order` (einheitliche
            // Status-Reihenfolge, Abnahme Ref. 1.29) und defaultStatus() braucht `default`
            'statuses' => fn () => InventoryArticleStatus::select('id', 'name', 'color', 'order', 'default')
                ->orderBy('order')->get(),
            'countsByStatus' => fn () => $this->articleService->getCountsByStatusAggregated(
                $inventoryCategory,
                $inventorySubCategory,
                $this->stringInput('search'),
                $resolved['filters'],
                $resolved['tag_ids'],
                $searchPropertyId,
            ),
            'activeStatusId' => $statusId,
            'productBaskets' => fn () => $this->productBasketService->getUserBasket(),
            'tagGroups' => fn () => InventoryTagGroup::with([
                'tags' => function ($query): void {
                    $query->with(['allowedUsers', 'allowedDepartments'])
                        ->orderBy('position');
                }
            ])->orderBy('position')->get(),
            'tags' => fn () => InventoryTag::with(['allowedUsers', 'allowedDepartments'])
                ->orderBy('position')
                ->get(),
            'inventoryGridLayout' => auth()->user()->inventory_grid_layout ?? true,
            'inventoryHideImages' => auth()->user()->inventory_hide_images ?? false,
            'filterPresets' => fn () => InventoryArticleFilterPreset::query()
                ->where('user_id', auth()->id())
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id','name','is_default','inventory_category_id','inventory_sub_category_id']),

            'appliedFilters' => $resolved['filters'],
            'appliedTagIds' => $resolved['tag_ids'],
            'activeFilterPresetId' => $resolved['filter_preset_id'],
        ]);
    }

    /**
     * Excel-Export der Artikelübersicht: dieselben Filter, dieselbe Suche und Sortierung wie die
     * Liste, wahlweise eingeschränkt auf ausgewählte Artikel (`ids`).
     *
     * @throws \JsonException
     */
    public function export(GeneralSettings $generalSettings): BinaryFileResponse
    {
        // Obergrenze der Auswahl; die ganze Liste geht ohne `ids` über die Filter
        abort_if(is_array(request()->input('ids')) && count(request()->input('ids')) > 2000, 422);

        $idsInput = request()->input('ids', '');
        $ids = is_array($idsInput)
            ? $idsInput
            : (is_string($idsInput) && $idsInput !== '' ? explode(',', $idsInput) : []);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $sort = $this->stringInput('sort');
        $direction = $this->stringInput('direction');

        if ($ids !== []) {
            // Eine Auswahl gilt unabhängig von Filtern. Der Filter-Resolver bleibt außen vor, weil er
            // mitgeschickte Filter als neuen Filterstand der Person speichert.
            $articles = $this->articleService->getArticlesForExport(
                null,
                null,
                null,
                [],
                [],
                null,
                null,
                $sort,
                $direction,
                $ids
            );
        } else {
            $category = request()->integer('category_id')
                ? InventoryCategory::query()->findOrFail(request()->integer('category_id'))
                : null;
            $subCategory = request()->integer('sub_category_id')
                ? InventorySubCategory::query()->findOrFail(request()->integer('sub_category_id'))
                : null;
            $resolved = $this->filterResolver->resolve($category?->id, $subCategory?->id);

            $articles = $this->articleService->getArticlesForExport(
                $category,
                $subCategory,
                $this->stringInput('search'),
                $resolved['filters'],
                $resolved['tag_ids'],
                request()->integer('status_id') ?: null,
                request()->integer('search_property_id') ?: null,
                $sort,
                $direction
            );
        }

        return (new InventoryArticleListExport(
            $articles,
            InventoryArticleStatus::query()->orderBy('order')->get(),
            (string) $generalSettings->inventory_number_prefix
        ))->download('inventar-' . now()->format('Y-m-d') . '.xlsx');
    }

    public function store(StoreInventoryCategoryRequest $request): RedirectResponse
    {
        $category = $this->categoryService->createWithRelations(
            $request->safe()->only(['name', 'show_in_shop']),
            $request->collect('properties'),
            $request->collect('subcategories')
        );

        return Redirect::route('inventory-management.settings.category', ['category' => $category->id])
            ->with('success', __('Category created.'));
    }

    public function update(
        UpdateInventoryCategoryRequest $request,
        InventoryCategory $inventoryCategory
    ): RedirectResponse {
        // Der Editor speichert die Kategorie als Ganzes. Beruht der Entwurf auf einem älteren Stand (anderer
        // Tab, Kollegin, Zuordnung von der Eigenschaften-Seite), würde er die Änderungen dort stillschweigend
        // zurückdrehen. Die Antwort liefert den aktuellen Stand mit, der Editor zeigt die Folgen dagegen an.
        $version = $request->input('version');
        if ($version !== null && $version !== ($inventoryCategory->attributesToArray()['updated_at'] ?? null)) {
            throw ValidationException::withMessages([
                'version' => __('This category was changed elsewhere in the meantime. Nothing was saved.'),
            ]);
        }

        $this->categoryService->updateWithRelations(
            $inventoryCategory,
            $request->safe()->only(['name', 'show_in_shop']),
            $request->collect('properties'),
            $request->collect('subcategories'),
            [
                'purge_removed' => $request->boolean('purge_removed_properties'),
                'apply_defaults' => $request->boolean('apply_defaults_to_existing'),
            ]
        );

        return Redirect::back()->with('success', __('Category saved.'));
    }

    /**
     * Kopiert die Kategorie mit Eigenschaften und Unterkategorien (ohne Artikel) und öffnet die Kopie.
     */
    public function duplicate(InventoryCategory $inventoryCategory): RedirectResponse
    {
        $copy = $this->categoryService->duplicate($inventoryCategory);

        return Redirect::route('inventory-management.settings.category', ['category' => $copy->id])
            ->with('success', __('Category duplicated. You are now editing the copy.'));
    }

    public function settings(InventoryCategorySchemaService $schemaService): \Inertia\Response
    {
        return Inertia::render('InventorySetting/Categories', [
            'categories' => $this->categoryService->getAllForSettings(),
            'properties' => $this->propertyRepository->all(),
            // Artikel mit gefülltem Wert je Kategorie/Unterkategorie/Eigenschaft: Grundlage der Folgen-Anzeige
            'valueCounts' => $schemaService->valueCounts(),
            // Ohne die Standard-Relationen des Raums (Raum-Admins, Ersteller): gebraucht werden nur id und name
            'rooms' => Room::without(['admins', 'creator'])->select('id', 'name')->orderBy('name')->get(),
            'manufacturers' => CrmContact::query()
                    ->whereHas(
                        'contactType',
                        fn ($q) => $q->where('slug', CrmSystemContactTypeEnum::MANUFACTURER->value)
                    )
                    ->select('id', 'display_name as name')
                    ->orderBy('display_name')
                    ->get(),
            // Direkteinstieg, z. B. aus dem Artikelformular oder nach dem Anlegen/Duplizieren
            'selectedCategoryId' => request()->integer('category') ?: null,
            'selectedSubCategoryId' => request()->integer('sub') ?: null,
            // Kennzeichen dieser Antwort: baut der Browser die Seite aus dem Verlauf erneut damit auf
            // („Zurück“), lädt der Editor die Daten neu statt auf einem alten Stand zu speichern
            'loadToken' => Str::random(16),
        ]);
    }

    public function destroy(InventoryCategory $inventoryCategory): RedirectResponse
    {
        // Nur leere Kategorien löschen. Vorher wurden enthaltene Artikel am Papierkorb vorbei
        // endgültig gelöscht (vergangene Ausgaben verloren ihre Artikel); Papierkorb-Artikel
        // fielen dem FK-Cascade zum Opfer, ihre Bilder blieben verwaist liegen.
        $articleCount = InventoryArticle::withTrashed()
            ->where('inventory_category_id', $inventoryCategory->id)
            ->count();
        if ($articleCount > 0) {
            return Redirect::back()->with(
                'error',
                __('This category still contains articles (also in the trash). Move or permanently delete them first.')
            );
        }

        // In einem Schritt: bricht das Löschen ab, bleibt keine Kategorie ohne Zuordnungen zurück
        DB::transaction(function () use ($inventoryCategory): void {
            $inventoryCategory->properties()->detach();
            $inventoryCategory->subcategories()->each(function (InventorySubCategory $subcategory): void {
                $subcategory->properties()->detach();
                $subcategory->delete();
            });

            $inventoryCategory->delete();
        });

        return Redirect::back()->with('success', __('Category deleted.'));
    }

    public function getAllCategories()
    {
        $user = Auth::user();

        // Get filtered article IDs based on user's saved filters (including tags)
        // null = kein User, nicht filtern; [] = Filter passt auf nichts → keine Artikel
        $filteredArticleIds = $user
            ? $this->filterService
                ->getFilteredArticlesNew($user)
                ->pluck('id')
                ->toArray()
            : null;

        // Load categories with filtered articles
        $categories = InventoryCategory::with([
            'subcategories:id,inventory_category_id,name',
            'subcategories.properties:id,name,type,select_values',
            'articles' => function ($query) use ($filteredArticleIds): void {
                if ($filteredArticleIds !== null) {
                    $query->whereIn('id', $filteredArticleIds);
                }
                // description zeigt die Artikelauswahl unter dem Namen an
                $query->select('id', 'name', 'description', 'inventory_category_id', 'inventory_sub_category_id');
            },
            'articles.category:id,name',
            'articles.subCategory:id,name',
            'articles.properties'
        ])
        ->select('id', 'name')
        ->orderBy('name')
        ->get();

        InventoryArticle::preloadPropertyLookupsDeep($categories);

        return response()->json([
            'categories' => $categories,
        ]);
    }

    public function updateInventoryGridLayout(\Illuminate\Http\Request $request): void
    {
        $validated = $request->validate([
            'inventory_grid_layout' => 'required|boolean'
        ]);

        auth()->user()->update([
            'inventory_grid_layout' => $validated['inventory_grid_layout']
        ]);
    }

    public function updateInventoryHideImages(\Illuminate\Http\Request $request): void
    {
        $validated = $request->validate([
            'inventory_hide_images' => 'required|boolean'
        ]);

        auth()->user()->update([
            'inventory_hide_images' => $validated['inventory_hide_images']
        ]);
    }

    /**
     * Text-Parameter der Adresse; ein Feld (`sort[]=x`) zählt als nicht gesetzt statt einen Fehler auszulösen.
     */
    private function stringInput(string $key): ?string
    {
        $value = request()->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
