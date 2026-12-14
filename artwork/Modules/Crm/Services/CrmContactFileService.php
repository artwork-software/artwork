<?php

namespace Artwork\Modules\Crm\Services;

use Artwork\Core\FileHandling\Download\PrivateFileResponse;
use Artwork\Core\FileHandling\Naming\StoredFileName;
use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmProperty;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Replacing a contact's profile image and the files of its upload properties, for the web and the app:
 * the new file is stored, the value points to it, and the previous file goes once nothing uses it.
 * Property files are served from here too.
 */
readonly class CrmContactFileService
{
    private const PROFILE_IMAGE_DIRECTORY = 'crm-profile-images';

    public function __construct(
        private CrmContactService $contacts,
        private CrmPropertyFileService $files,
    ) {
    }

    /** Profile images lie on the public disk; mirrored sources keep their own images untouched. */
    public function replaceProfileImage(CrmContact $contact, UploadedFile $image): void
    {
        $path = $this->store($image, self::PROFILE_IMAGE_DIRECTORY, 'public');
        $previousPath = $contact->profile_image;
        $this->contacts->updateProfileImage($contact, $path);
        $this->files->deleteProfileImage($previousPath, $contact->id);
    }

    /** Property files lie on the private disk and are served only through downloads that check visibility. */
    public function replacePropertyFile(CrmContact $contact, CrmProperty $property, UploadedFile $file): void
    {
        $path = $this->store($file, CrmPropertyFileService::DIRECTORY, 'local');
        $previousPath = $this->storedPath($contact, $property);
        $this->contacts->savePropertyFile(
            $contact,
            $property->id,
            $path,
            $this->files->displayName($file->getClientOriginalName(), $path),
        );
        $this->files->delete($previousPath);
    }

    public function removePropertyFile(CrmContact $contact, CrmProperty $property): void
    {
        $previousPath = $this->storedPath($contact, $property);
        $this->contacts->savePropertyFile($contact, $property->id, null, null);
        $this->files->delete($previousPath);
    }

    /** The file of an upload property, for a user the caller has checked sees the property. */
    public function download(CrmContact $contact, CrmProperty $property, bool $inline): StreamedResponse
    {
        abort_unless($property->type === CrmPropertyTypeEnum::UPLOAD, 404);

        $value = $contact->propertyValues()->where('crm_property_id', $property->id)->first(['value', 'file_name']);
        $path = $this->files->normalisePath($value?->value);
        abort_if($path === null, 404);

        // Altbestand ohne gespeicherten Namen: Hash-Name der Datei
        return PrivateFileResponse::make($path, $value?->file_name ?? basename($path), $inline);
    }

    public function storedPath(CrmContact $contact, CrmProperty $property): ?string
    {
        return $this->files->normalisePath(
            $contact->propertyValues()->where('crm_property_id', $property->id)->value('value')
        );
    }

    private function store(UploadedFile $file, string $directory, string $disk): string
    {
        $path = $file->storeAs($directory, StoredFileName::forUpload($file), $disk);
        if ($path === false) {
            throw new \RuntimeException('The uploaded file could not be stored.');
        }

        return $path;
    }
}
