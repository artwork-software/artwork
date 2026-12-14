<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\InternalIssue\Models\InternalIssue;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleFilterPreset;
use Artwork\Modules\Inventory\Models\InventoryArticleImage;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Inventory\Models\InventoryTagGroup;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Inventory in the app: lookup on site — list, search, article, availability — with "View inventory". */
final class AppInventoryTest extends TestCase
{
    private InventoryArticleStatus $ready;
    private InventoryArticleStatus $broken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsApiUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->ready = $this->createStatus('Einsatzbereit', 1, default: true);
        $this->broken = $this->createStatus('Defekt', 2);
    }

    #[Test]
    public function meSaysWhetherTheInventoryIsOn(): void
    {
        $this->getJson(route('app.v1.me'))->assertJsonPath('user.permissions.can_view_inventory', true);

        $settings = app(ModuleSettings::class);
        $settings->inventory = false;
        $settings->save();

        $this->getJson(route('app.v1.me'))->assertJsonPath('user.permissions.can_view_inventory', false);
        $this->getJson(route('app.v1.inventory.articles'))->assertForbidden();
    }

    #[Test]
    public function withoutTheViewPermissionTheInventoryIsClosed(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $this->getJson(route('app.v1.me'))->assertJsonPath('user.permissions.can_view_inventory', false);
        $this->getJson(route('app.v1.inventory.categories'))->assertForbidden();
        $this->getJson(route('app.v1.inventory.articles'))->assertForbidden();
    }

    #[Test]
    public function inventoryDispositionAlsoOpensTheInventory(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);

        $this->getJson(route('app.v1.me'))->assertJsonPath('user.permissions.can_view_inventory', true);
        $this->getJson(route('app.v1.inventory.articles'))->assertOk();
    }

    #[Test]
    public function theListPagesThroughTheArticlesInTheWebsOrder(): void
    {
        $light = InventoryCategory::factory()->create(['name' => 'Licht']);
        $sound = InventoryCategory::factory()->create(['name' => 'Ton']);
        $spots = InventorySubCategory::factory()->create(['name' => 'Spots', 'inventory_category_id' => $light->id]);
        $this->article('Mikrofon', $sound);
        $this->article('Fresnel', $light, $spots);

        $this->getJson(route('app.v1.inventory.articles'))
            ->assertOk()
            ->assertJsonPath('articles.0.name', 'Fresnel')
            ->assertJsonPath('articles.0.category', ['id' => $light->id, 'name' => 'Licht'])
            ->assertJsonPath('articles.0.subcategory', ['id' => $spots->id, 'name' => 'Spots'])
            ->assertJsonPath('articles.1.name', 'Mikrofon')
            ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 1, 'total' => 2]);

        $this->getJson(route('app.v1.inventory.articles', ['category_id' => $sound->id]))
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('articles.0.name', 'Mikrofon');
    }

    #[Test]
    public function theListCanBeLimitedToARoomOrToStockInAStatus(): void
    {
        $roomProperty = $this->property('Lagerort', 'room');
        $store = Room::factory()->create();
        $stage = Room::factory()->create();
        $fresnel = $this->article('Fresnel');
        $fresnel->properties()->attach($roomProperty->id, ['value' => (string) $store->id]);
        $fresnel->statusValues()->attach([$this->ready->id => ['value' => 1]]);
        $mixer = $this->article('Mischpult', quantity: 2, detailed: true);
        InventoryDetailedQuantityArticle::factory()->create([
            'inventory_article_id' => $mixer->id,
            'inventory_article_status_id' => $this->broken->id,
            'detail_number' => 1,
            'quantity' => 1,
        ])->properties()->attach($roomProperty->id, ['value' => (string) $stage->id]);

        $this->getJson(route('app.v1.inventory.articles', ['room_id' => $store->id]))
            ->assertOk()
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('articles.0.id', $fresnel->id);
        // A unit kept in the room brings its article into the list
        $this->getJson(route('app.v1.inventory.articles', ['room_id' => $stage->id]))
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('articles.0.id', $mixer->id);
        $this->getJson(route('app.v1.inventory.articles', ['status_id' => $this->ready->id]))
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('articles.0.id', $fresnel->id);
        $this->getJson(route('app.v1.inventory.articles', ['status_id' => $this->broken->id]))
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('articles.0.id', $mixer->id);
    }

    #[Test]
    public function theListFiltersByPropertiesAndTagsLikeTheWeb(): void
    {
        $condition = InventoryArticleProperties::factory()->create([
            'name' => 'Zustand',
            'type' => 'selection',
            'is_filterable' => true,
            'select_values' => ['Gut', 'Defekt'],
        ]);
        $good = $this->article('Fresnel');
        $good->properties()->attach($condition->id, ['value' => 'Gut']);
        $worn = $this->article('Profiler');
        $worn->properties()->attach($condition->id, ['value' => 'Defekt']);
        $stage = InventoryTag::query()->create(['name' => 'Bühne']);
        $worn->tags()->attach($stage->id);

        $this->getJson(route('app.v1.inventory.articles', [
            'filters' => [['property_id' => $condition->id, 'operator' => 'equals', 'value' => 'Gut']],
        ]))->assertOk()->assertJsonCount(1, 'articles')->assertJsonPath('articles.0.id', $good->id);
        $this->getJson(route('app.v1.inventory.articles', ['tag_ids' => [$stage->id]]))
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('articles.0.id', $worn->id);
        $this->getJson(route('app.v1.inventory.articles', [
            'filters' => [['property_id' => $condition->id, 'operator' => 'drop table', 'value' => 'x']],
        ]))->assertUnprocessable()->assertJsonValidationErrors('filters.0.operator');
    }

    #[Test]
    public function theFilterOffersStatusesTheCategorysPropertiesAndTagsByGroup(): void
    {
        $light = InventoryCategory::factory()->create(['name' => 'Licht']);
        $power = $this->property('Leistung', 'number', filterable: true);
        $bought = $this->property('Gekauft', 'date', filterable: true);
        $note = $this->property('Notiz', 'text');
        $light->properties()->attach([$power->id, $note->id]);
        $group = InventoryTagGroup::factory()->create(['name' => 'Abteilung', 'position' => 1]);
        $sound = InventoryTag::query()->create(['name' => 'Ton', 'inventory_tag_group_id' => $group->id]);
        $loose = InventoryTag::query()->create(['name' => 'Leihgabe']);

        $this->getJson(route('app.v1.inventory.filter-options', ['category_id' => $light->id]))
            ->assertOk()
            ->assertJsonPath('statuses.0.name', 'Einsatzbereit')
            ->assertJsonPath('statuses.0.is_default', true)
            ->assertJsonCount(1, 'properties')
            ->assertJsonPath('properties.0.id', $power->id)
            ->assertJsonPath('properties.0.operators', [])
            ->assertJsonPath('tag_groups.0.name', 'Abteilung')
            ->assertJsonPath('tag_groups.0.tags.0.id', $sound->id)
            ->assertJsonPath('tag_groups.1.id', null)
            ->assertJsonPath('tag_groups.1.tags.0.id', $loose->id);
        // Without a category every filterable property, dates with the web's date operators
        $properties = collect($this->getJson(route('app.v1.inventory.filter-options'))->json('properties'))
            ->keyBy('id');
        $this->assertSame('exact', $properties[$bought->id]['operators'][0]);
        $this->assertArrayNotHasKey($note->id, $properties->all());
    }

    #[Test]
    public function savedFiltersAreTheUsersOwnAndOneDefaultAtATime(): void
    {
        $user = $this->actingAsApiUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $condition = InventoryArticleProperties::factory()->create(['type' => 'selection', 'is_filterable' => true]);
        $tag = InventoryTag::query()->create(['name' => 'Bühne']);
        $old = InventoryArticleFilterPreset::query()->create([
            'user_id' => $user->id,
            'name' => 'Alt',
            'is_default' => true,
            'filters' => [['property_id' => $condition->id, 'operator' => 'like', 'value' => true]],
            'tag_ids' => ['3', 0],
        ]);
        $foreign = InventoryArticleFilterPreset::query()->create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Fremd',
        ]);

        $this->getJson(route('app.v1.inventory.filter-presets'))
            ->assertOk()
            ->assertJsonCount(1, 'presets')
            ->assertJsonPath('presets.0.filters.0.value', '1')
            ->assertJsonPath('presets.0.tag_ids', [3]);

        $id = $this->postJson(route('app.v1.inventory.filter-presets.store'), [
            'name' => 'Gute Bühne',
            'is_default' => true,
            'filters' => [['property_id' => $condition->id, 'operator' => 'equals', 'value' => 'Gut']],
            'tag_ids' => [$tag->id],
        ])->assertCreated()->assertJsonPath('preset.is_default', true)->json('preset.id');
        $this->assertFalse($old->refresh()->is_default);

        $this->patchJson(route('app.v1.inventory.filter-presets.update', $old), ['is_default' => true])
            ->assertOk()
            ->assertJsonPath('preset.is_default', true);
        $this->assertFalse(InventoryArticleFilterPreset::query()->findOrFail($id)->is_default);
        // Form data carries the flag as "1"
        $this->patch(route('app.v1.inventory.filter-presets.update', $id), ['is_default' => '1'])->assertOk();
        $this->assertFalse($old->refresh()->is_default);

        $this->patchJson(route('app.v1.inventory.filter-presets.update', $foreign), ['name' => 'Meins'])
            ->assertNotFound();
        $this->deleteJson(route('app.v1.inventory.filter-presets.destroy', $foreign))->assertNotFound();
        $this->deleteJson(route('app.v1.inventory.filter-presets.destroy', $old))->assertNoContent();
        $this->assertModelMissing($old);
    }

    #[Test]
    public function theSearchFindsNamesAndInventoryNumbers(): void
    {
        config()->set('scout.driver', 'collection');
        $fresnel = $this->article('Fresnel');
        $this->article('Mikrofon');

        $this->getJson(route('app.v1.inventory.articles', ['q' => 'fresn']))
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('articles.0.id', $fresnel->id);

        $this->getJson(route('app.v1.inventory.articles', ['q' => $fresnel->inventory_number]))
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('articles.0.id', $fresnel->id);
    }

    #[Test]
    public function anArticleShowsItsStockPlaceAndProperties(): void
    {
        $article = $this->article('Fresnel', quantity: 10);
        $article->statusValues()->attach([
            $this->ready->id => ['value' => 7],
            $this->broken->id => ['value' => 3],
        ]);
        $room = Room::factory()->create(['name' => 'Lager Nord']);
        $article->properties()->attach([
            $this->property('Lagerort', 'room')->id => ['value' => (string) $room->id],
            $this->property('Leistung', 'text')->id => ['value' => '1000 W'],
            $this->property('Geprüft', 'checkbox')->id => ['value' => 'true'],
            $this->property('Handbuch', 'file')->id => ['value' => 'inventory/handbuch.pdf'],
            $this->property('Notiz', 'text')->id => ['value' => ''],
        ]);
        InventoryArticleImage::factory()->create([
            'inventory_article_id' => $article->id,
            'image' => 'inventory_articles/fresnel.jpg',
            'thumbnail' => 'inventory_articles/thumbnails/fresnel.webp',
            'is_main_image' => true,
        ]);

        $response = $this->getJson(route('app.v1.inventory.articles.show', $article))->assertOk();

        $response
            ->assertJsonPath('article.room', ['id' => $room->id, 'name' => 'Lager Nord'])
            ->assertJsonPath('article.ready_quantity', 7)
            ->assertJsonPath('article.total_quantity', 10)
            ->assertJsonPath('article.statuses.0.name', 'Einsatzbereit')
            ->assertJsonPath('article.statuses.0.ready', true)
            ->assertJsonPath('article.statuses.1.quantity', 3)
            ->assertJsonPath('article.statuses.1.ready', false)
            ->assertJsonPath('article.units', []);
        $this->assertSame(
            [['Leistung', '1000 W'], ['Geprüft', '1']],
            array_map(
                static fn (array $row): array => [$row['name'], $row['value']],
                $response->json('article.properties'),
            ),
        );
        $this->assertStringEndsWith('/storage/inventory_articles/fresnel.jpg', $response->json('article.images.0.url'));
        $this->assertTrue($response->json('article.images.0.is_main'));
        $this->assertStringEndsWith(
            '/storage/inventory_articles/thumbnails/fresnel.webp',
            $response->json('article.thumbnail_url'),
        );
    }

    #[Test]
    public function aDetailedArticleListsItsUnitsAndSumsThemPerStatus(): void
    {
        $article = $this->article('Funkstrecke', quantity: 3, detailed: true);
        foreach ([3 => $this->ready, 1 => $this->broken, 2 => $this->ready] as $number => $status) {
            InventoryDetailedQuantityArticle::factory()->create([
                'inventory_article_id' => $article->id,
                'inventory_article_status_id' => $status->id,
                'detail_number' => $number,
                'inventory_number' => sprintf('%s-%03d', $article->inventory_number, $number),
                'quantity' => 1,
            ]);
        }

        $this->getJson(route('app.v1.inventory.articles.show', $article))
            ->assertOk()
            ->assertJsonPath('article.ready_quantity', 2)
            ->assertJsonPath('article.statuses', [
                [
                    'id' => $this->ready->id, 'name' => 'Einsatzbereit', 'color' => '#00aa00',
                    'quantity' => 2, 'ready' => true,
                ],
                [
                    'id' => $this->broken->id, 'name' => 'Defekt', 'color' => '#00aa00',
                    'quantity' => 1, 'ready' => false,
                ],
            ])
            ->assertJsonCount(3, 'article.units')
            ->assertJsonPath('article.units.0.status.name', 'Defekt');
    }

    #[Test]
    public function availabilityTakesOffWhatIssuesBookInTheRange(): void
    {
        $article = $this->article('Fresnel', quantity: 5);
        $issue = InternalIssue::factory()->create([
            'start_date' => '2026-11-10',
            'start_time' => '14:00',
            'end_date' => '2026-11-12',
            'end_time' => '18:00',
        ]);
        $issue->articles()->attach($article->id, ['quantity' => 2]);
        $range = static fn (string $start, string $end): array => [
            'article' => $article, 'start' => $start, 'end' => $end,
        ];

        $this->getJson(route('app.v1.inventory.articles.availability', $range('2026-11-11', '2026-11-11')))
            ->assertOk()
            ->assertJsonPath('available', 3)
            ->assertJsonPath('reserved', 2)
            ->assertJsonPath('total', 5);

        $this->getJson(route('app.v1.inventory.articles.availability', $range('2026-11-13', '2026-11-14')))
            ->assertJsonPath('available', 5)
            ->assertJsonPath('bookings', []);
    }

    #[Test]
    public function availabilityListsTheIssuesHoldingTheArticle(): void
    {
        // In the future: an overdue external issue would stay booked until today
        $article = $this->article('Fresnel', quantity: 5);
        $project = Project::factory()->create(['name' => 'Die Möwe']);
        $internal = InternalIssue::factory()->create([
            'name' => 'Probenbedarf',
            'project_id' => $project->id,
            'start_date' => '2030-11-10',
            'start_time' => '14:00',
            'end_date' => '2030-11-12',
            'end_time' => '18:00',
        ]);
        $internal->articles()->attach($article->id, ['quantity' => 2]);
        $external = ExternalIssue::factory()->create([
            'name' => 'Leihe',
            'project_id' => null,
            'external_name' => 'Theater am Markt',
            'issue_date' => '2030-11-09',
            'return_date' => '2030-11-11',
        ]);
        $external->articles()->attach($article->id, ['quantity' => 1]);

        $this->getJson(route('app.v1.inventory.articles.availability', [
            'article' => $article, 'start' => '2030-11-11', 'end' => '2030-11-11',
        ]))
            ->assertOk()
            ->assertJsonCount(2, 'bookings')
            ->assertJsonPath('bookings.0', [
                'type' => 'external',
                'name' => 'Leihe',
                'borrower' => 'Theater am Markt',
                'project' => null,
                'start' => '2030-11-09',
                'end' => '2030-11-11',
                'quantity' => 1,
            ])
            ->assertJsonPath('bookings.1', [
                'type' => 'internal',
                'name' => 'Probenbedarf',
                'borrower' => null,
                'project' => ['id' => $project->id, 'name' => 'Die Möwe'],
                'start' => '2030-11-10',
                'end' => '2030-11-12',
                'quantity' => 2,
            ]);
    }

    #[Test]
    public function imageUrlsUseTheHostTheAppReachedCoreOn(): void
    {
        // The public disk pastes APP_URL in front; a device knows core only by the host it called
        config()->set('filesystems.disks.public.url', 'http://localhost/storage');
        $article = $this->article('Fresnel');
        InventoryArticleImage::factory()->create([
            'inventory_article_id' => $article->id,
            'image' => 'inventory_articles/fresnel.jpg',
            'thumbnail' => null,
        ]);

        $this->getJson('https://haus.example.org/api/app/v1/inventory/articles/' . $article->id)
            ->assertOk()
            ->assertJsonPath('article.images.0.url', 'https://haus.example.org/storage/inventory_articles/fresnel.jpg')
            ->assertJsonPath(
                'article.thumbnail_url',
                'https://haus.example.org/storage/inventory_articles/fresnel.jpg',
            );
    }

    #[Test]
    public function meCarriesTheHouseLogoForArticlesWithoutPhoto(): void
    {
        $settings = app(GeneralSettings::class);
        $settings->big_logo_path = 'logo/haus.png';
        $settings->save();

        $logoUrl = $this->getJson(route('app.v1.me'))->json('instance.logo_url');
        $this->assertStringEndsWith('/storage/logo/haus.png', $logoUrl);
    }

    #[Test]
    public function availabilityCoversAQuarterAndStopsAfterAYearWithAMessage(): void
    {
        $article = $this->article('Fresnel', quantity: 5);

        $this->getJson(route('app.v1.inventory.articles.availability', [
            'article' => $article, 'start' => '2030-09-01', 'end' => '2030-11-30',
        ]))->assertOk()->assertJsonPath('available', 5);

        $this->getJson(route('app.v1.inventory.articles.availability', [
            'article' => $article, 'start' => '2030-01-01', 'end' => '2031-01-02',
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.end.0', __('The requested range must not exceed :days days.', ['days' => 366]));
    }

    #[Test]
    public function editingNeedsTheCreateEditPermission(): void
    {
        $article = $this->article('Fresnel');

        $this->getJson(route('app.v1.inventory.articles.show', $article))->assertJsonPath('article.can_edit', false);
        $this->getJson(route('app.v1.inventory.articles.edit', $article))->assertForbidden();
        $this->patchJson(route('app.v1.inventory.articles.update', $article), ['name' => 'Neu'])->assertForbidden();
        $this->post(route('app.v1.inventory.articles.images.store', $article), [], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    #[Test]
    public function aRestrictedTagLocksTheArticleLikeInTheWeb(): void
    {
        $this->actingAsEditor();
        $article = $this->article('Fresnel');
        $tag = InventoryTag::query()->create(['name' => 'Tonabteilung', 'has_restricted_permissions' => true]);
        $article->tags()->attach($tag->id);

        $this->getJson(route('app.v1.inventory.articles.show', $article))->assertJsonPath('article.can_edit', false);
        $this->getJson(route('app.v1.inventory.articles.edit', $article))->assertForbidden();
        $this->patchJson(route('app.v1.inventory.articles.update', $article), ['name' => 'Neu'])->assertForbidden();
    }

    #[Test]
    public function theEditorHandsOutTheFormAndWhatItOffers(): void
    {
        $user = $this->actingAsEditor();
        $category = InventoryCategory::factory()->create(['name' => 'Licht']);
        $power = $this->property('Leistung', 'text');
        $colour = InventoryArticleProperties::factory()->create([
            'name' => 'Farbe', 'type' => 'selection', 'select_values' => ['Schwarz', 'Weiß'],
        ]);
        $category->properties()->attach($power->id, ['value' => '500 W', 'position' => 1]);
        $article = $this->article('Fresnel', $category, quantity: 3);
        $article->statusValues()->attach($this->ready->id, ['value' => 3]);
        $article->properties()->attach($colour->id, ['value' => 'Weiß']);
        $open = InventoryTag::query()->create(['name' => 'Bühne', 'has_restricted_permissions' => false]);
        $cleared = InventoryTag::query()->create(['name' => 'Ton', 'has_restricted_permissions' => true]);
        $cleared->allowedUsers()->attach($user->id);
        InventoryTag::query()->create(['name' => 'Licht', 'has_restricted_permissions' => true]);
        $article->tags()->attach($open->id);

        $response = $this->getJson(route('app.v1.inventory.articles.edit', $article))->assertOk();

        $response
            ->assertJsonPath('form.name', 'Fresnel')
            ->assertJsonPath('form.inventory_category_id', $category->id)
            ->assertJsonPath('form.statusValues', [
                ['id' => $this->ready->id, 'value' => 3],
                ['id' => $this->broken->id, 'value' => 0],
            ])
            ->assertJsonPath('form.properties', [['id' => $colour->id, 'value' => 'Weiß']])
            ->assertJsonPath('form.tag_ids', [$open->id])
            ->assertJsonPath('options.categories.0.properties', [['id' => $power->id, 'value' => '500 W']]);
        $definitions = collect($response->json('options.properties'))->keyBy('id');
        $this->assertSame(['Schwarz', 'Weiß'], $definitions[$colour->id]['select_values']);
        $this->assertSame('selection', $definitions[$colour->id]['type']);
        $this->assertSame(
            ['Bühne' => true, 'Ton' => true, 'Licht' => false],
            collect($response->json('options.tags'))->pluck('can_use', 'name')->all(),
        );
    }

    #[Test]
    public function savingGoesThroughTheWebEditorsService(): void
    {
        $this->actingAsEditor();
        $category = InventoryCategory::factory()->create();
        $spots = InventorySubCategory::factory()->create(['inventory_category_id' => $category->id]);
        $room = Room::factory()->create(['name' => 'Lager Süd']);
        $roomProperty = $this->property('Lagerort', 'room');
        $article = $this->article('Fresnel', quantity: 3);
        $article->statusValues()->attach($this->ready->id, ['value' => 3]);
        $form = $this->getJson(route('app.v1.inventory.articles.edit', $article))->json('form');

        $this->patchJson(route('app.v1.inventory.articles.update', $article), [
            ...$form,
            'name' => 'Fresnel 2 kW',
            'description' => 'Mit Torblende',
            'inventory_category_id' => $category->id,
            'inventory_sub_category_id' => $spots->id,
            'statusValues' => [['id' => $this->ready->id, 'value' => 2], ['id' => $this->broken->id, 'value' => 1]],
            'properties' => [['id' => $roomProperty->id, 'value' => (string) $room->id]],
        ])
            ->assertOk()
            ->assertJsonPath('article.name', 'Fresnel 2 kW')
            ->assertJsonPath('article.description', 'Mit Torblende')
            ->assertJsonPath('article.subcategory.id', $spots->id)
            ->assertJsonPath('article.room', ['id' => $room->id, 'name' => 'Lager Süd'])
            ->assertJsonPath('article.ready_quantity', 2)
            ->assertJsonPath('article.statuses.1.quantity', 1);
    }

    #[Test]
    public function savingKeepsTheWebEditorsChecks(): void
    {
        $this->actingAsEditor();
        $required = InventoryArticleProperties::factory()->create([
            'name' => 'Seriennummer',
            'type' => 'text',
            'is_required' => true,
        ]);
        $article = $this->article('Fresnel', quantity: 3);
        $form = $this->getJson(route('app.v1.inventory.articles.edit', $article))->json('form');

        $this->patchJson(route('app.v1.inventory.articles.update', $article), [
            ...$form,
            'statusValues' => [['id' => $this->ready->id, 'value' => 2]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);
        $this->patchJson(route('app.v1.inventory.articles.update', $article), [
            ...$form,
            'statusValues' => [['id' => $this->ready->id, 'value' => 3]],
            'properties' => [['id' => $required->id, 'value' => ' ']],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['properties.0.value']);

        $this->patchJson(route('app.v1.inventory.articles.update', $article), [
            ...$form,
            'is_detailed_quantity' => true,
            'detailed_article_quantities' => [
                [
                    'id' => null,
                    'name' => 'Einheit',
                    'description' => null,
                    'quantity' => 1,
                    'status' => null,
                    'properties' => [],
                ],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['detailed_article_quantities.0.status']);
    }

    #[Test]
    public function unitsAreSavedWithTheirStatusAndTheTotalFollowsThem(): void
    {
        $this->actingAsEditor();
        $article = $this->article('Funkstrecke', quantity: 1, detailed: true);
        $unit = InventoryDetailedQuantityArticle::factory()->create([
            'inventory_article_id' => $article->id,
            'inventory_article_status_id' => $this->ready->id,
            'detail_number' => 1,
            'quantity' => 1,
        ]);
        $form = $this->getJson(route('app.v1.inventory.articles.edit', $article))->json('form');
        $units = $form['detailed_article_quantities'];
        $units[0]['status'] = ['id' => $this->broken->id];
        $units[] = [
            'id' => null, 'name' => 'Sender 2', 'description' => null, 'quantity' => 1,
            'status' => ['id' => $this->ready->id], 'properties' => [],
        ];

        $this->patchJson(route('app.v1.inventory.articles.update', $article), [
            ...$form,
            'detailed_article_quantities' => $units,
        ])
            ->assertOk()
            ->assertJsonPath('article.total_quantity', 2)
            ->assertJsonPath('article.ready_quantity', 1)
            ->assertJsonCount(2, 'article.units')
            ->assertJsonPath('article.units.0.id', $unit->id)
            ->assertJsonPath('article.units.0.status.id', $this->broken->id);
    }

    #[Test]
    public function photosAreAddedAndRemoved(): void
    {
        Storage::fake('public');
        Queue::fake();
        $this->actingAsEditor();
        $article = $this->article('Fresnel');
        $old = InventoryArticleImage::factory()->create([
            'inventory_article_id' => $article->id,
            'image' => 'inventory_articles/alt.jpg',
            'is_main_image' => true,
        ]);

        $response = $this->post(route('app.v1.inventory.articles.images.store', $article), [
            'image' => UploadedFile::fake()->image('foto.jpg'),
            'is_main' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $response->assertJsonCount(2, 'article.images')->assertJsonPath('article.images.1.id', $old->id);
        $this->assertFalse($old->fresh()->is_main_image);
        $stored = $article->images()->whereKeyNot($old->id)->firstOrFail();
        Storage::disk('public')->assertExists($stored->image);

        $this->post(route('app.v1.inventory.articles.images.store', $article), [
            'image' => UploadedFile::fake()->create('notiz.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->deleteJson(route('app.v1.inventory.articles.images.destroy', ['article' => $article, 'image' => $old]))
            ->assertNoContent();
        $this->assertSoftDeleted($old);
        $other = InventoryArticleImage::factory()->create(['inventory_article_id' => $this->article('Mikrofon')->id]);
        $this->deleteJson(route('app.v1.inventory.articles.images.destroy', ['article' => $article, 'image' => $other]))
            ->assertNotFound();
    }

    private function actingAsEditor(): User
    {
        return $this->actingAsApiUserWith([
            PermissionEnum::INVENTORY_VIEW->value,
            PermissionEnum::INVENTORY_CREATE_EDIT->value,
        ]);
    }

    private function article(
        string $name,
        ?InventoryCategory $category = null,
        ?InventorySubCategory $subCategory = null,
        int $quantity = 1,
        bool $detailed = false,
    ): InventoryArticle {
        $category ??= InventoryCategory::factory()->create(['name' => 'Allgemein']);

        return InventoryArticle::factory()->create([
            'name' => $name,
            'quantity' => $quantity,
            'is_detailed_quantity' => $detailed,
            'inventory_category_id' => $category->id,
            'inventory_sub_category_id' => $subCategory?->id,
        ]);
    }

    private function createStatus(string $name, int $order, bool $default = false): InventoryArticleStatus
    {
        $status = new InventoryArticleStatus(['name' => $name, 'color' => '#00aa00', 'order' => $order]);
        $status->default = $default;
        $status->save();

        return $status;
    }

    private function property(string $name, string $type, bool $filterable = false): InventoryArticleProperties
    {
        return InventoryArticleProperties::factory()->create([
            'name' => $name,
            'type' => $type,
            'is_filterable' => $filterable,
        ]);
    }
}
