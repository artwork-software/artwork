<?php

namespace Artwork\Modules\Project\Http\Requests;

use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Support\ComponentTextLimit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Rechteprüfung liegt auf der Routengruppe (can:change project settings).
 */
class StoreComponentRequest extends FormRequest
{
    public const PERMISSION_TYPES = ['allSeeAndEdit', 'allSeeSomeEdit', 'someSeeSomeEdit'];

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
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(ProjectTabComponentEnum::class)],
            'data' => ['nullable', 'array'],
            ...ComponentTextLimit::settingRules(),
            'permission_type' => ['nullable', 'string', Rule::in(self::PERMISSION_TYPES)],
            // Genannte Bearbeiter:innen dürfen auch ohne Schreibrecht im Projekt schreiben
            'edit_without_project_write' => ['sometimes', 'boolean'],
            'users' => ['nullable', 'array'],
            'users.*.user_id' => ['required', 'integer', 'exists:users,id'],
            'users.*.can_write' => ['nullable', 'boolean'],
            'departments' => ['nullable', 'array'],
            'departments.*.department_id' => ['required', 'integer', 'exists:departments,id'],
            'departments.*.can_write' => ['nullable', 'boolean'],
        ];
    }
}
