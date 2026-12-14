<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Enums\InventoryIdentifierContentModeEnum;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Etiketten für einzelne Kennungen oder für ganze Artikel; fehlende Kennungen werden dabei erzeugt.
 */
class PrintInventoryLabelsRequest extends FormRequest
{
    public const MAX_ARTICLES = 500;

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
            'identifier_ids' => ['required_without:article_ids', 'array', 'max:' . self::MAX_ARTICLES],
            'identifier_ids.*' => ['integer', 'min:1'],
            'article_ids' => ['required_without:identifier_ids', 'array', 'max:' . self::MAX_ARTICLES],
            'article_ids.*' => ['integer', 'min:1'],
            'type' => ['nullable', Rule::enum(InventoryIdentifierTypeEnum::class)],
            'content_mode' => ['nullable', Rule::enum(InventoryIdentifierContentModeEnum::class)],
            'mode' => ['nullable', Rule::in(['sheet', 'single'])],
        ];
    }
}
