<?php

namespace Tests\Feature\Modules\Inventory;

use App\Jobs\GenerateInventoryArticleImageThumbnail;
use App\Jobs\OptimizeInventoryArticleImages;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleImage;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Services\InventoryArticleImageService;
use Artwork\Modules\Inventory\Services\InventoryImageOptimizationService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Artikelbilder verkleinert speichern: Schalter für neue Bilder, Hintergrundlauf für den Bestand und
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
        $this->actingAsAdmin();
        $this->article = InventoryArticle::factory()->create();
    }

    /**
     * Legt ein detailreiches Testfoto (Farbverlauf mit Rauschen und Kanten) auf der Bildablage ab.
     */
    private function putPhoto(string $name, int $width, int $height, string $format = 'jpeg'): string
    {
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
        $image->setImageCompressionQuality(95);

        $path = 'inventory_articles/' . $name;
        Storage::disk('public')->put($path, $image->getImageBlob());
        $image->clear();

        return $path;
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

    #[Test]
    public function largeImagesAreReducedToTheLongestEdgeAndKeepPathFormatAndProportions(): void
    {
        $landscape = $this->putPhoto('quer.jpg', 4000, 3000);
        $portrait = $this->putPhoto('hoch.jpg', 3000, 4000);
        $sizeBefore = Storage::disk('public')->size($landscape);

        $outcome = $this->service()->downscale($landscape);
        $this->service()->downscale($portrait);

        $this->assertSame(InventoryArticleImageService::DOWNSCALE_SHRUNK, $outcome['status']);
        $this->assertSame($sizeBefore, $outcome['bytes_before']);
        $this->assertSame(Storage::disk('public')->size($landscape), $outcome['bytes_after']);
        $this->assertLessThan($sizeBefore / 2, $outcome['bytes_after']);
        $this->assertSame([2400, 1800], $this->dimensions($landscape));
        $this->assertSame([1800, 2400], $this->dimensions($portrait));
        $this->assertSame('image/jpeg', Storage::disk('public')->mimeType($landscape));
        $this->assertSame([], glob(Storage::disk('public')->path('inventory_articles') . '/*.optimizing'));
    }

    #[Test]
    public function imagesUpToTheLongestEdgeStayByteForByteUnchanged(): void
    {
        $path = $this->putPhoto('klein.jpg', 2400, 1600);
        $hashBefore = md5((string) Storage::disk('public')->get($path));

        $outcome = $this->service()->downscale($path);

        $this->assertSame(InventoryArticleImageService::DOWNSCALE_UNCHANGED, $outcome['status']);
        $this->assertSame($hashBefore, md5((string) Storage::disk('public')->get($path)));
    }

    #[Test]
    public function reducingASecondTimeChangesNothing(): void
    {
        $path = $this->putPhoto('zweimal.jpg', 3600, 2400);
        $this->service()->downscale($path);
        $hashAfterFirstRun = md5((string) Storage::disk('public')->get($path));

        $outcome = $this->service()->downscale($path);

        $this->assertSame(InventoryArticleImageService::DOWNSCALE_UNCHANGED, $outcome['status']);
        $this->assertSame($hashAfterFirstRun, md5((string) Storage::disk('public')->get($path)));
    }

    #[Test]
    public function transparentPngsStayPngWithTransparency(): void
    {
        $image = new \Imagick();
        $image->newPseudoImage(3000, 2000, 'plasma:fractal');
        $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_SET);
        $hole = new \Imagick();
        $hole->newImage(600, 600, new \ImagickPixel('black'));
        $image->compositeImage($hole, \Imagick::COMPOSITE_DSTOUT, 0, 0);
        $image->setImageFormat('png');
        Storage::disk('public')->put('inventory_articles/frei.png', $image->getImageBlob());

        $outcome = $this->service()->downscale('inventory_articles/frei.png');

        $this->assertSame(InventoryArticleImageService::DOWNSCALE_SHRUNK, $outcome['status']);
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
        $image = new \Imagick();
        $image->newPseudoImage(4000, 3000, 'plasma:fractal');
        $image->setImageFormat('jpeg');
        $jpeg = $image->getImageBlob();
        // Aufnahmedaten mit „um 90 Grad gedreht“ (Orientation 6), wie ein hochkant gehaltenes Handy sie schreibt.
        $exif = "Exif\0\0MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00\x00\x00\x00\x00";
        $jpeg = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
        Storage::disk('public')->put('inventory_articles/gedreht.jpg', $jpeg);
        $source = new \Imagick(Storage::disk('public')->path('inventory_articles/gedreht.jpg'));
        $this->assertSame(\Imagick::ORIENTATION_RIGHTTOP, $source->getImageOrientation());

        $this->service()->downscale('inventory_articles/gedreht.jpg');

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
        $profile = @file_get_contents('/usr/share/color/icc/colord/DisplayP3Compat-v4.icc')
            ?: @file_get_contents('/usr/share/color/icc/ghostscript/srgb.icc');
        if (!$profile) {
            $this->markTestSkipped('No colour profile available on this machine.');
        }

        $image = new \Imagick();
        $image->newPseudoImage(3000, 2000, 'plasma:fractal');
        $image->setImageFormat('jpeg');
        $image->profileImage('icc', $profile);
        Storage::disk('public')->put('inventory_articles/profil.jpg', $image->getImageBlob());

        $this->service()->downscale('inventory_articles/profil.jpg');

        $reduced = new \Imagick(Storage::disk('public')->path('inventory_articles/profil.jpg'));
        $this->assertSame($profile, $reduced->getImageProfiles('icc', true)['icc'] ?? null);
    }

    #[Test]
    public function unreadableAndUnsupportedFilesAreLeftAlone(): void
    {
        Storage::disk('public')->put('inventory_articles/kaputt.jpg', 'kein bild');
        Storage::disk('public')->put('inventory_articles/zeichnung.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $this->assertSame(
            InventoryArticleImageService::DOWNSCALE_UNCHANGED,
            $this->service()->downscale('inventory_articles/kaputt.jpg')['status']
        );
        $this->assertSame(
            InventoryArticleImageService::DOWNSCALE_UNCHANGED,
            $this->service()->downscale('inventory_articles/zeichnung.svg')['status']
        );
        // Größer als das Pixelbudget: wird gar nicht erst dekodiert.
        $plain = new \Imagick();
        $plain->newImage(6000, 4200, new \ImagickPixel('gray'));
        $plain->setImageFormat('png');
        $huge = 'inventory_articles/riesig.png';
        Storage::disk('public')->put($huge, $plain->getImageBlob());
        $hugeHash = md5((string) Storage::disk('public')->get($huge));
        $this->assertSame(InventoryArticleImageService::DOWNSCALE_FAILED, $this->service()->downscale($huge)['status']);
        $this->assertSame($hugeHash, md5((string) Storage::disk('public')->get($huge)));
        $this->assertSame(
            InventoryArticleImageService::DOWNSCALE_FAILED,
            $this->service()->downscale('inventory_articles/fehlt.jpg')['status']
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

        $this->service()->downscale($path);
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
    public function newUploadsStayOriginalByDefault(): void
    {
        $response = $this->post(route('inventory-management.articles.store'), $this->uploadPayload());
        $response->assertSessionHasNoErrors();

        $image = $this->processUpload();
        $this->assertSame([3000, 2000], $this->dimensions($image->image));
        $this->assertNull($image->optimized_at);
        $this->assertNotNull($image->thumbnail);
    }

    #[Test]
    public function newUploadsAreReducedWhenOriginalsAreSwitchedOff(): void
    {
        $this->patch(route('inventory-management.settings.general.update-article-image-keep-original'), [
            'inventory_article_image_keep_original' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse(app(GeneralSettings::class)->refresh()->inventory_article_image_keep_original);

        $this->post(route('inventory-management.articles.store'), $this->uploadPayload())
            ->assertSessionHasNoErrors();

        $image = $this->processUpload();
        $this->assertSame([2400, 1600], $this->dimensions($image->image));
        $this->assertNotNull($image->optimized_at);
        $this->assertNotNull($image->thumbnail);
    }

    #[Test]
    public function theSwitchNeedsABooleanAndTheSettingsPermission(): void
    {
        $this->patch(route('inventory-management.settings.general.update-article-image-keep-original'), [
            'inventory_article_image_keep_original' => 'vielleicht',
        ])->assertSessionHasErrors('inventory_article_image_keep_original');

        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $this->patch(route('inventory-management.settings.general.update-article-image-keep-original'), [
            'inventory_article_image_keep_original' => false,
        ])->assertForbidden();
        $this->getJson(route('inventory-management.settings.general.article-image-optimization.status'))
            ->assertForbidden();
        $this->getJson(route('inventory-management.settings.general.article-image-optimization.preview'))
            ->assertForbidden();
        $this->postJson(route('inventory-management.settings.general.article-image-optimization.start'))
            ->assertForbidden();
        $this->deleteJson(route('inventory-management.settings.general.article-image-optimization.cancel'))
            ->assertForbidden();
        $this->assertTrue(app(GeneralSettings::class)->refresh()->inventory_article_image_keep_original);
    }

    #[Test]
    public function theRunWorksThroughTheWholeStockInBlocks(): void
    {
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
        $smallHash = md5((string) Storage::disk('public')->get($small->image));

        $this->postJson(route('inventory-management.settings.general.article-image-optimization.start'))
            ->assertOk()
            ->assertJson(['status' => InventoryImageOptimizationService::STATUS_RUNNING]);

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
            'shrunk' => count($large) + 1,
            'failed' => 0,
            'remaining' => 0,
            'total' => count($large) + 4,
        ]);
        $this->assertGreaterThan(0, $response->json('bytes_saved'));
        foreach ($large as $row) {
            $this->assertSame(2400, $this->dimensions($row->image)[0]);
        }
        $this->assertSame(2400, $this->dimensions($trashed->image)[0]);
        $this->assertSame($smallHash, md5((string) Storage::disk('public')->get($small->image)));
        $this->assertSame('kein bild', Storage::disk('public')->get($broken->image));
        $this->assertNotNull($missing->refresh()->optimized_at);
        $this->assertSame(0, InventoryArticleImage::withTrashed()->whereNull('optimized_at')->count());
    }

    #[Test]
    public function aRunCannotBeStartedTwiceAndCanBeCancelled(): void
    {
        $row = $this->imageRow($this->putPhoto('wartet.jpg', 2600, 200));

        $this->postJson(route('inventory-management.settings.general.article-image-optimization.start'))
            ->assertOk()
            ->assertJson(['status' => InventoryImageOptimizationService::STATUS_RUNNING, 'remaining' => 1]);
        $this->postJson(route('inventory-management.settings.general.article-image-optimization.start'))
            ->assertStatus(409);
        Bus::assertDispatchedTimes(OptimizeInventoryArticleImages::class, 1);

        $runId = $this->optimization()->status()['run_id'];
        $this->deleteJson(route('inventory-management.settings.general.article-image-optimization.cancel'))
            ->assertOk()
            ->assertJson(['status' => InventoryImageOptimizationService::STATUS_CANCELLED]);

        // Der bereits eingereihte Block eines abgebrochenen Laufs fasst nichts mehr an.
        $this->assertNull($this->optimization()->processBlock($runId, 0));
        $this->assertSame(2600, $this->dimensions($row->image)[0]);
        $this->assertNull($row->refresh()->optimized_at);
    }

    #[Test]
    public function aNewRunSkipsWhatWasAlreadyCheckedAndAnOldRunsBlocksAreIgnored(): void
    {
        $checked = $this->imageRow($this->putPhoto('fertig.jpg', 2600, 200), ['optimized_at' => now()->subDay()]);
        $open = $this->imageRow($this->putPhoto('offen.jpg', 2600, 200));

        $this->optimization()->start();
        $firstRun = $this->optimization()->status()['run_id'];
        $this->optimization()->cancel();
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
    public function aRunThatStoppedWithAnErrorContinuesBehindTheImageItStoppedAt(): void
    {
        $first = $this->imageRow($this->putPhoto('eins.jpg', 2600, 200));
        $second = $this->imageRow($this->putPhoto('zwei.jpg', 2600, 200));

        $this->optimization()->start();
        $runId = $this->optimization()->status()['run_id'];
        // Der Lauf stirbt, während er am ersten Bild arbeitet.
        $state = cache()->get('inventory:article-image-optimization');
        cache()->forever('inventory:article-image-optimization', ['cursor' => $first->id] + $state);
        (new OptimizeInventoryArticleImages($runId))->failed();
        $this->assertSame(
            InventoryImageOptimizationService::STATUS_FAILED,
            $this->optimization()->status()['status']
        );

        $this->assertTrue($this->optimization()->start());

        Bus::assertDispatched(
            OptimizeInventoryArticleImages::class,
            static fn (OptimizeInventoryArticleImages $job): bool => $job->afterId === $first->id
        );
        $this->optimization()->processBlock($this->optimization()->status()['run_id'], $first->id);
        $this->assertSame(2600, $this->dimensions($first->image)[0]);
        $this->assertSame(2400, $this->dimensions($second->image)[0]);
    }

    #[Test]
    public function thePreviewShowsOwnImagesWithoutChangingThem(): void
    {
        $row = $this->imageRow($this->putPhoto('vorschau.jpg', 4000, 3000));
        $this->imageRow($this->putPhoto('zu-klein.jpg', 800, 600));
        $hashBefore = md5((string) Storage::disk('public')->get($row->image));

        $response = $this->getJson(
            route('inventory-management.settings.general.article-image-optimization.preview')
        )->assertOk();

        $response->assertJsonCount(1, 'samples');
        $sample = $response->json('samples.0');
        $this->assertSame([4000, 3000], [$sample['width'], $sample['height']]);
        $this->assertLessThan($sample['bytes_before'], $sample['bytes_after']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $sample['preview']);
        $this->assertSame(2400, getimagesizefromstring(base64_decode(explode(',', $sample['preview'])[1]))[0]);
        $this->assertSame($hashBefore, md5((string) Storage::disk('public')->get($row->image)));
        $this->assertNull($row->refresh()->optimized_at);
        $this->assertCount(2, Storage::disk('public')->files('inventory_articles'));
    }

    #[Test]
    public function theSettingsPageCarriesSwitchAndRunState(): void
    {
        $this->imageRow($this->putPhoto('eins.jpg', 800, 600));

        $this->get(route('inventory-management.settings.general'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('inventoryArticleImageKeepOriginal', true)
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
