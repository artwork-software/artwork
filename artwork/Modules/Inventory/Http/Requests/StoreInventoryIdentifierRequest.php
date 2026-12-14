<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Enums\InventoryIdentifierContentModeEnum;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Erzeugt eine neue Kennung (ohne "value") oder übernimmt einen vorhandenen Code (mit "value").
 */
class StoreInventoryIdentifierRequest extends FormRequest
{
    public const OWNER_TYPES = [
        'article' => InventoryArticle::class,
        'detailed_article' => InventoryDetailedQuantityArticle::class,
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'owner_type' => ['required', 'string', Rule::in(array_keys(self::OWNER_TYPES))],
            'owner_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', Rule::enum(InventoryIdentifierTypeEnum::class)],
            'content_mode' => ['nullable', Rule::enum(InventoryIdentifierContentModeEnum::class)],
            'value' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function owner(): InventoryArticle|InventoryDetailedQuantityArticle
    {
        $modelClass = self::OWNER_TYPES[$this->validated('owner_type')];

        return $modelClass::query()->findOrFail($this->integer('owner_id'));
    }
}
