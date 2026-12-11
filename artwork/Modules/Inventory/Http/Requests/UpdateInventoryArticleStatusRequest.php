<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Core\Validation\Rules\HexColorRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventoryArticleStatusRequest extends FormRequest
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
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('inventory_article_statuses', 'name')->ignore($this->route('inventoryArticleStatus')),
            ],
            'color' => ['required', 'string', 'max:7', new HexColorRule()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('A status with this name already exists.'),
        ];
    }
}
