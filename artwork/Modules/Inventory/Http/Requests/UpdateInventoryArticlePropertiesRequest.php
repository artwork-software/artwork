<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInventoryArticlePropertiesRequest extends FormRequest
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
        return [
            'id' => ['required', 'exists:inventory_article_properties,id'],
            'name' => ['string', 'max:255', 'required'],
            'tooltip_text' => ['string', 'nullable', 'max:255'],
            'type' => ['string', 'max:255', 'nullable'],
            'is_filterable' => ['boolean', 'required'],
            'show_in_list' => ['boolean', 'required'],
            'is_required' => ['boolean', 'required'],
            // Eigenschaft in der Außensicht (öffentlicher Shop) zeigen
            'show_in_shop' => ['sometimes', 'boolean'],
            'shop_quick_filter' => ['sometimes', 'boolean'],
            'select_values' => ['array', 'nullable'],
            // Preise je Antwort (Auswahlbox) bzw. für "angehakt" (Checkbox)
            'value_prices' => ['array', 'nullable', 'max:200'],
            'value_prices.*.value' => ['required', 'string', 'max:255'],
            'value_prices.*.type' => ['required', \Illuminate\Validation\Rule::in(['amount', 'percent'])],
            'value_prices.*.amount' => ['required', 'numeric', 'min:-999999.99', 'max:999999.99'],
            'across_articles' => ['boolean', 'required'],
            'individual_value' => ['boolean', 'required'],
        ];
    }
}
