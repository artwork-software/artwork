<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\AppApi\Support\InventoryPropertyFilters;
use Illuminate\Foundation\Http\FormRequest;

/** A saved inventory filter, as the web saves it: its property filters and tags, for a category or all. */
class AppStoreInventoryFilterPresetRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'category_id' => ['nullable', 'integer', 'exists:inventory_categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:inventory_sub_categories,id'],
            'is_default' => ['nullable', 'boolean'],
            ...InventoryPropertyFilters::rules(),
        ];
    }

    /**
     * @return array{
     *     name: string,
     *     inventory_category_id: int|null,
     *     inventory_sub_category_id: int|null,
     *     is_default: bool,
     *     filters: list<array{property_id: int, operator: string, value: string|null}>,
     *     tag_ids: list<int>,
     * }
     */
    public function preset(): array
    {
        return [
            'name' => trim($this->string('name')->toString()),
            'inventory_category_id' => $this->filled('category_id') ? $this->integer('category_id') : null,
            'inventory_sub_category_id' => $this->filled('subcategory_id') ? $this->integer('subcategory_id') : null,
            'is_default' => $this->boolean('is_default'),
            'filters' => InventoryPropertyFilters::normalize($this->array('filters')),
            'tag_ids' => InventoryPropertyFilters::tagIds($this->array('tag_ids')),
        ];
    }
}
