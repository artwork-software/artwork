<?php

namespace Artwork\Modules\Crm\Http\Requests;

use Artwork\Core\FileHandling\Upload\ReadsValidatedUpload;
use Artwork\Core\FileHandling\Upload\SafeUploadFile;

class UpdateCrmProfileImageRequest extends ExistingCrmContactRequest
{
    use ReadsValidatedUpload;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'profile_image' => ['required', 'image', 'max:2048', new SafeUploadFile()],
        ];
    }
}
