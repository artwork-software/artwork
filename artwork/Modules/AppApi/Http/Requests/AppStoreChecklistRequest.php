<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AppStoreChecklistRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'private' => ['required', 'boolean'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'tab_id' => ['nullable', 'integer', 'exists:project_tabs,id'],
        ];
    }
}
