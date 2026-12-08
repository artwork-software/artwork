<?php

namespace Artwork\Modules\Crm\Http\Requests;

use Artwork\Core\FileHandling\Upload\ReadsValidatedUpload;
use Artwork\Core\FileHandling\Upload\SafeUploadFile;
use Artwork\Modules\Crm\Services\CrmPropertyFileService;

class UploadCrmPropertyFileRequest extends CrmPropertyFileRequest
{
    use ReadsValidatedUpload;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'file' => [
                'required',
                'file',
                'mimes:' . CrmPropertyFileService::ALLOWED_EXTENSIONS,
                'max:' . CrmPropertyFileService::MAX_KILOBYTES,
                new SafeUploadFile(),
            ],
        ];
    }
}
