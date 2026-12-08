<?php

namespace Artwork\Modules\Crm\Http\Requests;

class RenameCrmPropertyFileRequest extends CrmPropertyFileRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'file_name' => ['required', 'string', 'max:200'],
        ];
    }
}
