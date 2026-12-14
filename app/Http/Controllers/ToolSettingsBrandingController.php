<?php

namespace App\Http\Controllers;

use Artwork\Core\FileHandling\Naming\StoredFileName;
use Artwork\Core\FileHandling\Upload\ArtworkFileTypes;
use Artwork\Core\FileHandling\Upload\HandlesFileUpload;
use Artwork\Modules\GeneralSettings\Http\Requests\UploadBrandingGraphicRequest;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\GeneralSettings\Services\GeneralSettingsService;
use Artwork\Modules\System\FileHandling\MimeTypeList;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class ToolSettingsBrandingController extends Controller
{
    use HandlesFileUpload;

    /**
     * Upload-Feld => [Setting mit dem Dateipfad, Ordner auf der public-Disk].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const IMAGES = [
        'smallLogo' => ['small_logo_path', 'logo'],
        'bigLogo' => ['big_logo_path', 'logo'],
        'banner' => ['banner_path', 'banner'],
    ];

    public function __construct(protected readonly GeneralSettingsService $generalSettingsService)
    {
    }

    /**
     * @throws AuthorizationException
     */
    public function index(GeneralSettings $generalSettings): Response
    {
        $this->authorize('view', GeneralSettings::class);

        return Inertia::render('Branding/Index', [
            // Grenzen aus den Datei-Einstellungen (Bereich Branding), damit die Seite vor dem Upload prüft
            'brandingUpload' => [
                'maxFileSizeMb' => max(1, $generalSettings->allowed_branding_file_size),
                'fileTypes' => MimeTypeList::brandingFileTypesAllowedBy(
                    $generalSettings->allowed_branding_file_mimetypes
                ),
            ],
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function update(UploadBrandingGraphicRequest $request, GeneralSettings $generalSettings): RedirectResponse
    {
        $this->authorize('updateImages', $generalSettings);

        foreach (self::IMAGES as $field => [$pathSetting, $directory]) {
            $image = $request->file($field);
            if (!$image) {
                continue;
            }

            $this->handleFile(ArtworkFileTypes::BRANDING, $image);
            $generalSettings->$pathSetting = $image->storeAs(
                $directory,
                StoredFileName::forUpload($image),
                ['disk' => 'public']
            );
        }

        $generalSettings->save();

        return Redirect::back()->with('success', __('flash-messages.branding.update'));
    }

    /**
     * Entfernt ein Branding-Bild: danach greift wieder das Standardbild. Die Datei bleibt auf der Disk, weil
     * bereits versendete Mails das Logo über seine Adresse laden.
     *
     * @throws AuthorizationException
     */
    public function destroy(string $image, GeneralSettings $generalSettings): RedirectResponse
    {
        $this->authorize('updateImages', $generalSettings);

        abort_unless(array_key_exists($image, self::IMAGES), 404);

        $pathSetting = self::IMAGES[$image][0];
        $generalSettings->$pathSetting = '';
        $generalSettings->save();

        return Redirect::back()->with(
            'success',
            __('The image has been removed. The default image is used again.')
        );
    }
}
