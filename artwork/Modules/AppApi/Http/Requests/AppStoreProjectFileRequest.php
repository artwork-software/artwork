<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Core\FileHandling\Upload\ReadsValidatedUpload;
use Illuminate\Foundation\Http\FormRequest;

class AppStoreProjectFileRequest extends FormRequest
{
    use ReadsValidatedUpload;

    /**
     * Size and type limits come from the instance's file settings and the upload area
     * (ProjectFileUploadService), like for web uploads.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file'],
            'tab_id' => ['nullable', 'integer', 'exists:project_tabs,id'],
            'placement_key' => ['nullable', 'string', 'max:255'],
        ];
    }
}
