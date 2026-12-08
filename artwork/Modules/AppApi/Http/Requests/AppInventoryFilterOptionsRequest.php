<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Illuminate\Foundation\Http\FormRequest;

/** The filter choices for the article list: properties follow the chosen category and subcategory. */
class AppInventoryFilterOptionsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer', 'exists:inventory_categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:inventory_sub_categories,id'],
        ];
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
}
