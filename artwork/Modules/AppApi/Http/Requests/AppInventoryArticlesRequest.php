<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\AppApi\Support\InventoryPropertyFilters;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The article list: a search term, a category or subcategory, a room, a status, property filters, tags,
 * and the page.
 */
class AppInventoryArticlesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:inventory_categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:inventory_sub_categories,id'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'status_id' => ['nullable', 'integer', 'exists:inventory_article_statuses,id'],
            ...InventoryPropertyFilters::rules(),
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function search(): string
    {
        return trim((string) $this->input('q', ''));
    }

    public function category(): ?InventoryCategory
    {
        return $this->filled('category_id') ? InventoryCategory::query()->find($this->integer('category_id')) : null;
    }

    public function subCategory(): ?InventorySubCategory
    {
        return $this->filled('subcategory_id')
            ? InventorySubCategory::query()->find($this->integer('subcategory_id'))
            : null;
    }

    public function roomId(): ?int
    {
        return $this->filled('room_id') ? $this->integer('room_id') : null;
    }

    /** Only articles with stock in this status. */
    public function statusId(): ?int
    {
        return $this->filled('status_id') ? $this->integer('status_id') : null;
    }

    /**
     * @return list<array{property_id: int, operator: string, value: string|null}>
     */
    public function propertyFilters(): array
    {
        return InventoryPropertyFilters::normalize($this->array('filters'));
    }

    /**
     * @return list<int>
     */
    public function tagIds(): array
    {
        return InventoryPropertyFilters::tagIds($this->array('tag_ids'));
    }
}
