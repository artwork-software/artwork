<?php

namespace App\Http\Requests;

use Artwork\Core\Validation\Rules\IconNameRule;
use Artwork\Modules\Shift\Models\GlobalQualification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGlobalQualificationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Name ohne Leerzeichen am Rand, damit die Dublettenprüfung „Licht“ und „Licht “ als gleich erkennt.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $qualification = $this->route('globalQualification');

        return [
            'id' => 'required|integer|exists:global_qualifications,id',
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('global_qualifications', 'name')
                    ->ignore($qualification instanceof GlobalQualification ? $qualification->id : null),
            ],
            'icon' => ['sometimes', 'required', 'string', 'max:255', new IconNameRule()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Please enter a name for the qualification.'),
            'name.unique' => __('A qualification with this name already exists.'),
            'icon.required' => __('Please choose an icon for the qualification.'),
        ];
    }
}
