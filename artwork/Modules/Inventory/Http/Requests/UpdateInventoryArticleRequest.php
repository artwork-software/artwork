<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Core\FileHandling\Upload\SafeUploadFile;
use App\Rules\InventoryArticleImageDimensions;
use App\Rules\InventoryPropertyFileValue;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Enums\InventoryArticleImageRoleEnum;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventoryArticleRequest extends FormRequest
{
    use ValidatesRequiredInventoryProperties;

    public function authorize(): bool
    {
        return true; // Passe ggf. Rechte hier an
    }

    public function rules(): array
    {
        $articleId = $this->article()?->id;
        $maxImageSizeKb = app(GeneralSettings::class)->inventory_article_image_max_size_mb * 1024;

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'inventory_category_id' => ['required', 'integer', 'exists:inventory_categories,id'],
            'inventory_sub_category_id' => ['nullable', 'integer', 'exists:inventory_sub_categories,id'],
            'price_override' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'show_in_shop' => ['nullable', 'boolean'],
            'new_image_roles' => ['nullable', 'array'],
            'new_image_roles.*' => ['nullable', Rule::in(InventoryArticleImageRoleEnum::values())],
            'image_roles' => ['nullable', 'array'],
            'image_roles.*' => ['nullable', Rule::in(InventoryArticleImageRoleEnum::values())],
            'quantity' => ['required', 'integer', 'min:0'],
            'is_detailed_quantity' => ['required', 'boolean'],

            'images' => ['nullable', 'array'],
            'images.*' => ['bail', 'nullable', 'image', 'max:' . $maxImageSizeKb, new SafeUploadFile(), new InventoryArticleImageDimensions()],
            'newImages' => ['nullable', 'array'],
            'newImages.*' => self::newImageRules(),

            'main_image_index' => ['nullable', 'integer'],

            'properties' => ['nullable', 'array', 'list'],
            'properties.*.id' => ['required', 'integer', 'exists:inventory_article_properties,id'],
            'properties.*.value' => ['nullable', 'max:255', new InventoryPropertyFileValue()],

            'detailed_article_quantities' => ['nullable', 'array', 'list'],
            'detailed_article_quantities.*.id' => [
                'nullable',
                'integer',
                Rule::exists('inventory_detailed_quantity_articles', 'id')
                    ->where(fn ($query) => $query->where('inventory_article_id', $articleId)
                        ->whereNull('deleted_at')),
            ],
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

            'statusValues' => ['nullable', 'array'],
            'statusValues.*.id' => ['required', 'integer', 'exists:inventory_article_statuses,id'],
            // Spalte ist varchar und wird per SQL-SUM aufsummiert: nur ganze, nicht negative Mengen
            'statusValues.*.value' => ['nullable', 'integer', 'min:0'],


            // 🔹 NEU: Tags am Artikel
            'complete_form' => ['sometimes', 'boolean'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:inventory_tags,id'],
        ];
    }

    /**
     * Rules for one uploaded article image: Laravel's 'image' rule plus HEIC/HEIF (iPhone photos) —
     * those get converted to JPEG after the upload (InventoryArticleImageService).
     *
     * @return list<mixed>
     */
    public static function newImageRules(): array
    {
        return [
            'bail',
            new SafeUploadFile(),
            'mimes:jpg,jpeg,png,gif,webp,bmp,heic,heif',
            'max:' . app(GeneralSettings::class)->inventory_article_image_max_size_mb * 1024,
            new InventoryArticleImageDimensions(),
        ];
    }

    /** The article being edited, bound by the web route as {inventoryArticle}. */
    protected function article(): ?InventoryArticle
    {
        $article = $this->route('inventoryArticle');

        return $article instanceof InventoryArticle ? $article : null;
    }
}
