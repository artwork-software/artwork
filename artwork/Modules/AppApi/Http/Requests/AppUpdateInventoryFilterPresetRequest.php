<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Renaming a saved inventory filter or making it the default. */
class AppUpdateInventoryFilterPresetRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{name?: string, is_default?: bool}
     */
    public function changes(): array
    {
        return [
            ...$this->has('name') ? ['name' => $this->string('name')->toString()] : [],
            ...$this->has('is_default') ? ['is_default' => $this->boolean('is_default')] : [],
        ];
    }
}
