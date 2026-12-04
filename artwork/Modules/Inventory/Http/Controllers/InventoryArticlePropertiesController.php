<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Http\Requests\StoreInventoryArticlePropertiesRequest;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryArticlePropertiesRequest;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Services\InventoryArticlePropertyService;
use Artwork\Modules\Inventory\Services\InventoryCategorySchemaService;
use Artwork\Modules\Inventory\Services\InventoryCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class InventoryArticlePropertiesController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(
        InventoryCategorySchemaService $schemaService,
        InventoryArticlePropertyService $propertyService
    ) {
        $categories = InventoryCategory::query()
            ->with([
                'subcategories' => fn ($query) => $query
                    ->select('id', 'inventory_category_id', 'name')
                    ->orderBy('name'),
                'subcategories.properties:id',
                'properties:id',
            ])
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('InventorySetting/Properties', [
            // Ohne Seitenumbruch: die Liste wird gesucht, gefiltert und als Ganzes sortiert
            'properties' => InventoryArticleProperties::ordered()->get(),
            // Baum mit den zugeordneten Eigenschafts-IDs: Verwendung je Zeile und Zuordnungs-Modal
            'categoryTree' => $categories->map(static fn (InventoryCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'property_ids' => $category->properties->modelKeys(),
                'subcategories' => $category->subcategories
                    ->map(static fn (InventorySubCategory $subCategory): array => [
                        'id' => $subCategory->id,
                        'name' => $subCategory->name,
                        'property_ids' => $subCategory->properties->modelKeys(),
                    ])
                    ->values(),
            ]),
            // Artikel mit gefülltem Wert je Eigenschaft: zeigt vor dem Löschen, was verloren geht
            'valueUsage' => $schemaService->valueCounts()
                ->groupBy('property_id')
                ->map(static fn ($rows): int => (int) $rows->sum('articles')),
            // Eigenschaften mit Werten: ihr Typ lässt sich nicht mehr ändern
            'typeLockedIds' => $propertyService->propertyIdsWithValues(),
            // Artikel je Auswahlwert: warnt, bevor ein benutzter Wert aus der Liste fällt
            'selectionValueUsage' => (object) $propertyService->selectionValueUsage(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): void
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(
        StoreInventoryArticlePropertiesRequest $request,
        InventoryArticlePropertyService $propertyService
    ): void {
        $propertyService->create(
            $request->safe()->only(StoreInventoryArticlePropertiesRequest::DEFINITION_FIELDS),
            $request->validated('category_ids', []),
            $request->validated('sub_category_ids', [])
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(InventoryArticleProperties $inventoryArticleProperties): void
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(InventoryArticleProperties $inventoryArticleProperties): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        UpdateInventoryArticlePropertiesRequest $request,
        InventoryArticleProperties $inventoryArticleProperty,
        InventoryArticlePropertyService $propertyService
    ): void {
        $propertyService->update(
            $inventoryArticleProperty,
            $request->safe()->only(UpdateInventoryArticlePropertiesRequest::DEFINITION_FIELDS),
            $request->renames()
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(
        InventoryArticleProperties $inventoryArticleProperty,
        InventoryArticlePropertyService $propertyService
    ): void {
        // Pflicht-Properties (z. B. "Raum"/"Hersteller", is_deletable=false) dürfen nicht
        // gelöscht werden — sonst entfernt die FK-Kaskade alle zugehörigen Property-Werte.
        abort_unless($inventoryArticleProperty->is_deletable, 403);

        $propertyService->delete($inventoryArticleProperty);
    }

    /**
     * Legt fest, in welchen Kategorien und Unterkategorien die Eigenschaft geführt wird.
     */
    public function updateAssignments(
        Request $request,
        InventoryArticleProperties $inventoryArticleProperty,
        InventoryCategoryService $categoryService
    ): RedirectResponse {
        $validated = $request->validate([
            'category_ids' => ['present', 'array'],
            'category_ids.*' => ['integer', 'exists:inventory_categories,id'],
            'sub_category_ids' => ['present', 'array'],
            'sub_category_ids.*' => ['integer', 'exists:inventory_sub_categories,id'],
        ]);

        $categoryService->assignProperty(
            $inventoryArticleProperty,
            $validated['category_ids'],
            $validated['sub_category_ids']
        );

        return redirect()->back()->with('success', __('Assignment saved.'));
    }

    /**
     * Persist a new global property order (Ref 1.41). Expects an ordered array of
     * property ids and the absolute start offset of the current page so the order
     * stays globally consistent across paginated pages.
     */
    public function reorder(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', Rule::in(InventoryArticleProperties::query()->pluck('id')->all())],
            'start' => ['nullable', 'integer', 'min:0'],
        ]);

        $start = (int) ($validated['start'] ?? 0);
        DB::transaction(static function () use ($validated, $start): void {
            foreach ($validated['ids'] as $index => $id) {
                InventoryArticleProperties::where('id', $id)->update(['order' => $start + $index]);
            }
        });

        return redirect()->back()->with('success', __('Property order saved.'));
    }
}
