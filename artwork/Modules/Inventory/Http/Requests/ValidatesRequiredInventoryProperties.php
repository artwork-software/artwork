<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Services\InventoryCategorySchemaService;
use Illuminate\Validation\Validator;

/**
 * Pflichtfelder beim Speichern eines Artikels.
 *
 * Das Artikelformular sperrt das Speichern schon, solange ein Pflichtfeld leer ist. Diese Prüfung hält
 * dieselbe Regel am Server, damit sie auch gilt, wenn eine Anfrage nicht aus dem Formular kommt. Geprüft
 * werden die Felder, die die Anfrage mitschickt: bei Einzelinventar die der Detailartikel, sonst die des
 * Artikels. Eine Anfrage ohne Felder (Teil-Update) ändert keine Werte und wird nicht geprüft.
 */
trait ValidatesRequiredInventoryProperties
{
    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->ensureRequiredPropertiesAreFilled($validator),
        ];
    }

    private function ensureRequiredPropertiesAreFilled(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $lists = $this->boolean('is_detailed_quantity')
            ? collect((array) $this->input('detailed_article_quantities', []))
                ->mapWithKeys(static fn (mixed $piece, int|string $index): array => [
                    'detailed_article_quantities.' . $index . '.properties' => (array) ($piece['properties'] ?? []),
                ])
            : collect(['properties' => (array) $this->input('properties', [])]);

        $propertyIds = $lists->flatten(1)->pluck('id')->filter()->all();

        if ($propertyIds === []) {
            return;
        }

        $categoryId = (int) $this->input('inventory_category_id');
        $required = app(InventoryCategorySchemaService::class)->requiredPropertyIds(
            $categoryId,
            $this->subCategoryOf($categoryId),
            $propertyIds
        );

        if ($required === []) {
            return;
        }

        $names = InventoryArticleProperties::query()->whereIn('id', $required)->pluck('name', 'id');

        foreach ($lists as $prefix => $entries) {
            foreach ($entries as $index => $entry) {
                $propertyId = (int) ($entry['id'] ?? 0);
                $value = $entry['value'] ?? null;
                $empty = !is_scalar($value) || trim((string) $value) === '';

                if ($empty && in_array($propertyId, $required, true)) {
                    $validator->errors()->add(
                        $prefix . '.' . $index . '.value',
                        __('The required field “:name” is missing.', ['name' => $names->get($propertyId, '')])
                    );
                }
            }
        }
    }

    /**
     * Eine Unterkategorie, die nicht zur Kategorie gehört, verwirft der Service beim Speichern: sie
     * bestimmt dann auch keine Pflichtfelder.
     */
    private function subCategoryOf(int $categoryId): ?int
    {
        $subCategoryId = $this->input('inventory_sub_category_id');

        if ($subCategoryId === null || $subCategoryId === '') {
            return null;
        }

        return InventorySubCategory::query()
            ->whereKey((int) $subCategoryId)
            ->where('inventory_category_id', $categoryId)
            ->value('id');
    }
}
