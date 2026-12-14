<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Repositories\InventoryCategoryRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InventoryCategoryService
{
    public function __construct(
        protected InventoryCategoryRepository $categoryRepository,
        protected InventoryCategorySchemaService $schemaService,
    ) {
    }

    /**
     * Get all categories with optimized relations.
     *
     * @param array<int, int>|null $filteredArticleIds Restrict eager-loaded articles to these IDs
     *                                                  (null = full load, [] = zero matches).
     */
    public function getAllWithRelations(?array $filteredArticleIds = null): Collection
    {
        return $this->categoryRepository->getAllWithRelations($filteredArticleIds);
    }

    /**
     * Alle Kategorien für den Editor in den Einstellungen: Schema und Artikelzahlen, keine Artikel.
     */
    public function getAllForSettings(): Collection
    {
        return $this->categoryRepository->getAllForSettings();
    }

    /**
     * Get paginated categories with relations
     */
    public function paginateWithRelations(int $perPage = 50): LengthAwarePaginator
    {
        return $this->categoryRepository->paginateWithRelations($perPage);
    }

    /**
     * Create category with relations in a transaction
     */
    public function createWithRelations(
        array $data,
        SupportCollection $properties,
        SupportCollection $subcategories
    ): InventoryCategory {
        return DB::transaction(function () use ($data, $properties, $subcategories) {
            $category = $this->categoryRepository->create($data);

            $categoryPayload = $this->buildPropertyPivotPayload($properties);
            $category->properties()->sync($categoryPayload);

            foreach ($subcategories as $subcategoryData) {
                $subcategory = $category->subCategories()->create([
                    'name' => (string) ($subcategoryData['name'] ?? ''),
                ]);
                $subcategory->properties()->sync(
                    $this->subCategoryPayload($subcategoryData, $categoryPayload)
                );
            }

            return $category->load(['properties', 'subcategories']);
        });
    }

    /**
     * Speichert Kategorie, Eigenschaften und Unterkategorien in einem Schritt und gleicht danach die
     * Felder der vorhandenen Artikel ab.
     *
     * Eine Eigenschaft der Kategorie wird in ihren Unterkategorien nicht noch einmal geführt: die
     * Kategorie gewinnt, damit die Herkunft eines Feldes eindeutig bleibt.
     *
     * @param array{purge_removed?: bool, apply_defaults?: bool} $options
     *     purge_removed: auch gefüllte Werte gestrichener Eigenschaften an den Artikeln löschen
     *         (leere Felder verschwinden immer)
     *     apply_defaults: neuen Eigenschaften bei vorhandenen Artikeln den Standardwert eintragen
     */
    public function updateWithRelations(
        InventoryCategory $category,
        array $data,
        SupportCollection $properties,
        SupportCollection $subcategories,
        array $options = []
    ): InventoryCategory {
        return DB::transaction(function () use ($category, $data, $properties, $subcategories, $options) {
            $category->load(['properties', 'subCategories.properties']);

            $categoryPayload = $this->buildPropertyPivotPayload($properties);
            $subPayloads = $subcategories
                ->map(fn ($sub): array => [
                    'id' => !empty($sub['id']) ? (int) $sub['id'] : null,
                    'name' => (string) ($sub['name'] ?? ''),
                    'properties' => $this->subCategoryPayload($sub, $categoryPayload),
                ])
                ->values();

            $addedPropertyIds = $this->addedPropertyIds($category, $categoryPayload, $subPayloads);

            // Leere Felder gestrichener Eigenschaften verschwinden immer, gefüllte nur auf Wunsch
            $this->purgeRemovedProperties(
                $category,
                $categoryPayload,
                $subPayloads,
                !($options['purge_removed'] ?? false)
            );

            $this->categoryRepository->update($category, $data);
            // Auch reine Schema-Änderungen zählen als neuer Stand der Kategorie (Schutz vor veralteten Entwürfen)
            $category->touch();
            $category->properties()->sync($categoryPayload);
            $this->syncSubcategories($category, $subPayloads);

            $category = $category->fresh();
            $this->schemaService->addMissingPropertiesToArticles(
                $category,
                ($options['apply_defaults'] ?? false) ? $addedPropertyIds : []
            );

            return $category->load(['properties', 'subcategories']);
        });
    }

    /**
     * Kopiert eine Kategorie samt Eigenschaften und Unterkategorien, ohne Artikel.
     */
    public function duplicate(InventoryCategory $category): InventoryCategory
    {
        return DB::transaction(function () use ($category) {
            $category->load(['properties', 'subCategories.properties']);

            $copy = $this->categoryRepository->create([
                'name' => $this->copyName($category->name),
                'show_in_shop' => false,
            ]);
            $copy->properties()->sync($this->pivotPayloadOf($category->properties));

            foreach ($category->subCategories as $subCategory) {
                $subCopy = $copy->subCategories()->create(['name' => $subCategory->name]);
                $subCopy->properties()->sync($this->pivotPayloadOf($subCategory->properties));
            }

            return $copy;
        });
    }

    /**
     * Setzt, in welchen Kategorien und Unterkategorien eine Eigenschaft geführt wird.
     *
     * Ist eine Kategorie gewählt, entfällt die Zuordnung zu ihren Unterkategorien. Bestehende
     * Zuordnungen behalten Standardwert, Position und Pflicht-Kennzeichen; neue kommen ans Ende.
     * Bereits gepflegte Werte an Artikeln bleiben erhalten; leere Felder verschwinden dort, wo die
     * Eigenschaft nicht mehr gilt.
     *
     * @param array<int, int> $categoryIds
     * @param array<int, int> $subCategoryIds
     */
    public function assignProperty(
        InventoryArticleProperties $property,
        array $categoryIds,
        array $subCategoryIds
    ): void {
        DB::transaction(function () use ($property, $categoryIds, $subCategoryIds): void {
            $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
            $subCategoryIds = array_values(array_unique(array_map('intval', $subCategoryIds)));

            // Bestehende Zuordnungen in einer Abfrage statt einer je Kategorie und Unterkategorie
            $assigned = DB::table('inventory_category_property_values')
                ->where('inventory_article_property_id', $property->id)
                ->get(['inventory_category_propertyable_type as type', 'inventory_category_propertyable_id as id'])
                ->groupBy('type')
                ->map(static fn (SupportCollection $rows): array => $rows
                    ->map(static fn (object $row): int => (int) $row->id)
                    ->all());
            $assignedCategoryIds = $assigned->get((new InventoryCategory())->getMorphClass(), []);
            $assignedSubCategoryIds = $assigned->get((new InventorySubCategory())->getMorphClass(), []);

            $categories = InventoryCategory::query()->with('subCategories:id,inventory_category_id')->get(['id']);

            foreach ($categories as $category) {
                $wanted = in_array($category->id, $categoryIds, true);
                $had = in_array($category->id, $assignedCategoryIds, true);
                $changed = $this->setAssignment($category, $property->id, $wanted, $had);
                $subCategoriesWithProperty = [];
                $newSubCategoryIds = [];

                foreach ($category->subCategories as $subCategory) {
                    $wantedSub = !$wanted && in_array($subCategory->id, $subCategoryIds, true);
                    $hadSub = in_array($subCategory->id, $assignedSubCategoryIds, true);
                    $changed = $this->setAssignment($subCategory, $property->id, $wantedSub, $hadSub) || $changed;
                    if ($wantedSub) {
                        $subCategoriesWithProperty[] = $subCategory->id;
                    }
                    if ($wantedSub && !$hadSub) {
                        $newSubCategoryIds[] = $subCategory->id;
                    }
                }

                if (!$changed) {
                    continue;
                }

                // Neuer Stand der Kategorie: ein offener Entwurf im Editor soll das beim Speichern merken
                $category->touch();

                // Wo die Eigenschaft nicht mehr gilt, verschwinden leere Felder; gefüllte bleiben als Altfelder
                if (!$wanted) {
                    $this->schemaService->purgePropertyValues(
                        $category->id,
                        [$property->id],
                        null,
                        $subCategoriesWithProperty,
                        true
                    );
                }

                // Nur dieses eine Feld nachtragen, und nur dort, wo es neu gilt
                if ($wanted && !$had) {
                    $this->schemaService->addPropertyToArticles($category->id, null, $property->id);
                }
                foreach ($newSubCategoryIds as $subCategoryId) {
                    $this->schemaService->addPropertyToArticles($category->id, $subCategoryId, $property->id);
                }
            }
        });
    }

    protected function normalizeValue(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if ($v === 'true' || $v === 'false') {
            return (string) $v;
        }
        if (is_array($v)) {
            return '';
        }
        return (string) ($v ?? '');
    }

    /**
     * Baut das Sync-Payload: [property_id => ['value' => ..., 'position' => i, 'is_required' => bool]]
     * – entfernt Duplikate (erstes Vorkommen gewinnt)
     * – die Reihenfolge der Liste bestimmt die Position
     *
     * @param array<int, array<string, mixed>>|SupportCollection<int, array<string, mixed>> $properties
     * @return array<int, array{value: string, position: int, is_required: bool}>
     */
    protected function buildPropertyPivotPayload(array|SupportCollection $properties): array
    {
        $payload = [];

        foreach (collect($properties)->filter(fn ($p) => is_array($p) && isset($p['id']))->values() as $p) {
            $id = (int) $p['id'];
            if (isset($payload[$id])) {
                continue;
            }

            $payload[$id] = [
                'value' => $this->normalizeValue($p['defaultValue'] ?? null),
                'position' => count($payload),
                'is_required' => filter_var($p['isRequired'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $payload;
    }

    /**
     * Eigenschaften einer Unterkategorie ohne die, die schon über die Kategorie kommen.
     *
     * @param array<string, mixed> $subcategoryData
     * @param array<int, array{value: string, position: int, is_required: bool}> $categoryPayload
     * @return array<int, array{value: string, position: int, is_required: bool}>
     */
    protected function subCategoryPayload(array $subcategoryData, array $categoryPayload): array
    {
        $properties = is_array($subcategoryData['properties'] ?? null) ? $subcategoryData['properties'] : [];
        $own = array_filter(
            $properties,
            static fn ($p): bool => is_array($p) && isset($p['id']) && !isset($categoryPayload[(int) $p['id']])
        );

        return $this->buildPropertyPivotPayload($own);
    }

    /**
     * @param \Illuminate\Support\Collection<int, InventoryArticleProperties> $properties
     * @return array<int, array{value: string, position: int, is_required: bool}>
     */
    protected function pivotPayloadOf(SupportCollection $properties): array
    {
        return $properties->mapWithKeys(static fn (InventoryArticleProperties $property): array => [
            $property->id => [
                'value' => (string) ($property->pivot->value ?? ''),
                'position' => (int) ($property->pivot->position ?? 0),
                'is_required' => (bool) ($property->pivot->is_required ?? false),
            ],
        ])->all();
    }

    /**
     * Eigenschaften, die mit diesem Speichern irgendwo in der Kategorie neu hinzukommen.
     *
     * @param array<int, array<string, mixed>> $categoryPayload
     * @param SupportCollection<int, array{id: int|null, name: string, properties: array<int, mixed>}> $subPayloads
     * @return array<int, int>
     */
    protected function addedPropertyIds(
        InventoryCategory $category,
        array $categoryPayload,
        SupportCollection $subPayloads
    ): array {
        $added = array_diff(array_keys($categoryPayload), $category->properties->modelKeys());

        foreach ($subPayloads as $subPayload) {
            $existing = $subPayload['id'] !== null
                ? $category->subCategories->firstWhere('id', $subPayload['id'])
                : null;
            $before = $existing ? $existing->properties->modelKeys() : [];
            $added = array_merge($added, array_diff(array_keys($subPayload['properties']), $before));
        }

        return array_values(array_unique(array_map('intval', $added)));
    }

    /**
     * Löscht die Werte der Eigenschaften, die mit diesem Speichern aus dem Schema fallen (mit
     * $onlyEmpty nur die leeren Felder). Läuft vor dem Speichern, solange die Artikel noch an ihren
     * (ggf. gelöschten) Unterkategorien hängen.
     *
     * @param array<int, array<string, mixed>> $categoryPayload
     * @param SupportCollection<int, array{id: int|null, name: string, properties: array<int, mixed>}> $subPayloads
     */
    protected function purgeRemovedProperties(
        InventoryCategory $category,
        array $categoryPayload,
        SupportCollection $subPayloads,
        bool $onlyEmpty = false
    ): void {
        $categoryAfter = array_keys($categoryPayload);
        $subsAfter = $subPayloads->filter(fn (array $sub): bool => $sub['id'] !== null)->keyBy('id');

        // Aus der Kategorie gestrichen: überall löschen, außer wo die Unterkategorie sie jetzt führt
        foreach (array_diff($category->properties->modelKeys(), $categoryAfter) as $propertyId) {
            $keptBySubs = $subsAfter
                ->filter(fn (array $sub): bool => isset($sub['properties'][$propertyId]))
                ->keys()
                ->all();
            $this->schemaService->purgePropertyValues($category->id, [$propertyId], null, $keptBySubs, $onlyEmpty);
        }

        // Aus einer Unterkategorie gestrichen (oder Unterkategorie gelöscht), nicht in die Kategorie gehoben
        foreach ($category->subCategories as $subCategory) {
            $after = $subsAfter->has($subCategory->id)
                ? array_keys($subsAfter->get($subCategory->id)['properties'])
                : [];
            $removed = array_diff($subCategory->properties->modelKeys(), $after, $categoryAfter);
            $this->schemaService->purgePropertyValues(
                $category->id,
                array_values($removed),
                $subCategory->id,
                [],
                $onlyEmpty
            );
        }
    }

    /**
     * Legt Unterkategorien an, aktualisiert sie und löscht die, die nicht mehr mitkommen.
     * Artikel einer gelöschten Unterkategorie bleiben in der Kategorie (FK setzt die Zuordnung auf null).
     *
     * @param SupportCollection<int, array{id: int|null, name: string, properties: array<int, mixed>}> $subPayloads
     */
    protected function syncSubcategories(InventoryCategory $category, SupportCollection $subPayloads): void
    {
        $keepIds = $subPayloads->pluck('id')->filter()->all();

        $category->subCategories()
            ->when($keepIds !== [], fn ($query) => $query->whereNotIn('id', $keepIds))
            ->get()
            ->each(function (InventorySubCategory $subCategory): void {
                $subCategory->properties()->detach();
                $subCategory->delete();
            });

        foreach ($subPayloads as $subPayload) {
            $subCategory = $subPayload['id'] !== null
                ? $category->subCategories()->whereKey($subPayload['id'])->first()
                : null;

            if ($subCategory) {
                $subCategory->update(['name' => $subPayload['name']]);
            } else {
                $subCategory = $category->subCategories()->create(['name' => $subPayload['name']]);
            }

            $subCategory->properties()->sync($subPayload['properties']);
        }
    }

    /**
     * @param bool $exists ob die Zuordnung bisher besteht
     * @return bool ob sich die Zuordnung geändert hat
     */
    protected function setAssignment(
        InventoryCategory|InventorySubCategory $target,
        int $propertyId,
        bool $wanted,
        bool $exists
    ): bool {
        if ($wanted && !$exists) {
            $lastPosition = DB::table('inventory_category_property_values')
                ->where('inventory_category_propertyable_type', $target->getMorphClass())
                ->where('inventory_category_propertyable_id', $target->getKey())
                ->max('position');
            $target->properties()->attach($propertyId, [
                'value' => '',
                'position' => $lastPosition === null ? 0 : (int) $lastPosition + 1,
                'is_required' => false,
            ]);

            return true;
        }

        if (!$wanted && $exists) {
            $target->properties()->detach($propertyId);

            return true;
        }

        return false;
    }

    /**
     * Name der Kopie; das Feld fasst 55 Zeichen.
     */
    protected function copyName(string $name): string
    {
        $suffix = ' ' . __('(Copy)');

        return Str::limit($name, 55 - mb_strlen($suffix), '') . $suffix;
    }

    public function paginateForApi(int $perPage = 50): LengthAwarePaginator
    {
        return $this->categoryRepository->paginateWithRelations($perPage);
    }
}
