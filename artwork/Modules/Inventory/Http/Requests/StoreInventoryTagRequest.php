<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Core\Validation\Rules\HexColorRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInventoryTagRequest extends FormRequest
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
            'name'                   => ['required', 'string', 'max:255', Rule::unique('inventory_tags', 'name')],
            'color'                  => ['required', 'string', 'max:7', new HexColorRule()], // z.B. #FF0000
            'has_restricted_permissions' => ['boolean'],
            'permission_mode'        => ['nullable', 'in:all_can_edit,restricted_edit'],
            'inventory_tag_group_id' => ['nullable', 'integer', 'exists:inventory_tag_groups,id'],
            'user_ids'        => ['array'],
            'user_ids.*'      => ['integer', 'exists:users,id'],
            'department_ids'  => ['array'],
            'department_ids.*' => ['integer', 'exists:departments,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('A tag with this name already exists.'),
        ];
    }

    /**
     * Ein eingeschränktes Tag ohne Berechtigte könnte niemand mehr verwenden.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (!$this->boolean('has_restricted_permissions')) {
                    return;
                }

                $userIds = array_filter((array) $this->input('user_ids', []));
                $departmentIds = array_filter((array) $this->input('department_ids', []));

                if ($userIds === [] && $departmentIds === []) {
                    $validator->errors()->add(
                        'user_ids',
                        __('A restricted tag needs at least one user or department that may use it.')
                    );
                }
            },
        ];
    }
}
