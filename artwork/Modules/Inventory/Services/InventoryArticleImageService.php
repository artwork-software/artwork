<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Core\FileHandling\Naming\StoredFileName;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Throwable;

class InventoryArticleImageService
{
    private const STORAGE_DIR = 'inventory_articles';

    private const THUMBNAIL_DIR = 'inventory_articles/thumbnails';

    private const THUMBNAIL_MAX_DIMENSION = 400;

    private const THUMBNAIL_QUALITY = 80;

    private const HEIC_MIME_TYPES = ['image/heic', 'image/heif'];

    private const HEIC_EXTENSIONS = ['heic', 'heif'];

    /**
     * Obergrenze für die Dekodierung (Breite × Höhe): die Validierung erlaubt 8192 px je Kante (67 MP),
     * mehr als 25 MP werden weder konvertiert noch verkleinert.
     */
    public const MAX_PIXELS = 25_000_000;

    /**
     * Verkleinerte Speicherung: längste Kante und Qualität. Gemessen an echten Handyfotos (12 bis 20 MP)
     * bleibt davon rund ein Viertel der Dateigröße übrig, in Bildschirmgröße ohne sichtbaren Unterschied.
     */
    public const DOWNSCALE_MAX_DIMENSION = 2400;

    public const DOWNSCALE_QUALITY = 85;

    public const DOWNSCALE_SHRUNK = 'shrunk';

    public const DOWNSCALE_UNCHANGED = 'unchanged';

    public const DOWNSCALE_FAILED = 'failed';

    /**
     * Formate, die verkleinert werden. Das Format bleibt erhalten, der Pfad ändert sich also nie.
     */
    private const DOWNSCALE_FORMATS = ['JPEG' => 'jpeg', 'PNG' => 'png', 'WEBP' => 'webp'];

    /**
     * Store an uploaded article image as-is. Thumbnail generation and HEIC→JPEG conversion run in
     * the queued job; decoding never happens inside the request.
     *
     * @return array{image: string, thumbnail: string|null}
     */
    public function store(UploadedFile $file): array
    {
        return [
            'image' => $file->storeAs(self::STORAGE_DIR, StoredFileName::forUpload($file), 'public'),
            'thumbnail' => null,
        ];
    }

