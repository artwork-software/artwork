<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInventoryArticlePropertiesRequest extends FormRequest
{
    use InventoryPropertyDefinitionRules;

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
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('inventory_article_properties', 'name')],
            // Raum und Hersteller sind Systemtypen und lassen sich nicht anlegen
            'type' => ['required', 'string', Rule::in(InventoryArticleProperties::CREATABLE_TYPES)],
            ...$this->definitionRules(),
            // Die neue Eigenschaft gleich in Kategorien und Unterkategorien verwenden
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', 'exists:inventory_categories,id'],
            'sub_category_ids' => ['sometimes', 'array'],
            'sub_category_ids.*' => ['integer', 'exists:inventory_sub_categories,id'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->ensureFlagsAreConsistent($validator)];
    }
}
