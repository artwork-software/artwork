<?php

namespace Artwork\Modules\Project\Http\Requests;

use Artwork\Modules\Project\Models\ProjectRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Rechteprüfung liegt auf der Resource-Route.
 */
class StoreProjectRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Namen ohne Leerzeichen am Rand prüfen und speichern.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $projectRole = $this->route('project_role');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('project_roles', 'name')->ignore(
                    $projectRole instanceof ProjectRole ? $projectRole->id : $projectRole
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Please enter a name.'),
            'name.max' => __('The name may have at most 255 characters.'),
            'name.unique' => __('A project role with this name already exists.'),
        ];
    }
}
