<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\Inventory\Models\InventoryArticleFilterPreset;
use Illuminate\Support\Facades\DB;

/**
 * Gespeicherte Inventarfilter eines Users. Je Kategorie/Unterkategorie (oder global) ist höchstens einer
 * Standard: wer einen Filter zum Standard macht, nimmt es dem bisherigen.
 */
class InventoryArticleFilterPresetService
{
    /**
     * @param array{
     *     name: string,
     *     inventory_category_id?: int|null,
     *     inventory_sub_category_id?: int|null,
     *     is_default?: bool,
     *     filters?: array<mixed>,
     *     tag_ids?: array<mixed>,
     * } $attributes
     */
    public function create(int $userId, array $attributes): InventoryArticleFilterPreset
    {
        return DB::transaction(function () use ($userId, $attributes): InventoryArticleFilterPreset {
            $categoryId = $attributes['inventory_category_id'] ?? null;
            $subCategoryId = $attributes['inventory_sub_category_id'] ?? null;
            $isDefault = $attributes['is_default'] ?? false;
            if ($isDefault) {
                $this->clearDefault($userId, $categoryId, $subCategoryId);
            }

            return InventoryArticleFilterPreset::query()->create([
                'user_id' => $userId,
                'inventory_category_id' => $categoryId,
                'inventory_sub_category_id' => $subCategoryId,
                'name' => $attributes['name'],
                'is_default' => $isDefault,
                'filters' => $attributes['filters'] ?? [],
                'tag_ids' => $attributes['tag_ids'] ?? [],
            ]);
        });
    }

    /**
     * @param array{name?: string, is_default?: bool, filters?: array<mixed>, tag_ids?: array<mixed>} $attributes
     */
    public function update(InventoryArticleFilterPreset $preset, array $attributes): InventoryArticleFilterPreset
    {
        DB::transaction(function () use ($preset, $attributes): void {
            if ($attributes['is_default'] ?? false) {
                $this->clearDefault(
                    $preset->user_id,
                    $preset->inventory_category_id,
                    $preset->inventory_sub_category_id,
                );
            }
            $preset->update($attributes);
        });

        return $preset;
    }

    public function delete(InventoryArticleFilterPreset $preset): void
    {
        $preset->delete();
    }

    private function clearDefault(int $userId, ?int $categoryId, ?int $subCategoryId): void
    {
        InventoryArticleFilterPreset::query()
            ->where('user_id', $userId)
            ->where('inventory_category_id', $categoryId)
            ->where('inventory_sub_category_id', $subCategoryId)
            ->update(['is_default' => false]);
    }
}
