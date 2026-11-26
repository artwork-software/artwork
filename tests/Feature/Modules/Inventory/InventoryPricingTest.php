<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\ExternalIssue\Services\ExternalIssuePriceCalculator;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Services\InventoryPriceCalculator;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Verleihpreise: Preise an Eigenschaftswerten, Artikelpreis mit Abweichung, Preise und Rabatte
 * an der externen Ausgabe.
 */
final class InventoryPricingTest extends FeatureTestCase
{
    private InventoryArticleProperties $priceCategory;
    private InventoryArticleProperties $condition;
    private InventoryArticleProperties $handmade;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configure(['pricing_enabled' => true, 'price_mode' => 'flat', 'discount_templates' => []]);

        $this->priceCategory = InventoryArticleProperties::factory()->create([
            'name' => 'Preiskategorie',
            'type' => 'selection',
            'select_values' => ['PK 1', 'PK 2'],
            'value_prices' => [
                ['value' => 'PK 1', 'type' => 'amount', 'amount' => 10],
                ['value' => 'PK 2', 'type' => 'amount', 'amount' => 25.5],
            ],
        ]);
        $this->condition = InventoryArticleProperties::factory()->create([
            'name' => 'Zustand',
            'type' => 'selection',
            'select_values' => ['Neu', 'Gebraucht'],
            'value_prices' => [
                ['value' => 'Neu', 'type' => 'percent', 'amount' => 20],
                ['value' => 'Gebraucht', 'type' => 'percent', 'amount' => -10],
            ],
        ]);
        $this->handmade = InventoryArticleProperties::factory()->create([
            'name' => 'Handarbeit',
            'type' => 'checkbox',
            'value_prices' => [['value' => '1', 'type' => 'amount', 'amount' => 4.5]],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function amountsAreSummedAndPercentagesApplyToThatSumNotToEachOther(): void
    {
        $extra = InventoryArticleProperties::factory()->create([
            'type' => 'selection',
            'select_values' => ['Selten'],
            'value_prices' => [['value' => 'Selten', 'type' => 'percent', 'amount' => 50]],
        ]);
        $article = $this->articleWith([
            $this->priceCategory->id => 'PK 1',
            $this->handmade->id => '1',
            $this->condition->id => 'Neu',
            $extra->id => 'Selten',
        ]);

        $pricing = app(InventoryPriceCalculator::class)->forArticle($article);

        // 10 + 4,50 = 14,50; +20 % und +50 % jeweils auf 14,50
        $this->assertSame(24.65, $pricing['calculated']);
        $this->assertSame(24.65, $pricing['effective']);
        $this->assertFalse($pricing['deviates']);
        $this->assertCount(4, $pricing['lines']);
    }

    #[Test]
    public function discountsLowerThePriceAndUncheckedOrUnpricedValuesDoNotCount(): void
    {
        $article = $this->articleWith([
            $this->priceCategory->id => 'PK 2',
            $this->handmade->id => '0',
            $this->condition->id => 'Gebraucht',
        ]);

        $pricing = app(InventoryPriceCalculator::class)->forArticle($article);

        $this->assertSame(22.95, $pricing['calculated']);
        $this->assertSame(['Preiskategorie', 'Zustand'], array_column($pricing['lines'], 'property'));
    }

    #[Test]
    public function aManualPriceWinsAndIsFlaggedAsDeviation(): void
    {
        $article = $this->articleWith([$this->priceCategory->id => 'PK 1'], ['price_override' => 15]);

        $pricing = app(InventoryPriceCalculator::class)->forArticle($article);

        $this->assertSame(10.0, $pricing['calculated']);
        $this->assertSame(15.0, $pricing['effective']);
        $this->assertTrue($pricing['deviates']);

        $article->update(['price_override' => 10]);
        $this->assertFalse(app(InventoryPriceCalculator::class)->forArticle($article->fresh())['deviates']);
    }

    #[Test]
    public function percentagesAloneDoNotMakeAnArticleFree(): void
    {
        $pricing = app(InventoryPriceCalculator::class)->forArticle(
            $this->articleWith([$this->condition->id => 'Neu'])
        );

        $this->assertFalse($pricing['has_price']);
        $this->assertCount(1, $pricing['lines']);

        $withManualPrice = app(InventoryPriceCalculator::class)->forArticle(
            $this->articleWith([$this->condition->id => 'Neu'], ['price_override' => 0])
        );
        $this->assertTrue($withManualPrice['has_price']);
        $this->assertSame(0.0, $withManualPrice['effective']);
    }

    #[Test]
    public function anArticleWithoutPricedValuesHasNoPrice(): void
    {
        $pricing = app(InventoryPriceCalculator::class)->forArticle($this->articleWith([]));

        $this->assertFalse($pricing['has_price']);
        $this->assertSame(0.0, $pricing['effective']);
    }

    #[Test]
    public function theArticlePayloadCarriesThePriceOnlyWhilePricingIsEnabled(): void
    {
        $article = $this->articleWith([$this->priceCategory->id => 'PK 2']);
        $this->actingAsAdmin();

        $this->getJson(route('inventory.articles.detail', $article->id))
            ->assertOk()
            ->assertJsonPath('pricing.effective', 25.5)
            ->assertJsonPath('pricing.lines.0.value', 'PK 2');

        $this->configure(['pricing_enabled' => false]);

        $this->getJson(route('inventory.articles.detail', $article->id))->assertJsonPath('pricing', null);
    }

    #[Test]
    public function propertyPricesAreValidatedAndSaved(): void
    {
        $this->actingAsAdmin();
        $payload = [
            'id' => $this->priceCategory->id,
            'name' => 'Preiskategorie',
            'type' => 'selection',
            'is_filterable' => true,
            'show_in_list' => true,
            'is_required' => false,
            'across_articles' => false,
            'individual_value' => false,
            'select_values' => ['PK 1'],
            'value_prices' => [['value' => 'PK 1', 'type' => 'percent', 'amount' => -15]],
        ];

        $this->patch(route('inventory-management.settings.properties.update', $this->priceCategory), $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame(
            [['value' => 'PK 1', 'type' => 'percent', 'amount' => -15]],
            $this->priceCategory->fresh()->value_prices
        );

        $payload['value_prices'][0]['type'] = 'factor';
        $this->patch(route('inventory-management.settings.properties.update', $this->priceCategory), $payload)
            ->assertSessionHasErrors('value_prices.0.type');
    }

    #[Test]
    public function aManualArticlePriceCanBeSetAndCleared(): void
    {
        $article = $this->articleWith([]);
        $this->actingAsAdmin();
        $base = [
            'name' => $article->name,
            'inventory_category_id' => $article->inventory_category_id,
            'quantity' => 1,
            'is_detailed_quantity' => false,
        ];

        $this->patch(route('inventory-management.articles.update', $article), $base + ['price_override' => '19.90'])
            ->assertSessionHasNoErrors();
        $this->assertSame('19.90', $article->fresh()->price_override);

        // ohne das Feld bleibt der Preis, mit leerem Feld gilt wieder der Preis aus den Eigenschaften
        $this->patch(route('inventory-management.articles.update', $article), $base)->assertSessionHasNoErrors();
        $this->assertSame('19.90', $article->fresh()->price_override);

        $this->patch(route('inventory-management.articles.update', $article), $base + ['price_override' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($article->fresh()->price_override);

        $this->patch(route('inventory-management.articles.update', $article), $base + ['price_override' => -1])
            ->assertSessionHasErrors('price_override');
    }

    #[Test]
    public function anExternalIssueStoresPricesDiscountsAndTheServerSideSuggestion(): void
    {
        $article = $this->articleWith([$this->priceCategory->id => 'PK 1']);
        $this->actingAsAdmin();

        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'price_mode' => 'per_day',
            'discount' => ['name' => 'Stammkundschaft', 'type' => 'percent', 'value' => 10],
            'articles' => [[
                'id' => $article->id,
                'quantity' => 2,
                'unit_price' => 12,
                'suggested_unit_price' => 999,
                'discount' => ['name' => 'Anprobe', 'type' => 'amount', 'value' => 5],
            ]],
        ]))->assertSessionHasNoErrors();

        $issue = ExternalIssue::query()->with('articles')->sole();
        $pivot = $issue->articles->first()->pivot;
        $this->assertSame('12.00', $pivot->unit_price);
        $this->assertSame('10.00', $pivot->suggested_unit_price);
        $this->assertSame('Anprobe', $pivot->discount_name);
        $this->assertSame('per_day', $issue->price_mode);

        // 3 Tage (10.–12.): 12 x 2 x 3 = 72, abzüglich 5 = 67, abzüglich 10 % = 60,30
        $pricing = app(ExternalIssuePriceCalculator::class)->forIssue($issue);
        $this->assertSame(3, $pricing['days']);
        $this->assertSame(72.0, $pricing['positions'][0]['gross']);
        $this->assertTrue($pricing['positions'][0]['deviates']);
        $this->assertSame(67.0, $pricing['subtotal']);
        $this->assertSame(6.7, $pricing['discount']);
        $this->assertSame(60.3, $pricing['total']);
        $this->assertSame(60.3, $issue->pricing['total']);
    }

    #[Test]
    public function theLoanSlipShowsPricesOnlyForPricedIssues(): void
    {
        $article = $this->articleWith([$this->priceCategory->id => 'PK 1'], ['name' => 'Gehrock']);
        $this->actingAsAdmin();
        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'price_mode' => 'per_day',
            'discount' => ['name' => 'Stammkundschaft', 'type' => 'percent', 'value' => 10],
            'articles' => [['id' => $article->id, 'quantity' => 2, 'unit_price' => 12]],
        ]));
        $issue = ExternalIssue::query()->with(['articles', 'specialItems', 'issuedBy', 'receivedBy'])->sole();

