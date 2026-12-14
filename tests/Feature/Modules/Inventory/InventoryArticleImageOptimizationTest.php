<?php

namespace Tests\Feature\Modules\Inventory;

use App\Jobs\GenerateInventoryArticleImageThumbnail;
use App\Jobs\OptimizeInventoryArticleImages;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleImage;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Services\InventoryArticleImageService;
use Artwork\Modules\Inventory\Services\InventoryImageCompressor;
use Artwork\Modules\Inventory\Services\InventoryImageOptimizationService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Artikelbilder verkleinert speichern: neue Bilder beim Hochladen, Hintergrundlauf für den Bestand und
 * die Grenzen dessen, was beim Verkleinern verloren gehen darf.
 */
final class InventoryArticleImageOptimizationTest extends FeatureTestCase
{
    private InventoryArticle $article;

    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(\Imagick::class)) {
            $this->markTestSkipped('Imagick is required to reduce images.');
        }

        Storage::fake('public');
        // Der Bestandslauf braucht eine echte Warteschlange und die Verdichtungsprogramme. Die Abläufe des
        // Laufs werden auch ohne installierte Programme geprüft: was sie leisten, prüfen die Tests mit
        // requirePrograms().
        config(['queue.default' => 'database']);
        $this->app->instance(InventoryImageCompressor::class, new class extends InventoryImageCompressor {
            public function isAvailable(): bool
            {
                return true;
            }
        });
        $this->actingAsAdmin();
        $this->article = InventoryArticle::factory()->create();
        // Die Abläufe unten prüfen das Verkleinern; der Standard „Originale behalten“ hat eigene Tests
        $this->keepOriginals(false);
    }

    private function keepOriginals(bool $keep): void
    {
        $settings = app(GeneralSettings::class);
        $settings->inventory_article_image_keep_original = $keep;
        $settings->save();
    }

    /**
     * Legt ein detailreiches Testfoto (Farbverlauf mit Rauschen und Kanten) auf der Bildablage ab.
     */
    private function putPhoto(
        string $name,
        int $width,
        int $height,
        string $format = 'jpeg',
        int $quality = 95
    ): string {
        $image = new \Imagick();
        $image->newPseudoImage($width, $height, 'plasma:fractal');
        $draw = new \ImagickDraw();
        $draw->setFillColor('white');
        $draw->setStrokeColor('black');
        $draw->setStrokeWidth(max(2, intdiv($width, 600)));
        $draw->rectangle($width * 0.2, $height * 0.2, $width * 0.6, $height * 0.5);
        $draw->line(0, 0, $width, $height);
        $draw->circle($width * 0.7, $height * 0.7, $width * 0.8, $height * 0.7);
        $image->drawImage($draw);
        $image->setImageFormat($format);
        $image->setImageCompressionQuality($quality);

        $path = 'inventory_articles/' . $name;
        Storage::disk('public')->put($path, $image->getImageBlob());
        $image->clear();

        return $path;
    }

    /**
     * JPEG mit Aufnahmedaten „um 90 Grad gedreht“ (Orientation 6), wie ein hochkant gehaltenes Handy sie schreibt.
     */
    private function putJpegTakenUpright(string $name, int $width, int $height): string
    {
        $image = new \Imagick();
        $image->newPseudoImage($width, $height, 'plasma:fractal');
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(95);
        $jpeg = $image->getImageBlob();
        $exif = "Exif\0\0MM\x00\x2A\x00\x00\x00\x08\x00\x01"
            . "\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00\x00\x00\x00\x00";
        $jpeg = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
        $path = 'inventory_articles/' . $name;
        Storage::disk('public')->put($path, $jpeg);

        return $path;
    }

    /**
     * PNG mit durchsichtiger Ecke oben links (600 × 600).
     */
    private function putTransparentPng(string $name, int $width, int $height): string
    {
        $image = new \Imagick();
        $image->newPseudoImage($width, $height, 'plasma:fractal');
        $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_SET);
        $hole = new \Imagick();
        $hole->newImage(600, 600, new \ImagickPixel('black'));
        $image->compositeImage($hole, \Imagick::COMPOSITE_DSTOUT, 0, 0);
        $image->setImageFormat('png');
        $path = 'inventory_articles/' . $name;
        Storage::disk('public')->put($path, $image->getImageBlob());

        return $path;
    }

    private function colourProfile(): string
    {
        $candidates = [
            '/usr/share/color/icc/colord/DisplayP3Compat-v4.icc',
            '/usr/share/color/icc/ghostscript/srgb.icc',
        ];
        foreach ($candidates as $candidate) {
            if (is_readable($candidate)) {
                return (string) file_get_contents($candidate);
            }
        }

        $this->markTestSkipped('No colour profile available on this machine.');
    }

    private function imageRow(string $path, array $attributes = []): InventoryArticleImage
    {
        return InventoryArticleImage::factory()->create($attributes + [
            'inventory_article_id' => $this->article->id,
            'image' => $path,
            'thumbnail' => null,
        ]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function dimensions(string $path): array
    {
        $size = getimagesize(Storage::disk('public')->path($path));

        return [(int) $size[0], (int) $size[1]];
    }

    private function service(): InventoryArticleImageService
    {
        return app(InventoryArticleImageService::class);
    }

    private function optimization(): InventoryImageOptimizationService
    {
        return app(InventoryImageOptimizationService::class);
    }

    /**
     * Die Verdichtung braucht jpegoptim, pngquant und optipng; ohne sie (z. B. in der CI) wird übersprungen.
     */
    private function requirePrograms(): void
    {
        if (!Process::run('command -v jpegoptim && command -v pngquant && command -v optipng')->successful()) {
            $this->markTestSkipped('jpegoptim, pngquant and optipng are required to compress images.');
        }
    }

    #[Test]
    public function compressorShrinksAHighQualityJpegLossy(): void
    {
        $this->requirePrograms();
        $path = $this->putPhoto('verdichten.jpg', 1200, 900);
        $absolutePath = Storage::disk('public')->path($path);
        $sizeBefore = filesize($absolutePath);

        app(InventoryImageCompressor::class)->compressJpeg($absolutePath, true);

        clearstatcache(true, $absolutePath);
        $this->assertLessThan($sizeBefore, filesize($absolutePath));
        $this->assertSame([1200, 900], $this->dimensions($path));
    }

    #[Test]
    public function compressorKeepsPixelsWhenNotLossy(): void
    {
        $this->requirePrograms();
        $path = $this->putPhoto('verlustfrei.jpg', 1200, 900, 'jpeg', 60);
        $absolutePath = Storage::disk('public')->path($path);
        $original = new \Imagick($absolutePath);

        app(InventoryImageCompressor::class)->compressJpeg($absolutePath, false);

        $compressed = new \Imagick($absolutePath);
        $this->assertSame(0.0, (float) $original->compareImages($compressed, \Imagick::METRIC_ABSOLUTEERRORMETRIC)[1]);
    }

    #[Test]
    public function compressorWithoutProgramsLeavesFilesUntouched(): void
    {
        $jpeg = Storage::disk('public')->path($this->putPhoto('ohne.jpg', 1200, 900));
        $png = Storage::disk('public')->path($this->putPhoto('ohne.png', 600, 400, 'png'));
        $jpegHash = md5_file($jpeg);
        $pngHash = md5_file($png);
        $compressor = new InventoryImageCompressor('/nonexistent/');

        $compressor->compressJpeg($jpeg, true);
        $compressor->compressPng($png);

        $this->assertSame($jpegHash, md5_file($jpeg));
        $this->assertSame($pngHash, md5_file($png));
    }

    #[Test]
    public function withoutTheProgramsTheRunDoesNotStartAndNoImageCountsAsChecked(): void
    {
        config(['queue.default' => 'database']);
        $this->app->instance(InventoryImageCompressor::class, new InventoryImageCompressor('/nonexistent/'));
        $image = $this->imageRow($this->putPhoto('wartet.jpg', 1200, 900));
        Bus::fake([OptimizeInventoryArticleImages::class]);

        $this->assertSame('tools', $this->optimization()->blocker());
        $this->assertFalse($this->optimization()->start());
        $this->artisan('artwork:inventory:optimize-article-images')
            ->expectsOutputToContain('jpegoptim, pngquant and optipng')
            ->assertSuccessful();
        // Ein Worker ohne die Programme vermerkt ebenfalls nichts
        (new GenerateInventoryArticleImageThumbnail($image))->handle($this->service());

        Bus::assertNotDispatched(OptimizeInventoryArticleImages::class);
        $this->assertNull($image->fresh()->optimized_at);
    }

    #[Test]
    public function withTheSyncQueueTheRunDoesNotStartInsideTheUpdate(): void
    {
        $this->requirePrograms();
        config(['queue.default' => 'sync']);
        $this->imageRow($this->putPhoto('sync.jpg', 1200, 900));
        Bus::fake([OptimizeInventoryArticleImages::class]);

        $this->assertSame('sync', $this->optimization()->blocker());
        $this->artisan('artwork:inventory:optimize-article-images')
            ->expectsOutputToContain('QUEUE_CONNECTION')
            ->assertSuccessful();

        Bus::assertNotDispatched(OptimizeInventoryArticleImages::class);
    }

    #[Test]
    public function largeImagesAreReducedToTheLongestEdgeAndKeepPathFormatAndProportions(): void
    {
        $landscape = $this->putPhoto('quer.jpg', 4000, 3000);
        $portrait = $this->putPhoto('hoch.jpg', 3000, 4000);
        $sizeBefore = Storage::disk('public')->size($landscape);

        $outcome = $this->service()->optimize($landscape);
        $this->service()->optimize($portrait);

        $this->assertSame(InventoryArticleImageService::OPTIMIZE_SHRUNK, $outcome['status']);
        $this->assertSame($sizeBefore, $outcome['bytes_before']);
        $this->assertSame(Storage::disk('public')->size($landscape), $outcome['bytes_after']);
        $this->assertLessThan($sizeBefore / 2, $outcome['bytes_after']);
        $this->assertSame([2400, 1800], $this->dimensions($landscape));
        $this->assertSame([1800, 2400], $this->dimensions($portrait));
        $this->assertSame('image/jpeg', Storage::disk('public')->mimeType($landscape));
        $this->assertSame([], glob(Storage::disk('public')->path('inventory_articles') . '/*.optimizing*'));
    }

    #[Test]
    public function smallHighQualityJpegsAreRecompressedAtTheirSize(): void
    {
        $this->requirePrograms();
        $path = $this->putPhoto('klein.jpg', 2400, 1600);

        $outcome = $this->service()->optimize($path);

        $this->assertSame(InventoryArticleImageService::OPTIMIZE_SHRUNK, $outcome['status']);
        $this->assertLessThan($outcome['bytes_before'], $outcome['bytes_after']);
        $this->assertSame([2400, 1600], $this->dimensions($path));
        $this->assertSame([], glob(Storage::disk('public')->path('inventory_articles') . '/*.optimizing*'));
    }

    #[Test]
    public function lowQualityJpegsKeepTheirPixels(): void
    {
        $this->requirePrograms();
        $path = $this->putPhoto('schwach.jpg', 1200, 900, 'jpeg', 60);
        $original = new \Imagick(Storage::disk('public')->path($path));

        $outcome = $this->service()->optimize($path);

        $this->assertContains(
            $outcome['status'],
            [InventoryArticleImageService::OPTIMIZE_SHRUNK, InventoryArticleImageService::OPTIMIZE_UNCHANGED]
        );
        $optimized = new \Imagick(Storage::disk('public')->path($path));
        $this->assertSame(0.0, (float) $original->compareImages($optimized, \Imagick::METRIC_ABSOLUTEERRORMETRIC)[1]);
    }

    #[Test]
    public function smallJpegsTakenUprightAreTurnedUpright(): void
    {
        $this->requirePrograms();
        $path = $this->putJpegTakenUpright('hochkant-klein.jpg', 1200, 900);

        $this->service()->optimize($path);

        $optimized = new \Imagick(Storage::disk('public')->path($path));
        $this->assertSame([900, 1200], [$optimized->getImageWidth(), $optimized->getImageHeight()]);
        $this->assertContains(
            $optimized->getImageOrientation(),
            [\Imagick::ORIENTATION_TOPLEFT, \Imagick::ORIENTATION_UNDEFINED]
        );
        $this->assertSame([], $optimized->getImageProperties('exif:*'));
    }

    #[Test]
    public function theColourProfileSurvivesOnSmallImages(): void
    {
        $this->requirePrograms();
        $profile = $this->colourProfile();
        $image = new \Imagick();
        $image->newPseudoImage(1200, 800, 'plasma:fractal');
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(95);
        $image->profileImage('icc', $profile);
        Storage::disk('public')->put('inventory_articles/profil-klein.jpg', $image->getImageBlob());

        $this->assertSame(
            InventoryArticleImageService::OPTIMIZE_SHRUNK,
            $this->service()->optimize('inventory_articles/profil-klein.jpg')['status']
        );

        $optimized = new \Imagick(Storage::disk('public')->path('inventory_articles/profil-klein.jpg'));
        $this->assertSame($profile, $optimized->getImageProfiles('icc', true)['icc'] ?? null);
    }

    #[Test]
    public function smallPngsAreCompressedAndKeepTransparency(): void
    {
        $this->requirePrograms();
        $path = $this->putTransparentPng('frei-klein.png', 1200, 800);

        $outcome = $this->service()->optimize($path);

        $this->assertSame(InventoryArticleImageService::OPTIMIZE_SHRUNK, $outcome['status']);
        $optimized = new \Imagick(Storage::disk('public')->path($path));
        $this->assertSame('PNG', $optimized->getImageFormat());
        $this->assertSame([1200, 800], [$optimized->getImageWidth(), $optimized->getImageHeight()]);
        $this->assertEqualsWithDelta(
            0.0,
            $optimized->getImagePixelColor(5, 5)->getColorValue(\Imagick::COLOR_ALPHA),
            0.01
        );
    }

    #[Test]
    public function cmykJpegsStayCmyk(): void
    {
        $this->requirePrograms();
        $image = new \Imagick();
        $image->newPseudoImage(1200, 900, 'plasma:fractal');
        $image->transformImageColorspace(\Imagick::COLORSPACE_CMYK);
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(95);
        Storage::disk('public')->put('inventory_articles/druck.jpg', $image->getImageBlob());

        $this->service()->optimize('inventory_articles/druck.jpg');

        $optimized = new \Imagick(Storage::disk('public')->path('inventory_articles/druck.jpg'));
        $this->assertSame(\Imagick::COLORSPACE_CMYK, $optimized->getImageColorspace());
    }

    #[Test]
    public function aPathSharedByTwoRowsIsOptimizedOnce(): void
    {
        $this->requirePrograms();
        $path = $this->putPhoto('geteilt.jpg', 1200, 900);
        $this->service()->optimize($path);
        $hashAfterFirstRun = md5((string) Storage::disk('public')->get($path));

        $outcome = $this->service()->optimize($path);

        $this->assertSame(InventoryArticleImageService::OPTIMIZE_UNCHANGED, $outcome['status']);
        $this->assertSame($hashAfterFirstRun, md5((string) Storage::disk('public')->get($path)));
    }

    #[Test]
    public function photoPngsWithoutFittingPaletteStayIntact(): void
    {
        $this->requirePrograms();
        $path = $this->putPhoto('foto.png', 1200, 800, 'png');
        $original = new \Imagick(Storage::disk('public')->path($path));

        $outcome = $this->service()->optimize($path);

        $this->assertNotSame(InventoryArticleImageService::OPTIMIZE_FAILED, $outcome['status']);
        $optimized = new \Imagick(Storage::disk('public')->path($path));
        $this->assertSame([1200, 800], [$optimized->getImageWidth(), $optimized->getImageHeight()]);
        // PSNR taugt hier nicht: für identische Bilder meldet Imagick 0 statt unendlich.
        $this->assertLessThan(
            0.02,
            $original->compareImages($optimized, \Imagick::METRIC_ROOTMEANSQUAREDERROR)[1]
        );
    }

    #[Test]
    public function reducingASecondTimeChangesNothing(): void
    {
        $path = $this->putPhoto('zweimal.jpg', 3600, 2400);
        $this->service()->optimize($path);
        $hashAfterFirstRun = md5((string) Storage::disk('public')->get($path));

        $outcome = $this->service()->optimize($path);

        $this->assertSame(InventoryArticleImageService::OPTIMIZE_UNCHANGED, $outcome['status']);
        $this->assertSame($hashAfterFirstRun, md5((string) Storage::disk('public')->get($path)));
    }

    #[Test]
    public function transparentPngsStayPngWithTransparency(): void
    {
        $this->putTransparentPng('frei.png', 3000, 2000);

        $outcome = $this->service()->optimize('inventory_articles/frei.png');

        $this->assertSame(InventoryArticleImageService::OPTIMIZE_SHRUNK, $outcome['status']);
        $reduced = new \Imagick(Storage::disk('public')->path('inventory_articles/frei.png'));
        $this->assertSame('PNG', $reduced->getImageFormat());
        $this->assertSame(2400, $reduced->getImageWidth());
        $this->assertTrue((bool) $reduced->getImageAlphaChannel());
        $this->assertEqualsWithDelta(
            0.0,
            $reduced->getImagePixelColor(5, 5)->getColorValue(\Imagick::COLOR_ALPHA),
            0.01
        );
    }

    #[Test]
    public function photosTakenUprightAreStillUprightAndLoseTheirCaptureData(): void
    {
        $this->putJpegTakenUpright('gedreht.jpg', 4000, 3000);
        $source = new \Imagick(Storage::disk('public')->path('inventory_articles/gedreht.jpg'));
        $this->assertSame(\Imagick::ORIENTATION_RIGHTTOP, $source->getImageOrientation());

        $this->service()->optimize('inventory_articles/gedreht.jpg');

        $reduced = new \Imagick(Storage::disk('public')->path('inventory_articles/gedreht.jpg'));
        $this->assertSame([1800, 2400], [$reduced->getImageWidth(), $reduced->getImageHeight()]);
        $this->assertContains(
            $reduced->getImageOrientation(),
            [\Imagick::ORIENTATION_TOPLEFT, \Imagick::ORIENTATION_UNDEFINED]
        );
        $this->assertSame([], $reduced->getImageProperties('exif:*'));
    }

    #[Test]
    public function theColourProfileSurvivesReducing(): void
    {
        $profile = $this->colourProfile();
        $image = new \Imagick();
        $image->newPseudoImage(3000, 2000, 'plasma:fractal');
        $image->setImageFormat('jpeg');
        $image->profileImage('icc', $profile);
        Storage::disk('public')->put('inventory_articles/profil.jpg', $image->getImageBlob());

        $this->service()->optimize('inventory_articles/profil.jpg');

        $reduced = new \Imagick(Storage::disk('public')->path('inventory_articles/profil.jpg'));
        $this->assertSame($profile, $reduced->getImageProfiles('icc', true)['icc'] ?? null);
    }

    #[Test]
    public function unreadableAndUnsupportedFilesAreLeftAlone(): void
    {
        Storage::disk('public')->put('inventory_articles/kaputt.jpg', 'kein bild');
        Storage::disk('public')->put('inventory_articles/zeichnung.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $this->assertSame(
            InventoryArticleImageService::OPTIMIZE_UNCHANGED,
            $this->service()->optimize('inventory_articles/kaputt.jpg')['status']
        );
        $this->assertSame(
            InventoryArticleImageService::OPTIMIZE_UNCHANGED,
            $this->service()->optimize('inventory_articles/zeichnung.svg')['status']
        );
        // Größer als das Pixelbudget: wird gar nicht erst dekodiert.
        $plain = new \Imagick();
        $plain->newImage(6000, 4200, new \ImagickPixel('gray'));
        $plain->setImageFormat('png');
        $huge = 'inventory_articles/riesig.png';
        Storage::disk('public')->put($huge, $plain->getImageBlob());
        $hugeHash = md5((string) Storage::disk('public')->get($huge));
        $this->assertSame(InventoryArticleImageService::OPTIMIZE_FAILED, $this->service()->optimize($huge)['status']);
        $this->assertSame($hugeHash, md5((string) Storage::disk('public')->get($huge)));
        $this->assertSame(
            InventoryArticleImageService::OPTIMIZE_FAILED,
            $this->service()->optimize('inventory_articles/fehlt.jpg')['status']
        );
        $this->assertSame('kein bild', Storage::disk('public')->get('inventory_articles/kaputt.jpg'));
    }

    /**
     * Die Messlatte für „wie viel schlechter“: in Bildschirmgröße (1.600 Pixel) darf sich das verkleinerte
     * Bild vom Original kaum unterscheiden, und auf Originalgröße hochgezogen muss es erkennbar dasselbe
     * Bild bleiben. Wer Kantenlänge oder Qualität senkt, läuft in diesen Test.
     */
    #[Test]
    public function theReducedImageStaysCloseToTheOriginal(): void
    {
        $path = $this->putPhoto('qualitaet.jpg', 4000, 3000);
        $original = new \Imagick(Storage::disk('public')->path($path));

        $this->service()->optimize($path);
        $reduced = new \Imagick(Storage::disk('public')->path($path));

        $originalOnScreen = clone $original;
        $originalOnScreen->resizeImage(1600, 0, \Imagick::FILTER_LANCZOS, 1);
        $reducedOnScreen = clone $reduced;
        $reducedOnScreen->resizeImage(1600, 0, \Imagick::FILTER_LANCZOS, 1);
        $onScreen = $originalOnScreen->compareImages($reducedOnScreen, \Imagick::METRIC_PEAKSIGNALTONOISERATIO)[1];

        $reducedEnlarged = clone $reduced;
        $reducedEnlarged->resizeImage(4000, 3000, \Imagick::FILTER_LANCZOS, 1);
        $enlarged = $original->compareImages($reducedEnlarged, \Imagick::METRIC_PEAKSIGNALTONOISERATIO)[1];

        $this->assertGreaterThan(38.0, $onScreen, 'Screen-size view differs too much from the original.');
        $this->assertGreaterThan(30.0, $enlarged, 'Enlarged view differs too much from the original.');
    }

    #[Test]
    public function withOriginalsKeptUploadsStayUntouchedAndTheRunNeverStarts(): void
    {
        $this->keepOriginals(true);
        $waiting = $this->imageRow($this->putPhoto('bestand.jpg', 2600, 200));

        $this->post(route('inventory-management.articles.store'), $this->uploadPayload())
            ->assertSessionHasNoErrors();
        $image = $this->processUpload();

        $this->assertSame([3000, 2000], $this->dimensions($image->image));
        $this->assertNull($image->optimized_at);
        $this->assertNotNull($image->thumbnail);

        $this->assertSame('keep_original', $this->optimization()->blocker());
        $this->assertFalse($this->optimization()->start());
        $this->artisan('artwork:inventory:optimize-article-images')->assertSuccessful();
        Bus::assertNotDispatched(OptimizeInventoryArticleImages::class);
        $this->assertNull($waiting->fresh()->optimized_at);
    }

    #[Test]
    public function switchingToKeepOriginalsStopsARunningRunBeforeTheNextImage(): void
    {
        $waiting = $this->imageRow($this->putPhoto('wartet.jpg', 2600, 200));
        $this->assertTrue($this->optimization()->start());
        $runId = $this->optimization()->status()['run_id'];

        $this->keepOriginals(true);

        $this->assertNull($this->optimization()->processBlock($runId, 0));
        $this->assertNull($waiting->fresh()->optimized_at);
        $this->assertSame([2600, 200], $this->dimensions($waiting->image));
        $this->assertSame(
            InventoryImageOptimizationService::STATUS_FINISHED,
            $this->optimization()->status()['status']
        );
    }

    #[Test]
    public function theSwitchIsSavedByTheInventorySettingsAndDefaultsToKeepingOriginals(): void
    {
        $this->assertTrue(
            (new \ReflectionProperty(GeneralSettings::class, 'inventory_article_image_keep_original'))
                ->getDefaultValue()
        );

        $route = route('inventory-management.settings.general.update-article-image-keep-original');
        $this->patch($route, ['inventory_article_image_keep_original' => true])->assertRedirect();
        $this->assertTrue(app(GeneralSettings::class)->refresh()->inventory_article_image_keep_original);

        $this->patch($route, ['inventory_article_image_keep_original' => 'vielleicht'])
            ->assertSessionHasErrors('inventory_article_image_keep_original');
    }

    #[Test]
    public function newUploadsAreOptimizedWhenOriginalsAreNotKept(): void
    {
        $this->post(route('inventory-management.articles.store'), $this->uploadPayload())
            ->assertSessionHasNoErrors();

        $image = $this->processUpload();
        $this->assertSame([2400, 1600], $this->dimensions($image->image));
        $this->assertNotNull($image->optimized_at);
        $this->assertNotNull($image->thumbnail);
    }

    #[Test]
    public function theProgressNeedsTheSettingsPermission(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $this->getJson(route('inventory-management.settings.general.article-image-optimization.status'))
            ->assertForbidden();
    }

    #[Test]
    public function theRunWorksThroughTheWholeStockInBlocks(): void
    {
        $this->requirePrograms();
        $large = [];
        for ($i = 0; $i < InventoryImageOptimizationService::BLOCK_SIZE + 3; $i++) {
            $large[] = $this->imageRow($this->putPhoto("gross-$i.jpg", 2600, 200));
        }
        $small = $this->imageRow($this->putPhoto('klein.jpg', 800, 600));
        $missing = $this->imageRow('inventory_articles/gibt-es-nicht.jpg');
        $trashed = $this->imageRow($this->putPhoto('papierkorb.jpg', 2600, 200));
        $trashed->delete();
        Storage::disk('public')->put('inventory_articles/kaputt.jpg', 'kein bild');
        $broken = $this->imageRow('inventory_articles/kaputt.jpg');
        $smallSizeBefore = Storage::disk('public')->size($small->image);

        $this->artisan('artwork:inventory:optimize-article-images')->assertSuccessful();
        $this->assertSame(
            InventoryImageOptimizationService::STATUS_RUNNING,
            $this->optimization()->status()['status']
        );

        // Der erste Block reicht den Lauf an den nächsten weiter.
        $runId = $this->optimization()->status()['run_id'];
        (new OptimizeInventoryArticleImages($runId))->handle($this->optimization());
        $lastOfFirstBlock = $large[InventoryImageOptimizationService::BLOCK_SIZE - 1]->id;
        Bus::assertDispatched(
            OptimizeInventoryArticleImages::class,
            static fn (OptimizeInventoryArticleImages $job): bool => $job->afterId === $lastOfFirstBlock
        );
        $this->assertSame(7, $this->optimization()->status()['remaining']);

        $this->runQueuedBlocks();

        $response = $this->getJson(
            route('inventory-management.settings.general.article-image-optimization.status')
        )->assertOk();
        $response->assertJson([
            'status' => InventoryImageOptimizationService::STATUS_FINISHED,
            'checked' => count($large) + 4,
            'shrunk' => count($large) + 2,
            'failed' => 0,
            'remaining' => 0,
            'total' => count($large) + 4,
        ]);
        $this->assertGreaterThan(0, $response->json('bytes_saved'));
        foreach ($large as $row) {
            $this->assertSame(2400, $this->dimensions($row->image)[0]);
        }
        $this->assertSame(2400, $this->dimensions($trashed->image)[0]);
        $this->assertSame([800, 600], $this->dimensions($small->image));
        $this->assertLessThan($smallSizeBefore, Storage::disk('public')->size($small->image));
        $this->assertSame('kein bild', Storage::disk('public')->get($broken->image));
        $this->assertNotNull($missing->refresh()->optimized_at);
        $this->assertSame(0, InventoryArticleImage::withTrashed()->whereNull('optimized_at')->count());
    }

    #[Test]
    public function theUpdateStartsTheRunOnlyWhenNeeded(): void
    {
        $this->artisan('artwork:inventory:optimize-article-images')->assertSuccessful();
        Bus::assertNotDispatched(OptimizeInventoryArticleImages::class);

        $this->imageRow($this->putPhoto('wartet.jpg', 2600, 200));
        $this->artisan('artwork:inventory:optimize-article-images')->assertSuccessful();
        $this->artisan('artwork:inventory:optimize-article-images')->assertSuccessful();

        Bus::assertDispatchedTimes(OptimizeInventoryArticleImages::class, 1);
        $this->assertSame(
            InventoryImageOptimizationService::STATUS_RUNNING,
            $this->optimization()->status()['status']
        );
    }

    #[Test]
    public function aNewRunSkipsWhatWasAlreadyCheckedAndAnOldRunsBlocksAreIgnored(): void
    {
        $checked = $this->imageRow($this->putPhoto('fertig.jpg', 2600, 200), ['optimized_at' => now()->subDay()]);
        $open = $this->imageRow($this->putPhoto('offen.jpg', 2600, 200));

        $this->optimization()->start();
        $firstRun = $this->optimization()->status()['run_id'];
        $this->optimization()->markFailed($firstRun);
        $this->optimization()->start();
        $secondRun = $this->optimization()->status()['run_id'];

        $this->assertNull($this->optimization()->processBlock($firstRun, 0));
        $this->assertSame(2600, $this->dimensions($open->image)[0]);

        $this->assertNull($this->optimization()->processBlock($secondRun, 0));
        $this->assertSame(2400, $this->dimensions($open->image)[0]);
        $this->assertSame(2600, $this->dimensions($checked->image)[0]);
        $this->assertSame(1, $this->optimization()->status()['checked']);
        $this->assertSame(
            InventoryImageOptimizationService::STATUS_FINISHED,
            $this->optimization()->status()['status']
        );
    }

    #[Test]
    public function anImageThatKilledTheWorkerIsMarkedAndSkipped(): void
    {
        $first = $this->imageRow($this->putPhoto('eins.jpg', 2600, 200));
        $second = $this->imageRow($this->putPhoto('zwei.jpg', 2600, 200));

        $this->optimization()->start();
        $runId = $this->optimization()->status()['run_id'];
        // Der Lauf stirbt, während er am ersten Bild arbeitet.
        $state = cache()->get('inventory:article-image-optimization');
        cache()->forever('inventory:article-image-optimization', ['cursor' => $first->id] + $state);
        (new OptimizeInventoryArticleImages($runId))->failed();

        $status = $this->optimization()->status();
        $this->assertSame(InventoryImageOptimizationService::STATUS_FAILED, $status['status']);
        $this->assertSame(1, $status['failed']);
        $this->assertNotNull($first->refresh()->optimized_at);

        $this->assertTrue($this->optimization()->start());
        $this->runQueuedBlocks();

        $this->assertSame(2600, $this->dimensions($first->image)[0]);
        $this->assertSame(2400, $this->dimensions($second->image)[0]);
        $this->assertSame(0, $this->optimization()->status()['remaining']);
    }

    #[Test]
    public function theSettingsPageCarriesTheRunState(): void
    {
        $this->imageRow($this->putPhoto('eins.jpg', 800, 600));

        $this->get(route('inventory-management.settings.general'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('inventoryArticleImageKeepOriginal', false)
                ->where('imageOptimization.status', InventoryImageOptimizationService::STATUS_IDLE)
                ->where('imageOptimization.total', 1)
                ->where('imageOptimization.remaining', 1)
                ->where('imageOptimization.max_dimension', 2400));
    }

    /**
     * Die Testbasis fängt Hintergrund-Jobs ab, der Job nach dem Hochladen läuft hier deshalb von Hand.
     */
    private function processUpload(): InventoryArticleImage
    {
        $image = InventoryArticleImage::query()->latest('id')->firstOrFail();
        Bus::assertDispatched(GenerateInventoryArticleImageThumbnail::class);
        (new GenerateInventoryArticleImageThumbnail($image))->handle($this->service());

        return $image->refresh();
    }

    /**
     * Arbeitet alle Blöcke des laufenden Laufs ab, wie es die Warteschlange tun würde.
     */
    private function runQueuedBlocks(): void
    {
        $state = $this->optimization()->status();
        $afterId = $state['cursor'];

        while ($afterId !== null) {
            $afterId = $this->optimization()->processBlock($state['run_id'], $afterId);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadPayload(): array
    {
        return [
            'name' => 'Testartikel',
            'description' => '',
            'inventory_category_id' => InventoryCategory::factory()->create()->id,
            'quantity' => 1,
            'is_detailed_quantity' => false,
            'main_image_index' => 0,
            'newImages' => [UploadedFile::fake()->image('foto.jpg', 3000, 2000)],
        ];
    }
}
