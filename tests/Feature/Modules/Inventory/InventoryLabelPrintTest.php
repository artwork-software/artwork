<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Barryvdh\Snappy\Facades\SnappyPdf;
use Barryvdh\Snappy\PdfWrapper;
use Illuminate\Support\Collection;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Etiketten-PDF: Bogen und Einzeletikett, fehlende Kennungen entstehen beim Druck.
 */
final class InventoryLabelPrintTest extends FeatureTestCase
{
    /** @var array<string, mixed> */
    private array $viewData = [];

    /** @var array<string, mixed> */
    private array $pdfOptions = [];

    protected function setUp(): void
    {
        parent::setUp();

        $settings = app(InventoryLendingSettings::class);
        $settings->identifier_types_enabled = ['data_matrix'];
        $settings->identifier_default_content_mode = 'url';
        $settings->label_layout = [];
        $settings->save();

        $this->mockSnappyPdf();
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);
    }

    #[Test]
    public function printingArticlesCreatesMissingCodesAndReusesExistingOnes(): void
    {
        $withCode = InventoryArticle::factory()->create(['name' => 'Anzug', 'is_detailed_quantity' => false]);
        $existing = InventoryIdentifier::factory()->forOwner($withCode)->adopted('VORHANDEN')->create();
        $withoutCode = InventoryArticle::factory()->create(['name' => 'Zylinder', 'is_detailed_quantity' => false]);

        $this->post(route('inventory.identifiers.labels'), [
            'article_ids' => [$withCode->id, $withoutCode->id],
        ])->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame(2, InventoryIdentifier::query()->count());
        $created = $withoutCode->identifiers()->sole();
        $this->assertSame('url', $created->content_mode->value);

        $labels = $this->labels();
        $this->assertSame(['Anzug', 'Zylinder'], $labels->pluck('name')->all());
        $this->assertSame([$existing->value, $created->value], $labels->pluck('value')->all());
    }

    #[Test]
    public function articlesWithSinglePiecesGetOneLabelPerPiece(): void
    {
        $article = InventoryArticle::factory()->create(['name' => 'Hut', 'is_detailed_quantity' => true]);
        InventoryDetailedQuantityArticle::factory()->count(3)->create(['inventory_article_id' => $article->id]);

        $this->post(route('inventory.identifiers.labels'), ['article_ids' => [$article->id]])->assertOk();

        $this->assertCount(3, $this->labels());
        $this->assertSame(0, $article->identifiers()->count());
        $this->assertSame(3, InventoryIdentifier::query()->count());
    }

    #[Test]
    public function theSheetUsesA4AndBreaksAfterAFullPage(): void
    {
        $identifiers = InventoryIdentifier::factory()->count(25)->create();

        $this->post(route('inventory.identifiers.labels'), [
            'identifier_ids' => $identifiers->pluck('id')->all(),
        ])->assertOk();

        $this->assertSame('210mm', $this->pdfOptions['page-width']);
        $this->assertSame('297mm', $this->pdfOptions['page-height']);
        $this->assertSame([24, 1], $this->viewData['pages']->map->count()->values()->all());
        $this->assertTrue($this->viewData['isSheet']);
    }

    #[Test]
    public function singleLabelsUseTheLabelSizeAsPageSize(): void
    {
        $settings = app(InventoryLendingSettings::class);
        $settings->label_layout = ['mode' => 'single', 'label_width_mm' => 40, 'label_height_mm' => 20];
        $settings->save();
        $identifiers = InventoryIdentifier::factory()->count(2)->create();

        $this->post(route('inventory.identifiers.labels'), [
            'identifier_ids' => $identifiers->pluck('id')->all(),
        ])->assertOk();

        $this->assertSame('40mm', $this->pdfOptions['page-width']);
        $this->assertSame('20mm', $this->pdfOptions['page-height']);
        $this->assertSame([1, 1], $this->viewData['pages']->map->count()->values()->all());
    }

    #[Test]
    public function theRequestCanOverrideTheConfiguredMode(): void
    {
        $identifier = InventoryIdentifier::factory()->create();

        $this->post(route('inventory.identifiers.labels'), [
            'identifier_ids' => [$identifier->id],
            'mode' => 'single',
        ])->assertOk();

        $this->assertFalse($this->viewData['isSheet']);
    }

    #[Test]
    public function theLabelViewRendersCodeNameAndNumber(): void
    {
        $article = InventoryArticle::factory()->create(['name' => 'Reifrock <1880>']);
        $identifier = InventoryIdentifier::factory()->forOwner($article)->adopted('RR-1880')->create();

        $this->post(route('inventory.identifiers.labels'), ['identifier_ids' => [$identifier->id]])->assertOk();

        $html = view('pdf.inventory_labels', $this->viewData)->render();
        $this->assertStringContainsString('Reifrock &lt;1880&gt;', $html);
        $this->assertStringContainsString('RR-1880', $html);
        $this->assertStringContainsString($article->inventory_number, $html);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString('left: 7.2mm; top: 13mm;', $html);
    }

    #[Test]
    public function nothingToPrintIsRejected(): void
    {
        $this->postJson(route('inventory.identifiers.labels'), [])->assertUnprocessable();
        $this->postJson(route('inventory.identifiers.labels'), ['identifier_ids' => [999999]])
            ->assertUnprocessable();
    }

    /**
     * @return Collection<int, array<string, string>>
     */
    private function labels(): Collection
    {
        return $this->viewData['pages']->flatten(1)->values();
    }

    /**
     * Ersetzt den wkhtmltopdf-Wrapper, damit kein Binary nötig ist, und merkt sich Daten und Optionen.
     */
    private function mockSnappyPdf(): void
    {
        $pdf = Mockery::mock(PdfWrapper::class);
        $pdf->shouldReceive('loadView')->andReturnUsing(function (string $view, array $data) use ($pdf) {
            $this->viewData = $data;

            return $pdf;
        });
        $pdf->shouldReceive('setOption')->andReturnUsing(function (string $name, mixed $value) use ($pdf) {
            $this->pdfOptions[$name] = $value;

            return $pdf;
        });
        $pdf->shouldReceive('output')->andReturn('%PDF-1.4 test');

        SnappyPdf::swap($pdf);
    }
}