    public function isHeic(string $imagePath): bool
    {
        if (Str::endsWith(strtolower($imagePath), array_map(static fn ($e) => '.' . $e, self::HEIC_EXTENSIONS))) {
            return true;
        }

        $disk = Storage::disk('public');

        if (!$disk->exists($imagePath)) {
            return false;
        }

        try {
            return in_array(strtolower((string) $disk->mimeType($imagePath)), self::HEIC_MIME_TYPES, true);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Generate a WebP thumbnail for an image that already exists on the
     * public disk. Returns null when the source is missing or cannot be
     * processed (e.g. SVG, corrupt file) — callers fall back to the original.
     */
    public function generateThumbnail(string $imagePath): ?string
    {
        $disk = Storage::disk('public');

        if (!$disk->exists($imagePath) || Str::endsWith(strtolower($imagePath), '.svg')) {
            return null;
        }

        try {
            $this->assertPixelBudget($disk->path($imagePath));

            $image = $this->makeImageManager()->make($disk->path($imagePath));
            $image->resize(
                self::THUMBNAIL_MAX_DIMENSION,
                self::THUMBNAIL_MAX_DIMENSION,
                function ($constraint): void {
                    $constraint->aspectRatio();
                    $constraint->upsize();
                }
            );

            // Hash suffix keeps legacy images from different folders with the
            // same basename from overwriting each other's thumbnail.
            $thumbnailPath = self::THUMBNAIL_DIR . '/'
                . pathinfo($imagePath, PATHINFO_FILENAME)
                . '_' . substr(md5($imagePath), 0, 8)
                . '.webp';

            $disk->put($thumbnailPath, (string) $image->encode('webp', self::THUMBNAIL_QUALITY));

            return $thumbnailPath;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Convert an existing HEIC/HEIF file on the public disk to JPEG and
     * return the new path. Requires Imagick with HEIC support; returns null
     * when conversion is not possible.
     */
    public function convertHeicToJpeg(string $imagePath): ?string
    {
        $disk = Storage::disk('public');

        if (!$disk->exists($imagePath)) {
            return null;
        }

        try {
            $this->assertPixelBudget($disk->path($imagePath));

            $image = $this->makeImageManager('imagick')->make($disk->path($imagePath));
            $newPath = self::STORAGE_DIR . '/' . StoredFileName::forGenerated('jpg', $imagePath);
            $disk->put($newPath, (string) $image->encode('jpg', 90));

            return $newPath;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Verkleinert ein gespeichertes Bild auf DOWNSCALE_MAX_DIMENSION und ersetzt die Datei am selben Pfad.
     * Kleinere Bilder, animierte Bilder, SVG und nicht lesbare Dateien bleiben unangetastet. Die Datei
     * wird nur ersetzt, wenn das Ergebnis kleiner ist.
     *
     * @return array{status: string, bytes_before: int, bytes_after: int}
     */
    public function downscale(string $imagePath): array
    {
        $disk = Storage::disk('public');
        $result = static fn (string $status, int $before = 0, ?int $after = null): array => [
            'status' => $status,
            'bytes_before' => $before,
            'bytes_after' => $after ?? $before,
        ];

        if (!class_exists(\Imagick::class) || !$disk->exists($imagePath)) {
            return $result(self::DOWNSCALE_FAILED);
        }

        $absolutePath = $disk->path($imagePath);
        $bytesBefore = (int) filesize($absolutePath);
        $temporaryPath = $absolutePath . '.optimizing';

        try {
            $size = $this->readDimensions($absolutePath);
            if ($size === null || max($size) <= self::DOWNSCALE_MAX_DIMENSION) {
                return $result(self::DOWNSCALE_UNCHANGED, $bytesBefore);
            }

            $this->assertPixelBudget($absolutePath);

            $image = new \Imagick();
            self::applyImagickResourceLimits($image);
            $image->readImage($absolutePath);

            $format = self::DOWNSCALE_FORMATS[strtoupper($image->getImageFormat())] ?? null;
            if ($format === null || $image->getNumberImages() > 1) {
                $image->clear();

                return $result(self::DOWNSCALE_UNCHANGED, $bytesBefore);
            }

            // Drehung aus den Aufnahmedaten in die Pixel übernehmen, Farbprofil behalten, übrige Metadaten
            // (Aufnahmeort, Gerät) entfernen.
            $image->autoOrient();
            $profiles = $image->getImageProfiles('icc', true);
            $image->stripImage();
            if (isset($profiles['icc'])) {
                $image->profileImage('icc', $profiles['icc']);
            }

            $landscape = $image->getImageWidth() >= $image->getImageHeight();
            $image->resizeImage(
                $landscape ? self::DOWNSCALE_MAX_DIMENSION : 0,
                $landscape ? 0 : self::DOWNSCALE_MAX_DIMENSION,
                \Imagick::FILTER_LANCZOS,
                1
            );

            $image->setImageFormat($format);
            if ($format === 'jpeg') {
                $image->setInterlaceScheme(\Imagick::INTERLACE_JPEG);
            }
            if ($format !== 'png') {
                $image->setImageCompressionQuality(self::DOWNSCALE_QUALITY);
            }

            $blob = $image->getImageBlob();
            $image->clear();

            if (strlen($blob) >= $bytesBefore) {
                return $result(self::DOWNSCALE_UNCHANGED, $bytesBefore);
            }

            // Erst daneben schreiben, dann umbenennen: die Datei ist nie halb geschrieben sichtbar.
            file_put_contents($temporaryPath, $blob);
            rename($temporaryPath, $absolutePath);
            clearstatcache(true, $absolutePath);

            return $result(self::DOWNSCALE_SHRUNK, $bytesBefore, strlen($blob));
        } catch (Throwable) {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }

            return $result(self::DOWNSCALE_FAILED, $bytesBefore);
        }
    }

    /**
     * Vorschau der Verkleinerung, ohne die Datei zu ändern: liefert das verkleinerte Bild als Daten.
     *
     * @return array{width: int, height: int, bytes_before: int, bytes_after: int, mime: string, data: string}|null
     */
    public function downscalePreview(string $imagePath): ?array
    {
        $disk = Storage::disk('public');

        if (!class_exists(\Imagick::class) || !$disk->exists($imagePath)) {
            return null;
        }

        $absolutePath = $disk->path($imagePath);
        $copyPath = self::STORAGE_DIR . '/preview_' . Str::random(16) . '.' . pathinfo($imagePath, PATHINFO_EXTENSION);

        try {
            $size = $this->readDimensions($absolutePath);
            if ($size === null || max($size) <= self::DOWNSCALE_MAX_DIMENSION) {
                return null;
            }

            $disk->copy($imagePath, $copyPath);
            $outcome = $this->downscale($copyPath);
            if ($outcome['status'] !== self::DOWNSCALE_SHRUNK) {
                return null;
            }

            // Hochkant aufgenommene Fotos stehen im Dateikopf quer: Maße so angeben, wie das Bild gezeigt wird.
            $reduced = $this->readDimensions($disk->path($copyPath)) ?? $size;
            if (($size[0] >= $size[1]) !== ($reduced[0] >= $reduced[1])) {
                $size = [$size[1], $size[0]];
            }

            return [
                'width' => $size[0],
                'height' => $size[1],
                'bytes_before' => $outcome['bytes_before'],
                'bytes_after' => $outcome['bytes_after'],
                'mime' => (string) $disk->mimeType($copyPath),
                'data' => base64_encode((string) $disk->get($copyPath)),
            ];
        } catch (Throwable) {
            return null;
        } finally {
            $disk->delete($copyPath);
        }
    }

    /**
     * Breite und Höhe aus dem Dateikopf. Null bei Dateien, die kein lesbares Rasterbild sind (SVG, defekt).
     *
     * @return array{0: int, 1: int}|null
     */
    private function readDimensions(string $absolutePath): ?array
    {
        try {
            $size = getimagesize($absolutePath);
        } catch (Throwable) {
            return null;
        }

        return $size === false ? null : [(int) $size[0], (int) $size[1]];
    }

    /**
     * Header-only-Check (ping) vor dem Dekodieren: mehr als MAX_PIXELS werden nicht verarbeitet.
     */
    private function assertPixelBudget(string $absolutePath): void
    {
        $dimensions = null;

        try {
            // Bei ungültigen Bildern warnt getimagesize (Laravel macht daraus eine Exception → catch)
            $size = getimagesize($absolutePath);
            if ($size !== false) {
                $dimensions = [(int) $size[0], (int) $size[1]];
            }
        } catch (Throwable) {
            $dimensions = null;
        }

        if ($dimensions === null && class_exists(\Imagick::class)) {
            $ping = new \Imagick();
            self::applyImagickResourceLimits($ping);
            $ping->pingImage($absolutePath);
            $dimensions = [$ping->getImageWidth(), $ping->getImageHeight()];
            $ping->clear();
        }

        if ($dimensions !== null && ($dimensions[0] * $dimensions[1]) > self::MAX_PIXELS) {
            throw new \RuntimeException(sprintf(
                'Image exceeds the pixel budget (%d x %d > %d).',
                $dimensions[0],
                $dimensions[1],
                self::MAX_PIXELS
            ));
        }
    }

    /**
     * Imagick-Ressourcenlimits (gelten prozessweit): Speicher 256 MB, Map 512 MB, Disk 1 GB.
     * Die ImageMagick policy.xml des Containers ist nicht Teil des Repos - deshalb hier.
     */
    public static function applyImagickResourceLimits(?\Imagick $imagick = null): void
    {
        if (!class_exists(\Imagick::class)) {
            return;
        }

        try {
            $target = $imagick ?? new \Imagick();
            $target->setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, 256 * 1024 * 1024);
            $target->setResourceLimit(\Imagick::RESOURCETYPE_MAP, 512 * 1024 * 1024);
            $target->setResourceLimit(\Imagick::RESOURCETYPE_DISK, 1024 * 1024 * 1024);
        } catch (Throwable) {
            // Ohne Limits läuft die Verarbeitung weiter.
        }
    }

    private function makeImageManager(?string $driver = null): ImageManager
    {
        self::applyImagickResourceLimits();

        return new ImageManager([
            'driver' => $driver ?? (extension_loaded('imagick') ? 'imagick' : 'gd'),
        ]);
    }
}