        $html = view('pdf.external_issue', ['issue' => $issue, 'createdAt' => '01.12.2026', 'createdBy' => 'Test'])
            ->render();

        $this->assertStringContainsString('Stammkundschaft', $html);
        $this->assertStringContainsString('64,80', $html);

        $this->configure(['pricing_enabled' => false]);
        $withoutPrices = view('pdf.external_issue', [
            'issue' => $issue->fresh(['articles', 'specialItems', 'issuedBy', 'receivedBy']),
            'createdAt' => '01.12.2026',
            'createdBy' => 'Test',
        ])->render();

        $this->assertStringNotContainsString('Stammkundschaft', $withoutPrices);
        $this->assertStringContainsString('Gehrock', $withoutPrices);
    }

    #[Test]
    public function theStatementListsPositionsDiscountsAndTheAmountDue(): void
    {
        $this->configure(['statement_note' => 'Alle Preise inkl. 19 % MwSt.']);
        $article = $this->articleWith([$this->priceCategory->id => 'PK 1'], ['name' => 'Gehrock']);
        $this->actingAsAdmin();
        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'price_mode' => 'per_day',
            'external_address' => "Theaterplatz 1\n12345 Musterstadt",
            'discount' => ['name' => 'Stammkundschaft', 'type' => 'percent', 'value' => 10],
            'articles' => [['id' => $article->id, 'quantity' => 2, 'unit_price' => 12]],
        ]));
        $issue = ExternalIssue::query()->with('articles')->sole();

        $html = view('pdf.external_issue_statement', [
            'issue' => $issue,
            'note' => 'Alle Preise inkl. 19 % MwSt.',
            'sender' => [
                'name' => 'Fundus',
                'street' => 'Weg 1',
                'zip_code' => '80331',
                'city' => 'München',
                'email' => '',
            ],
        ])->render();

        // 2 Stück x 12 € x 3 Tage = 72 €, abzüglich 10 % = 64,80 €
        $this->assertStringContainsString('Stadttheater', $html);
        $this->assertStringContainsString('12345 Musterstadt', $html);
        $this->assertStringContainsString('Gehrock', $html);
        $this->assertStringContainsString('72,00', $html);
        $this->assertStringContainsString('Stammkundschaft', $html);
        $this->assertStringContainsString('64,80', $html);
        $this->assertStringContainsString('Alle Preise inkl. 19 % MwSt.', $html);
        $this->assertStringContainsString('Fundus · Weg 1 · 80331 München', $html);

        $response = $this->get(route('extern-issue-of-material.statement', $issue))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        // die Abrechnung wird nicht als Datei an die Ausgabe gehängt
        $this->assertSame(0, $issue->files()->count());

        $this->configure(['pricing_enabled' => false]);
        $this->get(route('extern-issue-of-material.statement', $issue))->assertNotFound();
    }

    #[Test]
    public function theStatementNeedsAccessToTheIssue(): void
    {
        $article = $this->articleWith([$this->priceCategory->id => 'PK 1']);
        $this->actingAsAdmin();
        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'articles' => [['id' => $article->id, 'quantity' => 1]],
        ]));
        $issue = ExternalIssue::query()->sole();

        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->get(route('extern-issue-of-material.statement', $issue))->assertForbidden();
        $this->getJson(route('extern-issue-of-material.lent-overview'))->assertForbidden();
    }

    #[Test]
    public function theLentOverviewListsEveryPositionThatIsNotBackYet(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');
        // die Übersicht gehört zum Verleih-Arbeitsplatz
        $this->configure(['rental_desk_enabled' => true]);
        $coat = $this->articleWith([$this->priceCategory->id => 'PK 1'], ['name' => 'Gehrock']);
        $hat = $this->articleWith([$this->priceCategory->id => 'PK 2'], ['name' => 'Zylinder']);
        $admin = $this->actingAsAdmin();

        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'name' => 'Läuft',
            'discount' => ['name' => 'Anprobe', 'type' => 'amount', 'value' => 5],
            'articles' => [
                ['id' => $coat->id, 'quantity' => 2, 'unit_price' => 10],
                ['id' => $hat->id, 'quantity' => 1, 'unit_price' => 25.5],
            ],
        ]));
        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'name' => 'Überfällig',
            'external_name' => 'Freie Bühne',
            'issue_date' => '2026-12-01',
            'return_date' => '2026-12-05',
            'articles' => [['id' => $hat->id, 'quantity' => 1, 'unit_price' => 25.5]],
        ]));
        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'name' => 'Zurück',
            'articles' => [['id' => $coat->id, 'quantity' => 1, 'unit_price' => 10]],
        ]));
        ExternalIssue::query()->where('name', 'Zurück')->sole()->update([
            'return_status' => ExternalIssue::RETURN_STATUS_RETURNED,
            'received_by_id' => $admin->id,
        ]);

        $response = $this->getJson(route('extern-issue-of-material.lent-overview'))
            ->assertOk()
            ->assertJsonCount(3, 'rows')
            ->assertJsonPath('issue_count', 2)
            ->assertJsonPath('pricing_enabled', true)
            // früheste Rückgabe zuerst
            ->assertJsonPath('rows.0.issue_name', 'Überfällig')
            ->assertJsonPath('rows.0.external_name', 'Freie Bühne')
            ->assertJsonPath('rows.0.article_name', 'Zylinder')
            ->assertJsonPath('rows.0.return_date', '2026-12-05')
            ->assertJsonPath('rows.0.overdue', true)
            ->assertJsonPath('rows.1.overdue', false);
        $rows = collect($response->json('rows'));
        $this->assertEqualsWithDelta(25.5, $rows[0]['price'], 0.001);
        $this->assertEqualsWithDelta(20.0, $rows->firstWhere('article_name', 'Gehrock')['price'], 0.001);
        // Summe der Ausgaben mit Ausgabe-Rabatt: (20 + 25,50 − 5) + 25,50
        $this->assertEqualsWithDelta(66.0, $response->json('total'), 0.001);

        $this->configure(['pricing_enabled' => false]);
        $this->getJson(route('extern-issue-of-material.lent-overview'))
            ->assertJsonPath('rows.0.price', null)
            ->assertJsonPath('total', null);
    }

    #[Test]
    public function theStatementNoteIsPartOfThePricingSettings(): void
    {
        $this->actingAsAdmin();
        $payload = ['pricing_enabled' => true, 'price_mode' => 'flat', 'discount_templates' => []];

        $this->patch(route('inventory-management.settings.general.update-pricing'), $payload + [
            'statement_note' => '  Zahlbar bei Abholung.  ',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Zahlbar bei Abholung.', app(InventoryLendingSettings::class)->refresh()->statement_note);

        // ein Formular ohne das Feld lässt den Hinweis stehen
        $this->patch(route('inventory-management.settings.general.update-pricing'), $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame('Zahlbar bei Abholung.', app(InventoryLendingSettings::class)->refresh()->statement_note);
    }

    #[Test]
    public function flatPricesIgnoreTheDurationAndDiscountsNeverGoBelowZero(): void
    {
        $article = $this->articleWith([$this->priceCategory->id => 'PK 1']);
        $this->actingAsAdmin();

        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'price_mode' => 'flat',
            'discount' => ['name' => 'Kulanz', 'type' => 'amount', 'value' => 500],
            'articles' => [[
                'id' => $article->id,
                'quantity' => 1,
                'unit_price' => 10,
                'discount' => ['type' => 'percent', 'value' => 250],
            ]],
        ]))->assertSessionHasNoErrors();

        $issue = ExternalIssue::query()->with('articles')->sole();
        $pricing = $issue->pricing;
        $this->assertSame(1, $pricing['days']);
        $this->assertSame('100.00', $issue->articles->first()->pivot->discount_value);
        $this->assertSame(0.0, $pricing['subtotal']);
        $this->assertSame(0.0, $pricing['total']);
        $this->assertFalse($pricing['positions'][0]['deviates']);
    }

    #[Test]
    public function updatingAnIssueReplacesPricesAndCanRemoveTheDiscount(): void
    {
        $article = $this->articleWith([$this->priceCategory->id => 'PK 2']);
        $this->actingAsAdmin();
        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'discount' => ['name' => 'Kulanz', 'type' => 'amount', 'value' => 5],
            'articles' => [['id' => $article->id, 'quantity' => 1, 'unit_price' => 25.5]],
        ]));
        $issue = ExternalIssue::query()->sole();

        $this->post(route('extern-issue-of-material.update', $issue), $this->issuePayload([
            'discount' => null,
            'articles' => [['id' => $article->id, 'quantity' => 3, 'unit_price' => 20]],
        ]))->assertSessionHasNoErrors();

        $issue = $issue->fresh('articles');
        $this->assertNull($issue->discount_type);
        $this->assertSame(60.0, $issue->pricing['total']);
    }

    #[Test]
    public function invalidPriceInputIsRejected(): void
    {
        $article = $this->articleWith([]);
        $this->actingAsAdmin();

        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'price_mode' => 'weekly',
            'articles' => [[
                'id' => $article->id,
                'quantity' => 1,
                'unit_price' => -3,
                'discount' => ['type' => 'bonus', 'value' => 5],
            ]],
        ]))->assertSessionHasErrors(['price_mode', 'articles.0.unit_price', 'articles.0.discount.type']);
    }

    #[Test]
    public function withPricingSwitchedOffNoPricesAreStoredOrShown(): void
    {
        $this->configure(['pricing_enabled' => false]);
        $article = $this->articleWith([$this->priceCategory->id => 'PK 1']);
        $this->actingAsAdmin();

        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'price_mode' => 'per_day',
            'discount' => ['type' => 'percent', 'value' => 10],
            'articles' => [['id' => $article->id, 'quantity' => 1, 'unit_price' => 12]],
        ]))->assertSessionHasNoErrors();

        $issue = ExternalIssue::query()->with('articles')->sole();
        $this->assertNull($issue->price_mode);
        $this->assertNull($issue->discount_type);
        $this->assertNull($issue->articles->first()->pivot->unit_price);
        $this->assertNull($issue->pricing);
    }

    #[Test]
    public function issuesWithoutPricesStayWithoutPricing(): void
    {
        $article = $this->articleWith([]);
        $this->actingAsAdmin();

        $this->post(route('extern-issue-of-material.store'), $this->issuePayload([
            'articles' => [['id' => $article->id, 'quantity' => 1]],
        ]))->assertSessionHasNoErrors();

        $this->assertNull(ExternalIssue::query()->with('articles')->sole()->pricing);
    }

    #[Test]
    public function pricingSettingsAreSavedValidatedAndShared(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_SETTINGS->value);

        $this->patch(route('inventory-management.settings.general.update-pricing'), [
            'pricing_enabled' => true,
            'price_mode' => 'per_day',
            'discount_templates' => [
                ['name' => 'Anprobe', 'type' => 'percent', 'value' => 50],
                ['name' => 'Freie Szene', 'type' => 'amount', 'value' => 15],
            ],
        ])->assertSessionHasNoErrors();

        $templates = app(InventoryLendingSettings::class)->refresh()->discountTemplates();
        $this->assertSame(['Anprobe', 'Freie Szene'], array_column($templates, 'name'));
        $this->assertNotSame('', $templates[0]['id']);

        $this->get(route('inventory-management.settings.general'))
            ->assertInertia(fn ($page) => $page
                ->where('pricingSettings.price_mode', 'per_day')
                ->where('inventoryPricing.enabled', true)
                ->where('inventoryPricing.discount_templates.1.name', 'Freie Szene'));

        $this->patch(route('inventory-management.settings.general.update-pricing'), [
            'pricing_enabled' => true,
            'price_mode' => 'per_day',
            'discount_templates' => [['name' => 'Zu viel', 'type' => 'percent', 'value' => 120]],
        ])->assertSessionHasErrors('discount_templates.0.value');
    }

    #[Test]
    public function pricingSettingsNeedTheSettingsPermission(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $this->patch(route('inventory-management.settings.general.update-pricing'), [
            'pricing_enabled' => true,
            'price_mode' => 'flat',
            'discount_templates' => [],
        ])->assertForbidden();
    }

    /**
     * @param array<int, string> $propertyValues Eigenschafts-ID => Wert
     * @param array<string, mixed> $attributes
     */
    private function articleWith(array $propertyValues, array $attributes = []): InventoryArticle
    {
        $article = InventoryArticle::factory()->create(['quantity' => 5] + $attributes);

        foreach ($propertyValues as $propertyId => $value) {
            $article->properties()->attach($propertyId, ['value' => $value]);
        }

        return $article->fresh();
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function issuePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Verleih Stadttheater',
            'material_value' => 100,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
            'external_name' => 'Stadttheater',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function configure(array $values): void
    {
        $settings = app(InventoryLendingSettings::class);

        foreach ($values as $key => $value) {
            $settings->{$key} = $value;
        }

        $settings->save();
    }
}
