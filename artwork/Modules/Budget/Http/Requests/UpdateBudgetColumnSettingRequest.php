<?php

namespace Artwork\Modules\Budget\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBudgetColumnSettingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('column_name'))) {
            $this->merge(['column_name' => trim($this->input('column_name'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'column_name' => ['required', 'string', 'max:255'],
        ];
    }
}
