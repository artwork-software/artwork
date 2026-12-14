<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryCategoryRequest extends FormRequest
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
        // Eine Abfrage für alle Einträge; eine exists-Regel fragte je Eigenschaft einzeln nach
        $knownProperty = Rule::in(InventoryArticleProperties::query()->pluck('id')->all());
        // Der Standardwert liegt in einer Spalte mit 255 Zeichen
        $defaultValue = ['nullable', 'max:255'];

        return [
            'name' => ['required', 'string', 'max:55'],
            // Artikel der Kategorie im öffentlichen Shop zeigen
            'show_in_shop' => ['sometimes', 'boolean'],
            'properties' => ['nullable', 'array'],
            'properties.*.id' => ['required', 'integer', $knownProperty],
            'properties.*.defaultValue' => $defaultValue,
            // Pflichtfeld nur in dieser Kategorie (zusätzlich zum globalen Kennzeichen der Eigenschaft)
            'properties.*.isRequired' => ['sometimes', 'boolean'],
            'subcategories' => ['nullable', 'array'],
            'subcategories.*.id' => ['nullable', 'integer'],
            'subcategories.*.name' => ['required', 'string', 'max:55'],
            'subcategories.*.properties' => ['nullable', 'array'],
            'subcategories.*.properties.*.id' => ['required', 'integer', $knownProperty],
            'subcategories.*.properties.*.defaultValue' => $defaultValue,
            'subcategories.*.properties.*.isRequired' => ['sometimes', 'boolean'],
        ];
    }
}
