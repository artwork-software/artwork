<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\Inventory\Enums\InventoryIdentifierContentModeEnum;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Artwork\Modules\Inventory\Services\InventoryIdentifierService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Kennungen für Artikel und Einzelstücke: erzeugen, vorhandene Codes übernehmen, per Scan auflösen.
 */
final class InventoryIdentifierTest extends FeatureTestCase
{
    private InventoryArticle $article;

    protected function setUp(): void
    {
        parent::setUp();

        $moduleSettings = app(ModuleSettings::class);
        $moduleSettings->inventory = true;
        $moduleSettings->save();

        $this->enableTypes([InventoryIdentifierTypeEnum::DataMatrix->value]);
        $this->article = InventoryArticle::factory()->create(['name' => 'Frack', 'quantity' => 1]);
    }

    #[Test]
    public function generatingCreatesAUniqueReadableCodeForTheArticle(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $response = $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'article',
            'owner_id' => $this->article->id,
            'type' => 'data_matrix',
            'content_mode' => 'plain',
        ])->assertCreated();

        $identifier = InventoryIdentifier::query()->sole();
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}$/', $identifier->value);
        $this->assertTrue($identifier->is_generated);
        $this->assertTrue($identifier->identifiable->is($this->article));
        $response->assertJsonPath('content', $identifier->value);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $response->json('image'));
    }

    #[Test]
    public function urlModeEncodesTheLinkAndPlainModeOnlyTheCode(): void
    {
        $service = app(InventoryIdentifierService::class);

        $withUrl = $service->generate(
            $this->article,
            InventoryIdentifierTypeEnum::DataMatrix,
            InventoryIdentifierContentModeEnum::Url
        );
        $plain = $service->generate(
            $this->article,
            InventoryIdentifierTypeEnum::DataMatrix,
            InventoryIdentifierContentModeEnum::Plain
        );

        $this->assertSame(url('/i/' . $withUrl->value), $service->encodedContent($withUrl));
        $this->assertSame($plain->value, $service->encodedContent($plain));
    }

    #[Test]
    public function withoutContentModeTheConfiguredDefaultIsUsed(): void
    {
        $settings = app(InventoryLendingSettings::class);
        $settings->identifier_default_content_mode = 'plain';
        $settings->save();
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'article',
            'owner_id' => $this->article->id,
            'type' => 'data_matrix',
        ])->assertCreated()->assertJsonPath('content_mode', 'plain');
    }

    #[Test]
    public function generatingIsRejectedWhileTheTypeIsSwitchedOff(): void
    {
        $this->enableTypes([]);
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'article',
            'owner_id' => $this->article->id,
            'type' => 'data_matrix',
        ])->assertUnprocessable()->assertJsonValidationErrors('type');

        $this->assertSame(0, InventoryIdentifier::query()->count());
    }

    #[Test]
    public function typesThatAreNotBuiltYetCannotBeEnabledOrUsed(): void
    {
        $this->actingAsUserWith([
            PermissionEnum::INVENTORY_CREATE_EDIT->value,
            PermissionEnum::INVENTORY_SETTINGS->value,
        ]);

        $this->patch(
            route('inventory-management.settings.general.update-identifiers'),
            $this->settingsPayload(['identifier_types_enabled' => ['rfid']])
        )->assertSessionHasErrors('identifier_types_enabled.0');

        $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'article',
            'owner_id' => $this->article->id,
            'type' => 'rfid',
        ])->assertUnprocessable();
    }

    #[Test]
    public function anExistingCodeCanBeAdoptedForASinglePiece(): void
    {
        $piece = InventoryDetailedQuantityArticle::factory()->create();
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'detailed_article',
            'owner_id' => $piece->id,
            'type' => 'data_matrix',
            'value' => '  THERMOTEX-000417 ',
        ])->assertCreated()->assertJsonPath('is_generated', false);

        $identifier = InventoryIdentifier::query()->sole();
        $this->assertSame('THERMOTEX-000417', $identifier->value);
        $this->assertTrue($identifier->identifiable->is($piece));
    }

    #[Test]
    public function aCodeCannotBeAssignedTwice(): void
    {
        InventoryIdentifier::factory()->forOwner($this->article)->adopted('DOPPELT-1')->create();
        $other = InventoryArticle::factory()->create();
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $response = $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'article',
            'owner_id' => $other->id,
            'type' => 'data_matrix',
            'value' => 'DOPPELT-1',
        ])->assertUnprocessable()->assertJsonValidationErrors('value');

        $this->assertStringContainsString('Frack', $response->json('errors.value.0'));
        $this->assertSame(1, InventoryIdentifier::query()->count());
    }

    #[Test]
    public function adoptingOurOwnLinkStoresOnlyTheCode(): void
    {
        $identifier = app(InventoryIdentifierService::class)->adopt(
            $this->article,
            InventoryIdentifierTypeEnum::DataMatrix,
            url('/i/ABCDEFGH23') . '?x=1'
        );

        $this->assertSame('ABCDEFGH23', $identifier->value);
    }

    #[Test]
    public function aScanResolvesByCodeByLinkAndByInventoryNumber(): void
    {
        $piece = InventoryDetailedQuantityArticle::factory()->create(['inventory_number' => 'INV-PIECE-7']);
        InventoryIdentifier::factory()->forOwner($this->article)->adopted('ARTIKEL-1')->create();
        InventoryIdentifier::factory()->forOwner($piece)->adopted('STUECK-1')->create();
        $this->actingAsUserWith([]);

        $this->postJson(route('inventory.identifiers.resolve'), ['content' => 'ARTIKEL-1'])
            ->assertOk()
            ->assertJsonPath('article.id', $this->article->id)
            ->assertJsonPath('detailed_article', null)
            ->assertJsonPath('identifier.value', 'ARTIKEL-1');

        $this->postJson(route('inventory.identifiers.resolve'), ['content' => url('/i/STUECK-1')])
            ->assertOk()
            ->assertJsonPath('article.id', $piece->inventory_article_id)
            ->assertJsonPath('detailed_article.id', $piece->id);

        $this->postJson(route('inventory.identifiers.resolve'), ['content' => $this->article->inventory_number])
            ->assertOk()
            ->assertJsonPath('article.id', $this->article->id)
            ->assertJsonPath('identifier', null);

        $this->postJson(route('inventory.identifiers.resolve'), ['content' => 'INV-PIECE-7'])
            ->assertOk()
            ->assertJsonPath('detailed_article.id', $piece->id);
    }

    #[Test]
    public function unknownCodesAndArticlesInTheTrashAreNotFound(): void
    {
        InventoryIdentifier::factory()->forOwner($this->article)->adopted('IM-PAPIERKORB')->create();
        $this->article->delete();
        $this->actingAsUserWith([]);

        $this->postJson(route('inventory.identifiers.resolve'), ['content' => 'IM-PAPIERKORB'])->assertNotFound();
        $this->postJson(route('inventory.identifiers.resolve'), ['content' => 'GIBT-ES-NICHT'])->assertNotFound();
        $this->postJson(route('inventory.identifiers.resolve'), ['content' => ''])->assertUnprocessable();
    }

    #[Test]
    public function codesSurviveTheTrashAndDisappearWithPermanentDeletion(): void
    {
        InventoryIdentifier::factory()->forOwner($this->article)->adopted('BLEIBT')->create();

        $this->article->delete();
        $this->assertSame(1, InventoryIdentifier::query()->count());

        $this->article->forceDelete();
        $this->assertSame(0, InventoryIdentifier::query()->count());
    }

    #[Test]
    public function creatingAndDeletingNeedsTheEditPermission(): void
    {
        $identifier = InventoryIdentifier::factory()->forOwner($this->article)->create();
        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);

        $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'article',
            'owner_id' => $this->article->id,
            'type' => 'data_matrix',
        ])->assertForbidden();
        $this->deleteJson(route('inventory.identifiers.destroy', $identifier))->assertForbidden();
        $this->postJson(route('inventory.identifiers.labels'), ['identifier_ids' => [$identifier->id]])
            ->assertForbidden();

        $this->getJson(route('inventory.identifiers.index', $this->article))
            ->assertOk()
            ->assertJsonPath('article.0.value', $identifier->value);
    }

    #[Test]
    public function deletingRemovesTheCode(): void
    {
        $identifier = InventoryIdentifier::factory()->forOwner($this->article)->create();
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $this->deleteJson(route('inventory.identifiers.destroy', $identifier))->assertNoContent();

        $this->assertModelMissing($identifier);
    }

    #[Test]
    public function theListGroupsCodesByArticleAndSinglePiece(): void
    {
        $article = InventoryArticle::factory()->create(['is_detailed_quantity' => true]);
        $piece = InventoryDetailedQuantityArticle::factory()->create(['inventory_article_id' => $article->id]);
        InventoryIdentifier::factory()->forOwner($piece)->adopted('STUECK-A')->create();
        $this->actingAsUserWith([]);

        $this->getJson(route('inventory.identifiers.index', $article))
            ->assertOk()
            ->assertJsonCount(0, 'article')
            ->assertJsonPath('detailed_articles.0.id', $piece->id)
            ->assertJsonPath('detailed_articles.0.identifiers.0.value', 'STUECK-A');
    }

    #[Test]
    public function theScannedLinkOpensTheArticleForPeopleWhoMaySeeTheInventory(): void
    {
        $piece = InventoryDetailedQuantityArticle::factory()->create();
        InventoryIdentifier::factory()->forOwner($piece)->adopted('LINK-1')->create();
        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);

        $this->get(route('inventory.identifiers.open', ['code' => 'LINK-1']))->assertRedirect(
            route('inventory.index', [
                'open_article' => $piece->inventory_article_id,
                'open_detailed_article' => $piece->id,
            ])
        );
        $this->get(route('inventory.identifiers.open', ['code' => 'UNBEKANNT']))->assertNotFound();
    }

    #[Test]
    public function theScannedLinkSendsGuestsToTheLoginAndRefusesUsersWithoutInventoryAccess(): void
    {
        InventoryIdentifier::factory()->forOwner($this->article)->adopted('LINK-2')->create();

        $this->get(route('inventory.identifiers.open', ['code' => 'LINK-2']))->assertRedirect(route('login'));

        $this->actingAsUserWith([]);
        $this->get(route('inventory.identifiers.open', ['code' => 'LINK-2']))->assertForbidden();
    }

    #[Test]
    public function settingsAreSavedAndSharedWithTheFrontend(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_SETTINGS->value);

        $this->patch(
            route('inventory-management.settings.general.update-identifiers'),
            $this->settingsPayload([
                'identifier_default_content_mode' => 'plain',
                'label_layout' => ['mode' => 'single', 'label_width_mm' => 40, 'label_height_mm' => 20],
            ])
        )->assertSessionHasNoErrors();

        $settings = app(InventoryLendingSettings::class)->refresh();
        $this->assertSame(['data_matrix'], $settings->identifier_types_enabled);
        $this->assertSame('plain', $settings->identifier_default_content_mode);
        $this->assertSame('single', $settings->labelLayout()['mode']);
        $this->assertSame(40.0, $settings->labelLayout()['label_width_mm']);

        $this->get(route('inventory-management.settings.general'))
            ->assertInertia(fn ($page) => $page
                ->where('identifierSettings.identifier_default_content_mode', 'plain')
                ->where('identifierSettings.available_types', ['data_matrix'])
                ->where('inventoryIdentifiers.types', ['data_matrix']));
    }

    #[Test]
    public function aSheetLayoutThatDoesNotFitOnA4IsRejected(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_SETTINGS->value);

        $this->patch(
            route('inventory-management.settings.general.update-identifiers'),
            $this->settingsPayload(['label_layout' => ['columns' => 4]])
        )->assertSessionHasErrors('label_layout');
    }

    #[Test]
    public function settingsNeedTheSettingsPermission(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $this->patch(
            route('inventory-management.settings.general.update-identifiers'),
            $this->settingsPayload()
        )->assertForbidden();
    }

    #[Test]
    public function cameraAndWebAssemblyAreOnlyAllowedWhileACodeTypeIsEnabled(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_SETTINGS->value);

        $enabled = $this->get(route('inventory-management.settings.general'));
        $enabled->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
        $this->assertStringContainsString(
            "'wasm-unsafe-eval'",
            (string) $enabled->headers->get('Content-Security-Policy-Report-Only')
        );

        $this->enableTypes([]);

        $disabled = $this->get(route('inventory-management.settings.general'));
        $disabled->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $this->assertStringNotContainsString(
            'wasm-unsafe-eval',
            (string) $disabled->headers->get('Content-Security-Policy-Report-Only')
        );
    }

    #[Test]
    public function theBulkAssignmentLoadsAllArticlesWithTheirPiecesInOneRequest(): void
    {
        $withPieces = InventoryArticle::factory()->create(['name' => 'Gehrock', 'is_detailed_quantity' => true]);
        $pieceA = InventoryDetailedQuantityArticle::factory()->create([
            'inventory_article_id' => $withPieces->id,
            'name' => 'Gehrock A',
        ]);
        InventoryDetailedQuantityArticle::factory()->create([
            'inventory_article_id' => $withPieces->id,
            'name' => 'Gehrock B',
        ]);
        InventoryIdentifier::factory()->forOwner($pieceA)->adopted('ALT-1')->create();
        InventoryIdentifier::factory()->forOwner($this->article)->adopted('ALT-2')->create();

        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->postJson(route('inventory.identifiers.assignable'), ['article_ids' => [$this->article->id]])
            ->assertForbidden();

        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);
        $queries = 0;
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'inventory_')) {
                $queries++;
            }
        });
        // Reihenfolge wie gewählt, unbekannte IDs fallen weg
        $response = $this->postJson(route('inventory.identifiers.assignable'), [
            'article_ids' => [$withPieces->id, 999999, $this->article->id],
        ])->assertOk()->assertJsonCount(2, 'articles');
        // Artikel, ihre Codes, Stücke, deren Codes und Bilder: unabhängig von der Zahl der Artikel
        $this->assertLessThanOrEqual(5, $queries);

        $response
            ->assertJsonPath('articles.0.article.id', $withPieces->id)
            ->assertJsonPath('articles.0.article.is_detailed_quantity', true)
            ->assertJsonPath('articles.1.identifiers.article.0.value', 'ALT-2');
        $pieces = collect($response->json('articles.0.identifiers.detailed_articles'))->keyBy('name');
        $this->assertSame('ALT-1', $pieces['Gehrock A']['identifiers'][0]['value']);
        $this->assertSame([], $pieces['Gehrock B']['identifiers']);
        // ohne Code-Bilder: die braucht das Zuordnen nicht
        $this->assertStringNotContainsString('data:image', (string) $response->getContent());

        $this->postJson(route('inventory.identifiers.assignable'), ['article_ids' => range(1, 501)])
            ->assertJsonValidationErrors('article_ids');
    }

    /**
     * @param array<int, string> $types
     */
    private function enableTypes(array $types): void
    {
        $settings = app(InventoryLendingSettings::class);
        $settings->identifier_types_enabled = $types;
        $settings->save();
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function settingsPayload(array $overrides = []): array
    {
        $layout = array_merge(
            InventoryLendingSettings::defaultLabelLayout(),
            $overrides['label_layout'] ?? []
        );

        return array_merge([
            'identifier_types_enabled' => ['data_matrix'],
            'identifier_default_content_mode' => 'url',
        ], $overrides, ['label_layout' => $layout]);
    }
}
