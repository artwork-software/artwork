<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Core\Validation\Rules\HexColorRule;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Illuminate\Validation\Rule;

class UpdateInventoryTagRequest extends StoreInventoryTagRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id'                     => ['required', 'integer', 'exists:inventory_tags,id'],
            'name'                   => $this->nameRules(),
            'color'                  => ['required', 'string', 'max:7', new HexColorRule()],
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
     * Die Dublettenprüfung greift nur, wenn der Name geändert wird: bestehende gleichnamige Tags
     * bleiben bearbeitbar.
     *
     * @return array<int, mixed>
     */
    private function nameRules(): array
    {
        $rules = ['required', 'string', 'max:255'];
        $tag = $this->route('inventoryTag');
        $name = $this->input('name');

        if (
            $tag instanceof InventoryTag
            && is_string($name)
            && mb_strtolower(trim($name)) !== mb_strtolower(trim((string) $tag->name))
        ) {
            $rules[] = Rule::unique('inventory_tags', 'name')->ignore($tag->id);
        }

        return $rules;
    }
}
