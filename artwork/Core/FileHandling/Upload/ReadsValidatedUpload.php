<?php

namespace Artwork\Core\FileHandling\Upload;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * @phpstan-require-extends FormRequest
 */
trait ReadsValidatedUpload
{
    /** The upload of a field the rules validated as a single file. */
    public function uploadedFile(string $key): UploadedFile
    {
        $file = $this->file($key);
        if (!$file instanceof UploadedFile) {
            throw new \LogicException("The field {$key} was validated as a single file.");
        }

        return $file;
    }
}
