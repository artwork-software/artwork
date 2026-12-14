<?php

namespace Artwork\Modules\GeneralSettings\Http\Requests;

use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\System\FileHandling\MimeTypeList;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UploadBrandingGraphicRequest extends FormRequest
{
    /** Felder des Branding-Uploads: kleines Logo, großes Logo, Login-Illustration. */
    public const IMAGE_FIELDS = ['smallLogo', 'bigLogo', 'banner'];

    /**
     * Größe und Dateitypen kommen aus den Datei-Einstellungen (Bereich Branding). Die Typen sind die
     * Schnittmenge mit den Rasterformaten, die der Branding-Upload annimmt: public-Disk, kein SVG/HTML.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $fileTypes = $this->allowedFileTypes();
        $typeRule = $fileTypes === []
            ? static function (string $attribute, mixed $value, Closure $fail): void {
                $fail(__('No image format is enabled for branding in the file settings.'));
            }
            : 'mimes:' . implode(',', $fileTypes);
        $imageRule = ['nullable', 'file', 'image', $typeRule, 'max:' . ($this->maxFileSizeMb() * 1024)];

        return array_fill_keys(self::IMAGE_FIELDS, $imageRule);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $tooLarge = __('The image may be at most :size MB.', ['size' => $this->maxFileSizeMb()]);
        $fileTypes = $this->allowedFileTypes();
        $wrongType = $fileTypes === []
            ? __('No image format is enabled for branding in the file settings.')
            : __('Only these image formats are allowed: :formats.', ['formats' => implode(', ', $fileTypes)]);

        $messages = [];
        foreach (self::IMAGE_FIELDS as $field) {
            $messages[$field . '.max'] = $tooLarge;
            $messages[$field . '.mimes'] = $wrongType;
            $messages[$field . '.image'] = $wrongType;
        }

        return $messages;
    }

    /**
     * @return list<string>
     */
    private function allowedFileTypes(): array
    {
        return MimeTypeList::brandingFileTypesAllowedBy(
            app(GeneralSettings::class)->allowed_branding_file_mimetypes
        );
    }

    private function maxFileSizeMb(): int
    {
        return max(1, app(GeneralSettings::class)->allowed_branding_file_size);
    }
}
