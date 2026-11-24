<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Core\FileHandling\Upload\SafeUploadFile;
use App\Rules\InventoryArticleImageDimensions;
use App\Rules\InventoryPropertyFileValue;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Enums\InventoryArticleImageRoleEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryArticleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxImageSizeKb = app(GeneralSettings::class)->inventory_article_image_max_size_mb * 1024;

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'inventory_category_id' => ['required', 'integer', 'exists:inventory_categories,id'],
            'inventory_sub_category_id' => ['nullable', 'integer', 'exists:inventory_sub_categories,id'],
            'inventory_article_images' => ['nullable', 'array'],
            'newImages' => ['nullable', 'array'],
            // Laravel's 'image' rule plus HEIC/HEIF (iPhone photos) — those
            // get converted to JPEG on upload (InventoryArticleImageService).
            'newImages.*' => [
                'bail',
                new SafeUploadFile(),
                'mimes:jpg,jpeg,png,gif,webp,bmp,heic,heif',
                'max:' . $maxImageSizeKb,
                new InventoryArticleImageDimensions(),
            ],
            'price_override' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'show_in_shop' => ['nullable', 'boolean'],
            'new_image_roles' => ['nullable', 'array'],
            'new_image_roles.*' => ['nullable', Rule::in(InventoryArticleImageRoleEnum::values())],
            'quantity' => ['required', 'integer', 'min:0'],
            'is_detailed_quantity' => ['nullable', 'boolean'],
            'detailed_article_quantities' => ['nullable', 'array', 'list'],
            'detailed_article_quantities.*.name' => ['required', 'string', 'max:255'],
            'detailed_article_quantities.*.quantity' => ['required', 'integer', 'min:0'],
            'detailed_article_quantities.*.description' => ['nullable', 'string'],
            'detailed_article_quantities.*.properties' => ['nullable', 'array', 'list'],
            'detailed_article_quantities.*.properties.*.id' => [
                'required',
                'integer',
                'exists:inventory_article_properties,id',
            ],
            'detailed_article_quantities.*.properties.*.value' => [
                'nullable',
                'max:255',
                new InventoryPropertyFileValue(),
            ],
            'properties' => ['nullable', 'array', 'list'],
            'properties.*.id' => ['required', 'integer', 'exists:inventory_article_properties,id'],
            'properties.*.value' => ['nullable', 'max:255', new InventoryPropertyFileValue()],
            'main_image_index' => ['required', 'integer'],
            'statusValues' => ['nullable', 'array'],
            'statusValues.*.id' => ['required', 'integer', 'exists:inventory_article_statuses,id'],
            // Spalte ist varchar und wird per SQL-SUM aufsummiert: nur ganze, nicht negative Mengen
            'statusValues.*.value' => ['nullable', 'integer', 'min:0'],


            // 🔹 NEU: Tags am Artikel
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:inventory_tags,id'],

        ];
    }
}
