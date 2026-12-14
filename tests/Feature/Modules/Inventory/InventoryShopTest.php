<?php

namespace Tests\Feature\Modules\Inventory;

use Illuminate\Support\Facades\Cache;
use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Artwork\Modules\Inventory\Support\ShopSender;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Inventory\Enums\InventoryArticleImageRoleEnum;
use Artwork\Modules\Inventory\Enums\InventoryShopRequestStatusEnum;
use Artwork\Modules\Inventory\Jobs\NotifyDispositionOfShopRequestJob;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Models\InventoryShopRequestItem;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Notifications\InventoryArticleNotification;
use Artwork\Modules\Inventory\Notifications\InventoryShopRequestAcceptedNotification;
use Artwork\Modules\Inventory\Notifications\InventoryShopRequestDeclinedNotification;
use Artwork\Modules\Inventory\Notifications\InventoryShopRequestReceivedNotification;
use Artwork\Modules\Inventory\Services\InventoryShopRequestService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Öffentlicher Shop: Außensicht ohne Login, Warenkorb-Anfrage und die Übernahme in eine Ausgabe.
 */
final class InventoryShopTest extends FeatureTestCase
{
    private InventoryCategory $publicCategory;
    private InventoryCategory $internalCategory;
    private InventoryArticle $costume;
    private InventoryArticle $tool;
    private InventoryArticleProperties $size;
    private InventoryArticleProperties $storage;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 10:00:00');

        $moduleSettings = app(ModuleSettings::class);
        $moduleSettings->inventory = true;
        $moduleSettings->save();
        $this->configure(['shop_enabled' => true, 'pricing_enabled' => false, 'identifier_types_enabled' => []]);

        $this->publicCategory = InventoryCategory::factory()->create(['name' => 'Kostüme', 'show_in_shop' => true]);
        $this->internalCategory = InventoryCategory::factory()->create(['name' => 'Werkzeug', 'show_in_shop' => false]);
        $this->size = InventoryArticleProperties::factory()->create([
            'name' => 'Größe',
            'type' => 'selection',
            'select_values' => ['S', 'M'],
            'show_in_shop' => true,
            'is_filterable' => true,
        ]);
        $this->storage = InventoryArticleProperties::factory()->create([
            'name' => 'Lagerplatz',
            'type' => 'text',
            'show_in_shop' => false,
        ]);

        $this->costume = $this->article($this->publicCategory, 'Gehrock', 2, [
            $this->size->id => 'M',
            $this->storage->id => 'Regal 7',
        ]);
        $this->tool = $this->article($this->internalCategory, 'Akkuschrauber', 3);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function withTheShopSwitchedOffNoShopAddressExists(): void
    {
        $this->configure(['shop_enabled' => false]);

        $this->get(route('shop.index'))->assertNotFound();
        $this->get(route('shop.articles.show', $this->costume->id))->assertNotFound();
        $this->get(route('shop.cart'))->assertNotFound();
        $this->postJson(route('shop.cart.items'), ['ids' => [$this->costume->id]])->assertNotFound();
        $this->post(route('shop.requests.store'), $this->requestPayload())->assertNotFound();
        $this->assertSame(0, InventoryShopRequest::query()->count());
    }

    #[Test]
    public function guestsSeeOnlyArticlesOfReleasedCategoriesAndOnlyReleasedProperties(): void
    {
        $response = $this->get(route('shop.index'))->assertOk();

        $response->assertInertia(fn ($page) => $page
            ->component('Shop/Catalog')
            ->has('articles.data', 1)
            ->where('articles.data.0.name', 'Gehrock')
            ->where('articles.data.0.properties.0.name', 'Größe')
            ->where('articles.data.0.properties.0.value', 'M')
            ->has('articles.data.0.properties', 1)
            ->where('articles.data.0.availability.available', 2)
            ->where('articles.data.0.price', null)
            ->where('categories.0.name', 'Kostüme')
            ->has('categories', 1)
            ->where('filterableProperties.0.values', ['S', 'M'])
            ->missing('articles.data.0.inventory_number')
            ->missing('auth')
            ->missing('permissionsArray')
            ->missing('rolesArray'));

        $content = $response->getContent();
        $this->assertStringNotContainsString('Akkuschrauber', $content);
        $this->assertStringNotContainsString('Regal 7', $content);
        $this->assertStringNotContainsString('Lagerplatz', $content);
    }

    #[Test]
    public function theCatalogCanBeSearchedAndFiltered(): void
    {
        $subCategory = InventorySubCategory::factory()->create(['inventory_category_id' => $this->publicCategory->id]);
        $hat = $this->article($this->publicCategory, 'Zylinder', 1, [$this->size->id => 'S'], $subCategory->id);

        $names = fn (array $query): array => $this->get(route('shop.index', $query))
            ->assertOk()
            ->viewData('page')['props']['articles']['data'];

        $this->assertSame(['Zylinder'], array_column($names(['search' => 'zylin']), 'name'));
        $this->assertSame(['Zylinder'], array_column($names(['sub_category' => $subCategory->id]), 'name'));
        $this->assertSame(['Gehrock'], array_column($names(['properties' => [$this->size->id => 'M']]), 'name'));
        $this->assertCount(2, $names(['category' => $this->publicCategory->id]));
        // eine Kategorie außerhalb des Shops ist kein Filter: es bleibt bei allen sichtbaren Artikeln
        $this->assertCount(2, $names(['category' => $this->internalCategory->id]));
        $this->assertCount(2, $names(['category' => $this->publicCategory->id, 'sub_category' => 999999]));
        // nicht freigegebene Eigenschaften sind kein Filter: der Wert darf nichts verraten
        $this->assertCount(2, $names(['properties' => [$this->storage->id => 'Regal 7']]));
        $this->assertCount(0, $names(['search' => 'Regal 7']));
        $this->assertTrue($hat->exists);
    }

    #[Test]
    public function theArticlePageExistsOnlyForVisibleArticles(): void
    {
        $this->get(route('shop.articles.show', $this->costume->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Shop/Article')
                ->where('article.name', 'Gehrock')
                ->where('hasExplicitPeriod', false));

        $this->get(route('shop.articles.show', $this->tool->id))->assertNotFound();

        $this->costume->delete();
        $this->get(route('shop.articles.show', $this->costume->id))->assertNotFound();
        $this->get(route('shop.articles.show', 999999))->assertNotFound();
    }

    #[Test]
    public function availabilityFollowsTheChosenPeriod(): void
    {
        $issue = ExternalIssue::factory()->create([
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
        ]);
        $issue->articles()->attach($this->costume->id, ['quantity' => 2]);

        $available = fn (array $query): int => $this->get(route('shop.articles.show', ['article' => $this->costume->id] + $query))
            ->assertOk()
            ->viewData('page')['props']['article']['availability']['available'];

        $this->assertSame(2, $available([]));
        $this->assertSame(0, $available(['start_date' => '2026-12-11', 'end_date' => '2026-12-11']));
        $this->assertSame(0, $available(['start_date' => '2026-12-05', 'end_date' => '2026-12-10']));
        $this->assertSame(2, $available(['start_date' => '2026-12-14', 'end_date' => '2026-12-16']));
        // ein Ende vor dem Beginn wird wie ein einzelner Tag behandelt statt einen Fehler zu werfen
        $this->assertSame(0, $available(['start_date' => '2026-12-11', 'end_date' => '2026-12-01']));
    }

    #[Test]
    public function aLinkWithUnusableValuesStillShowsTheCatalog(): void
    {
        $this->get(route('shop.index', [
            'start_date' => 'morgen',
            'end_date' => '2026-02-31',
            'category' => 'abc',
            'search' => ['feld'],
            'properties' => 'kaputt',
        ]))->assertOk()->assertInertia(fn ($page) => $page
            ->has('articles.data', 1)
            ->where('filters.start_date', null)
            ->where('filters.category', null)
            ->where('filters.search', ''));

        $this->get(route('shop.articles.show', ['article' => $this->costume->id, 'start_date' => '31.12.2026']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('hasExplicitPeriod', false));

        // ein Ende vor dem Beginn zählt als einzelner Tag und kommt auch so zurück
        $this->get(route('shop.index', ['start_date' => '2026-12-11', 'end_date' => '2026-12-01']))
            ->assertInertia(fn ($page) => $page
                ->where('filters.start_date', '2026-12-11')
                ->where('filters.end_date', '2026-12-11'));
    }

    #[Test]
    public function aMissingArticleShowsTheShopsOwnNotFoundPage(): void
    {
        $this->get(route('shop.articles.show', 999999))
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page->component('Shop/NotFound')->has('shop.title'));
    }

    #[Test]
    public function theCatalogDoesNotQueryTheDatabasePerArticle(): void
    {
        $countQueries = function (): int {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            $this->get(route('shop.index'))->assertOk();
            \Illuminate\Support\Facades\DB::disableQueryLog();

            return count(\Illuminate\Support\Facades\DB::getQueryLog());
        };

        // erster Aufruf lädt einmalig Einstellungen in den Speicher und zählt deshalb nicht
        $countQueries();
        $withOneArticle = $countQueries();
        for ($i = 1; $i <= 8; $i++) {
            $this->article($this->publicCategory, 'Kostüm ' . $i, 1, [$this->size->id => 'S']);
        }

        $this->assertSame($withOneArticle, $countQueries(), 'Die Zahl der Abfragen darf nicht mit den Artikeln wachsen');
    }

    #[Test]
    public function aFilterOnAPropertyThatIsNotOfferedIsIgnored(): void
    {
        $this->get(route('shop.index', ['properties' => [$this->storage->id => 'Regal 7', 999999 => 'x']]))
            ->assertInertia(fn ($page) => $page->where('filters.properties', []));
    }

    #[Test]
    public function pricesAppearOnlyWhilePricingIsEnabled(): void
    {
        $priceCategory = InventoryArticleProperties::factory()->create([
            'type' => 'selection',
            'select_values' => ['PK 1'],
            'value_prices' => [['value' => 'PK 1', 'type' => 'amount', 'amount' => 18]],
            'show_in_shop' => false,
        ]);
        $this->costume->properties()->attach($priceCategory->id, ['value' => 'PK 1']);
        $this->configure(['pricing_enabled' => true, 'price_mode' => 'per_day']);

        $this->get(route('shop.articles.show', $this->costume->id))
            ->assertInertia(fn ($page) => $page
                ->where('article.price.amount', 18)
                ->where('article.price.mode', 'per_day')
                // die Preiskategorie selbst ist nicht freigegeben und bleibt unsichtbar
                ->has('article.properties', 1));
    }

    #[Test]
    public function theCartEndpointReturnsOnlyVisibleArticles(): void
    {
        $this->postJson(route('shop.cart.items'), [
            'ids' => [$this->costume->id, $this->tool->id, 999999],
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
        ])->assertOk()->assertJsonCount(1, 'articles')->assertJsonPath('articles.0.name', 'Gehrock');
    }

    #[Test]
    public function aRequestIsStoredWithItsArticlesAndThePeopleInChargeAreNotified(): void
    {
        $this->configure(['pricing_enabled' => true]);
        $priceCategory = InventoryArticleProperties::factory()->create([
            'type' => 'selection',
            'select_values' => ['PK 1'],
            'value_prices' => [['value' => 'PK 1', 'type' => 'amount', 'amount' => 18]],
        ]);
        $this->costume->properties()->attach($priceCategory->id, ['value' => 'PK 1']);
        $disposition = User::factory()->create();
        $disposition->givePermissionTo(PermissionEnum::INVENTORY_DISPOSITION->value);
        $uninvolved = User::factory()->create();

        $this->post(route('shop.requests.store'), $this->requestPayload([
            'items' => [
                ['id' => $this->costume->id, 'quantity' => 2],
                // nicht im Shop sichtbar: wird übergangen
                ['id' => $this->tool->id, 'quantity' => 1],
            ],
        ]))->assertRedirect(route('shop.requests.sent'));

        $request = InventoryShopRequest::query()->with('items')->sole();
        $this->assertSame('Mara Lind', $request->name);
        $this->assertSame('2026-12-10', $request->start_date->toDateString());
        $this->assertTrue($request->isOpen());
        $this->assertCount(1, $request->items);
        $this->assertSame($this->costume->id, $request->items[0]->inventory_article_id);
        $this->assertSame(2, $request->items[0]->quantity);
        $this->assertSame('18.00', $request->items[0]->unit_price);

        // Die Disposition erfährt es im Hintergrund, das Absenden wartet nicht darauf
        Notification::assertNotSentTo($disposition, InventoryArticleNotification::class);
        Bus::assertDispatched(
            NotifyDispositionOfShopRequestJob::class,
            fn (NotifyDispositionOfShopRequestJob $job): bool => $job->shopRequest->is($request)
        );
        (new NotifyDispositionOfShopRequestJob($request))->handle(app(InventoryShopRequestService::class));

        Notification::assertSentTo($disposition, InventoryArticleNotification::class);
        Notification::assertNotSentTo($uninvolved, InventoryArticleNotification::class);

        // Die anfragende Person bekommt eine Eingangsbestätigung mit ihren Artikeln
        Notification::assertSentOnDemand(
            InventoryShopRequestReceivedNotification::class,
            function (InventoryShopRequestReceivedNotification $notification, array $channels, object $notifiable) {
                $mail = $notification->toMail($notifiable);

                return $channels === ['mail']
                    && $notifiable->routes['mail'] === 'mara@example.test'
                    && $mail->viewData['items'] === [['name' => 'Gehrock', 'quantity' => 2]]
                    && str_contains((string) $mail->render(), 'Gehrock');
            }
        );

        $this->get(route('shop.requests.sent'))->assertOk()->assertInertia(
            fn ($page) => $page->component('Shop/RequestSent')
        );
    }

    #[Test]
    public function aFilledHoneypotLooksLikeSuccessButStoresNothing(): void
    {
        $this->post(route('shop.requests.store'), $this->requestPayload(['website' => 'https://spam.example']))
            ->assertRedirect(route('shop.requests.sent'));

        $this->assertSame(0, InventoryShopRequest::query()->count());
        Notification::assertNothingSent();
    }

    #[Test]
    public function invalidRequestsAreRejected(): void
    {
        $this->post(route('shop.requests.store'), $this->requestPayload([
            'name' => '',
            'email' => 'keine-adresse',
            'start_date' => '2026-11-30',
            'end_date' => '2026-11-29',
            'items' => [],
        ]))->assertSessionHasErrors(['name', 'email', 'start_date', 'end_date', 'items']);

        $this->post(route('shop.requests.store'), $this->requestPayload([
            'items' => [['id' => $this->costume->id, 'quantity' => 0]],
        ]))->assertSessionHasErrors('items.0.quantity');

        // nur Artikel, die der Shop nicht zeigt
        $this->post(route('shop.requests.store'), $this->requestPayload([
            'items' => [['id' => $this->tool->id, 'quantity' => 1]],
        ]))->assertSessionHasErrors('items');

        $this->assertSame(0, InventoryShopRequest::query()->count());
    }

    #[Test]
    public function requestsAreRateLimitedPerAddress(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('shop.requests.store'), $this->requestPayload(['email' => "person{$attempt}@example.test"]))
                ->assertRedirect(route('shop.requests.sent'));
        }

        $this->post(route('shop.requests.store'), $this->requestPayload(['email' => '']))->assertStatus(429);
        $this->assertSame(5, InventoryShopRequest::query()->count());
    }

    #[Test]
    public function theSameAddressGetsOnlyAFewConfirmationsPerDay(): void
    {
        for ($attempt = 1; $attempt <= InventoryShopRequestService::DAILY_LIMIT_PER_EMAIL; $attempt++) {
            $this->post(route('shop.requests.store'), $this->requestPayload())
                ->assertRedirect(route('shop.requests.sent'));
        }

        // dieselbe Adresse ein weiteres Mal: abgewiesen, keine weitere Mail an dieses Postfach
        $this->post(route('shop.requests.store'), $this->requestPayload())->assertSessionHasErrors('items');
        $this->assertSame(InventoryShopRequestService::DAILY_LIMIT_PER_EMAIL, InventoryShopRequest::query()->count());

        // ohne Adresse und mit anderer Adresse geht es weiter, am nächsten Tag auch mit derselben
        $this->post(route('shop.requests.store'), $this->requestPayload(['email' => 'andere@example.test']))
            ->assertRedirect(route('shop.requests.sent'));
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->post(route('shop.requests.store'), $this->requestPayload())
            ->assertRedirect(route('shop.requests.sent'));
    }

    #[Test]
    public function namesThatDoNotLookLikeNamesAreLeftOutOfTheGreeting(): void
    {
        // Anrede der Mails, die das Haus selbst auslöst (die Eingangsbestätigung nennt keinen Namen)
        $render = fn (string $name): string => (string) (new InventoryShopRequestDeclinedNotification(
            $this->shopRequest(['name' => $name])
        ))->toMail(new \Illuminate\Notifications\AnonymousNotifiable())->render();

        $this->assertStringContainsString('Anne-Marie O’Neil', $render('Anne-Marie O’Neil'));
        foreach (['evil-shop.com', 'Gewinn 100 % sicher!', str_repeat('a', 80), 'Mara <b>Lind</b>'] as $name) {
            $this->assertStringNotContainsString($name, $render($name));
        }
    }

    #[Test]
    public function openRequestsAreListedForDispositionAndCanBeDeclined(): void
    {
        $open = $this->shopRequest();
        $this->shopRequest(['status' => InventoryShopRequestStatusEnum::Declined]);

        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->getJson(route('inventory.shop-requests.index'))->assertForbidden();
        $this->postJson(route('inventory.shop-requests.decline', $open))->assertForbidden();

        $user = $this->actingAsUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);
        $this->getJson(route('inventory.shop-requests.count'))->assertOk()->assertJsonPath('count', 1);
        $this->getJson(route('inventory.shop-requests.index'))
            ->assertOk()
            ->assertJsonCount(1, 'requests')
            ->assertJsonPath('requests.0.id', $open->id)
            ->assertJsonPath('requests.0.items.0.article.name', 'Gehrock')
            ->assertJsonPath('requests.0.items.0.quantity', 2);

        $this->postJson(route('inventory.shop-requests.decline', $open))->assertNoContent();
        $this->assertSame(InventoryShopRequestStatusEnum::Declined, $open->fresh()->status);
        $this->assertSame($user->id, $open->fresh()->handled_by_id);

        $this->postJson(route('inventory.shop-requests.decline', $open))->assertStatus(409);
    }

    #[Test]
    public function creatingAnIssueFromARequestMarksItAsHandled(): void
    {
        $shopRequest = $this->shopRequest();
        $admin = $this->actingAsAdmin();

        $this->post(route('extern-issue-of-material.store'), [
            'name' => 'Shop-Anfrage: Freie Bühne',
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
            'external_name' => 'Freie Bühne',
            'articles' => [['id' => $this->costume->id, 'quantity' => 2]],
            'shop_request_id' => $shopRequest->id,
        ])->assertSessionHasNoErrors();

        $issue = ExternalIssue::query()->sole();
        $shopRequest->refresh();
        $this->assertSame(InventoryShopRequestStatusEnum::Converted, $shopRequest->status);
        $this->assertSame($issue->id, $shopRequest->external_issue_id);
        $this->assertSame($admin->id, $shopRequest->handled_by_id);
    }

    #[Test]
    public function aRequestThatWasAlreadyHandledIsNotLinkedAgain(): void
    {
        $declined = $this->shopRequest(['status' => InventoryShopRequestStatusEnum::Declined]);
        $this->actingAsAdmin();

        $this->post(route('extern-issue-of-material.store'), [
            'name' => 'Ausgabe',
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
            'external_name' => 'Freie Bühne',
            'shop_request_id' => $declined->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(InventoryShopRequestStatusEnum::Declined, $declined->fresh()->status);
        $this->assertNull($declined->fresh()->external_issue_id);
    }

    #[Test]
    public function aScannedCodeLeadsGuestsToTheShopOnlyForVisibleArticles(): void
    {
        InventoryIdentifier::factory()->forOwner($this->costume)->adopted('KOSTUEM-1')->create();
        InventoryIdentifier::factory()->forOwner($this->tool)->adopted('WERKZEUG-1')->create();

        $this->get(route('inventory.identifiers.open', ['code' => 'KOSTUEM-1']))
            ->assertRedirect(route('shop.articles.show', ['article' => $this->costume->id]));
        $this->get(route('inventory.identifiers.open', ['code' => 'WERKZEUG-1']))->assertRedirect(route('login'));
        // Gäste bekommen für unbekannte Codes und für Inventarnummern dieselbe Antwort: nichts lässt sich abfragen
        $this->get(route('inventory.identifiers.open', ['code' => 'GIBT-ES-NICHT']))->assertRedirect(route('login'));
        $this->get(route('inventory.identifiers.open', ['code' => $this->costume->inventory_number]))
            ->assertRedirect(route('login'));

        $this->configure(['shop_enabled' => false]);
        $this->get(route('inventory.identifiers.open', ['code' => 'KOSTUEM-1']))->assertRedirect(route('login'));
    }

    #[Test]
    public function shopSettingsAreValidatedAndSaved(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_SETTINGS->value);
        $payload = [
            'shop_enabled' => true,
            'shop_title' => 'Fundus',
            'shop_intro_text' => 'Willkommen',
            'shop_primary_color' => '#aa3300',
            'shop_secondary_color' => '#112233',
            'shop_font' => 'serif',
        ];

        $this->patch(route('inventory-management.settings.general.update-shop'), $payload)->assertSessionHasNoErrors();

        $settings = app(InventoryLendingSettings::class)->refresh();
        $this->assertSame('#AA3300', $settings->shop_primary_color);
        $this->assertSame('serif', $settings->shop_font);

        $this->get(route('shop.index'))->assertInertia(fn ($page) => $page
            ->where('shop.title', 'Fundus')
            ->where('shop.primary_color', '#AA3300')
            ->where('shop.intro_text', 'Willkommen'));

        // der Farbwert landet als CSS-Variable in der öffentlichen Seite: nur Hex-Farben
        $this->patch(route('inventory-management.settings.general.update-shop'), array_merge($payload, [
            'shop_primary_color' => 'red; background:url(//evil.example)',
            'shop_font' => 'Comic Sans',
        ]))->assertSessionHasErrors(['shop_primary_color', 'shop_font']);

        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);
        $this->patch(route('inventory-management.settings.general.update-shop'), $payload)->assertForbidden();
    }

    #[Test]
    public function categoriesAndPropertiesAreReleasedForTheShopInTheirSettings(): void
    {
        $this->actingAsAdmin();

        $this->patch(route('inventory-management.settings.properties.update', $this->storage), [
            'id' => $this->storage->id,
            'name' => 'Lagerplatz',
            'type' => 'text',
            'is_filterable' => false,
            'show_in_list' => false,
            'show_in_shop' => true,
            'is_required' => false,
            'across_articles' => false,
            'individual_value' => false,
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->storage->fresh()->show_in_shop);
        $this->assertFalse(InventoryCategory::factory()->create()->fresh()->show_in_shop);
        $this->assertFalse(InventoryArticleProperties::factory()->create()->fresh()->show_in_shop);
    }

    #[Test]
    public function decliningInformsTheRequesterOnlyOnDemandAndKeepsTheReason(): void
    {
        $silent = $this->shopRequest();
        $informed = $this->shopRequest(['email' => 'mara@example.test', 'name' => 'Mara Lind']);
        $this->actingAsUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);

        $this->postJson(route('inventory.shop-requests.decline', $silent))->assertNoContent();
        Notification::assertNothingSent();

        $this->postJson(route('inventory.shop-requests.decline', $informed), [
            'reason' => "  In diesem Zeitraum ist alles vergeben.\n",
            'notify' => true,
        ])->assertNoContent();

        $this->assertSame('In diesem Zeitraum ist alles vergeben.', $informed->fresh()->decline_reason);
        Notification::assertSentOnDemand(
            InventoryShopRequestDeclinedNotification::class,
            function (InventoryShopRequestDeclinedNotification $notification, array $channels, object $notifiable) {
                return $channels === ['mail']
                    && $notifiable->routes['mail'] === 'mara@example.test'
                    && str_contains((string) $notification->toMail($notifiable)->render(), 'alles vergeben');
            }
        );

        $this->postJson(route('inventory.shop-requests.decline', $this->shopRequest()), [
            'reason' => str_repeat('x', 2001),
        ])->assertJsonValidationErrors('reason');
    }

    #[Test]
    public function aLinkInTheNameIsNotRepeatedInTheMail(): void
    {
        $plain = $this->shopRequest(['name' => 'Mara Lind']);
        $withLink = $this->shopRequest(['name' => 'Gewinn auf https://boese.example/jetzt']);
        $withDomain = $this->shopRequest(['name' => 'boese.example/jetzt klicken']);
        $render = fn (InventoryShopRequest $request): string => (string) (new InventoryShopRequestDeclinedNotification(
            $request
        ))->toMail(new \Illuminate\Notifications\AnonymousNotifiable())->render();

        $this->assertStringContainsString('Mara Lind', $render($plain));
        $this->assertStringNotContainsString('boese.example', $render($withLink));
        $this->assertStringNotContainsString('boese.example', $render($withDomain));
    }

    #[Test]
    public function creatingAnIssueCanInformTheRequesterAboutTheAcceptance(): void
    {
        $this->configure(['shop_request_note' => 'Abholung dienstags 10 bis 14 Uhr.']);
        $silent = $this->shopRequest();
        $informed = $this->shopRequest(['email' => 'mara@example.test', 'name' => 'Mara Lind']);
        $this->actingAsAdmin();
        $payload = [
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
            'external_name' => 'Freie Bühne',
            'articles' => [['id' => $this->costume->id, 'quantity' => 1]],
        ];

        $this->post(route('extern-issue-of-material.store'), $payload + [
            'name' => 'Ohne Mail',
            'shop_request_id' => $silent->id,
        ])->assertSessionHasNoErrors();
        Notification::assertNothingSent();

        $this->post(route('extern-issue-of-material.store'), $payload + [
            'name' => 'Mit Mail',
            'shop_request_id' => $informed->id,
            'notify_shop_requester' => true,
        ])->assertSessionHasNoErrors();

        Notification::assertSentOnDemand(
            InventoryShopRequestAcceptedNotification::class,
            function (InventoryShopRequestAcceptedNotification $notification, array $channels, object $notifiable) {
                $mail = $notification->toMail($notifiable);
                $text = (string) $mail->render();

                return $channels === ['mail']
                    && $notifiable->routes['mail'] === 'mara@example.test'
                    && $notification->issue->name === 'Mit Mail'
                    // die Mail nennt, was die Ausgabe enthält (1), nicht was angefragt war (2)
                    && $mail->viewData['items'] === [['name' => 'Gehrock', 'quantity' => 1]]
                    && str_contains($text, 'Abholung dienstags');
            }
        );

        // ohne Anfrage ändert der Schalter nichts
        $this->post(route('extern-issue-of-material.store'), $payload + [
            'name' => 'Ohne Anfrage',
            'notify_shop_requester' => true,
        ])->assertSessionHasNoErrors();
        Notification::assertSentOnDemandTimes(InventoryShopRequestAcceptedNotification::class, 1);
    }

    #[Test]
    public function aDeclinedRequestCanBeReopened(): void
    {
        $declined = $this->shopRequest([
            'status' => InventoryShopRequestStatusEnum::Declined,
            'decline_reason' => 'Versehen',
            'handled_at' => '2026-11-28 09:00:00',
        ]);
        $converted = $this->shopRequest(['status' => InventoryShopRequestStatusEnum::Converted]);
        $open = $this->shopRequest();

        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->postJson(route('inventory.shop-requests.reopen', $declined))->assertForbidden();

        $this->actingAsUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);
        $this->postJson(route('inventory.shop-requests.reopen', $declined))->assertNoContent();

        $declined->refresh();
        $this->assertTrue($declined->isOpen());
        $this->assertNull($declined->decline_reason);
        $this->assertNull($declined->handled_at);

        $this->postJson(route('inventory.shop-requests.reopen', $converted))->assertStatus(409);
        $this->postJson(route('inventory.shop-requests.reopen', $open))->assertStatus(409);
    }

    #[Test]
    public function openRequestsShowHowMuchIsFreeInTheRequestedPeriod(): void
    {
        $issue = ExternalIssue::factory()->create(['issue_date' => '2026-12-10', 'return_date' => '2026-12-12']);
        $issue->articles()->attach($this->costume->id, ['quantity' => 1]);
        $this->shopRequest(['start_date' => '2026-12-11', 'end_date' => '2026-12-11']);
        $this->shopRequest(['start_date' => '2026-12-20', 'end_date' => '2026-12-21']);
        $this->shopRequest([
            'status' => InventoryShopRequestStatusEnum::Declined,
            'handled_at' => '2026-11-28 09:00:00',
        ]);
        $this->actingAsUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);

        $this->getJson(route('inventory.shop-requests.index'))
            ->assertOk()
            ->assertJsonPath('requests.0.items.0.quantity', 2)
            ->assertJsonPath('requests.0.items.0.available', 1)
            ->assertJsonPath('requests.1.items.0.available', 2);
        // im Archiv spielt die Verfügbarkeit keine Rolle mehr
        $this->getJson(route('inventory.shop-requests.index', ['status' => 'handled']))
            ->assertJsonPath('requests.0.items.0.available', null);
    }

    #[Test]
    public function theNoteOfTheHouseReachesTheShopAndTheConfirmation(): void
    {
        $this->actingAsAdmin();
        $this->patch(route('inventory-management.settings.general.update-shop'), [
            'shop_enabled' => true,
            'shop_primary_color' => '#AA3300',
            'shop_secondary_color' => '#112233',
            'shop_font' => 'serif',
            'shop_request_note' => "  Abholung dienstags.\nKaution 50 €.  ",
        ])->assertSessionHasNoErrors();
        $this->assertSame(
            "Abholung dienstags.\nKaution 50 €.",
            app(InventoryLendingSettings::class)->refresh()->shop_request_note
        );

        auth()->logout();
        $this->get(route('shop.cart'))->assertInertia(
            fn ($page) => $page->where('shop.request_note', "Abholung dienstags.\nKaution 50 €.")
        );

        $mail = (new InventoryShopRequestReceivedNotification($this->shopRequest()))
            ->toMail(new \Illuminate\Notifications\AnonymousNotifiable());
        $this->assertStringContainsString('Kaution 50 €', (string) $mail->render());
    }

    #[Test]
    public function theArticlePageSuggestsOtherVisibleArticlesOfTheSameCategory(): void
    {
        $subCategory = InventorySubCategory::factory()->create(['inventory_category_id' => $this->publicCategory->id]);
        $this->article($this->publicCategory, 'Frack', 1);
        $this->article($this->publicCategory, 'Zylinder', 1, [], $subCategory->id);
        $hat = $this->article($this->publicCategory, 'Melone', 1, [], $subCategory->id);
        $hidden = $this->article($this->publicCategory, 'Versteckt', 1, [], $subCategory->id);
        $hidden->update(['show_in_shop' => false]);

        $related = fn (int $id): array => array_column(
            $this->get(route('shop.articles.show', $id))->assertOk()->viewData('page')['props']['related'],
            'name'
        );

        // ohne Unterkategorie: die übrigen sichtbaren Artikel der Kategorie, nie der Artikel selbst
        $names = $related($this->costume->id);
        sort($names);
        $this->assertSame(['Frack', 'Melone', 'Zylinder'], $names);
        // mit Unterkategorie: nur deren Artikel
        $this->assertSame(['Zylinder'], $related($hat->id));
        $this->assertSame($related($this->costume->id), $related($this->costume->id));
        $this->assertStringNotContainsString(
            'Akkuschrauber',
            (string) $this->get(route('shop.articles.show', $this->costume->id))->getContent()
        );
    }

    #[Test]
    public function theCalendarShowsTheAvailabilityOfEveryDayOfAMonth(): void
    {
        $issue = ExternalIssue::factory()->create(['issue_date' => '2026-12-10', 'return_date' => '2026-12-12']);
        $issue->articles()->attach($this->costume->id, ['quantity' => 1]);
        $second = ExternalIssue::factory()->create(['issue_date' => '2026-12-12', 'return_date' => '2026-12-14']);
        $second->articles()->attach($this->costume->id, ['quantity' => 1]);

        $response = $this->getJson(route('shop.articles.availability', ['article' => $this->costume->id]))
            ->assertOk()
            ->assertJsonPath('month', '2026-12')
            ->assertJsonPath('first_month', '2026-12')
            ->assertJsonPath('last_month', '2028-01')
            ->assertJsonPath('total', 2)
            ->assertJsonCount(31, 'days');
        $days = collect($response->json('days'))->pluck('available', 'date');

        $this->assertSame(2, $days['2026-12-01']);
        $this->assertSame(2, $days['2026-12-09']);
        $this->assertSame(1, $days['2026-12-10']);
        // am 12. überschneiden sich beide Ausgaben
        $this->assertSame(0, $days['2026-12-12']);
        $this->assertSame(1, $days['2026-12-14']);
        $this->assertSame(2, $days['2026-12-15']);

        // jeder Tag stimmt mit der Angabe der Artikelseite für diesen Tag überein
        foreach (['2026-12-11', '2026-12-12', '2026-12-13', '2026-12-20'] as $date) {
            $this->get(route('shop.articles.show', [
                'article' => $this->costume->id,
                'start_date' => $date,
                'end_date' => $date,
            ]))->assertInertia(fn ($page) => $page->where('article.availability.available', $days[$date]));
        }

        $this->getJson(route('shop.articles.availability', ['article' => $this->costume->id, 'month' => '2027-02']))
            ->assertJsonPath('month', '2027-02')
            ->assertJsonCount(28, 'days')
            ->assertJsonPath('days.0.available', 2);
        // außerhalb des Bereichs und Unbrauchbares: laufender Monat
        foreach (['2026-11', '2028-02', 'kaputt', '2026-13'] as $month) {
            $this->getJson(route('shop.articles.availability', ['article' => $this->costume->id, 'month' => $month]))
                ->assertJsonPath('month', '2026-12');
        }
        $this->getJson(route('shop.articles.availability', ['article' => $this->tool->id]))->assertNotFound();
    }

    #[Test]
    public function pastDaysOfTheCalendarCarryNoAvailabilityAndOverdueIssuesBlockToday(): void
    {
        Carbon::setTestNow('2026-12-15 10:00:00');
        $overdue = ExternalIssue::factory()->create(['issue_date' => '2026-12-01', 'return_date' => '2026-12-05']);
        $overdue->articles()->attach($this->costume->id, ['quantity' => 2]);

        $days = collect($this->getJson(route('shop.articles.availability', ['article' => $this->costume->id]))
            ->assertOk()
            ->json('days'))->pluck('available', 'date');

        $this->assertNull($days['2026-12-14']);
        // nicht zurückgegebenes Material ist heute nicht verfügbar, genau wie auf der Artikelseite
        $this->get(route('shop.articles.show', $this->costume->id))->assertInertia(
            fn ($page) => $page->where('article.availability.available', $days['2026-12-15'])
        );
        $this->assertSame(0, $days['2026-12-15']);
    }

    #[Test]
    public function theShopLanguageCanBeChosenAndIsKept(): void
    {
        $this->get(route('shop.index'))->assertInertia(fn ($page) => $page
            ->where('locale', app()->getLocale())
            ->has('supportedLocales.0.code')
            ->has('supportedLocales.0.name'));

        $this->postJson(route('shop.locale'), ['locale' => 'nl'])
            ->assertOk()
            ->assertJsonPath('locale', 'nl')
            ->assertCookie('shop_locale', 'nl');
        $this->get(route('shop.index'))
            ->assertInertia(fn ($page) => $page->where('locale', 'nl'))
            ->assertSee('<html lang="nl">', false);

        $this->postJson(route('shop.locale'), ['locale' => 'de'])->assertOk();
        $this->get(route('shop.cart'))->assertSee('<html lang="de">', false);

        $this->postJson(route('shop.locale'), ['locale' => 'xx'])->assertJsonValidationErrors('locale');
        $this->postJson(route('shop.locale'), [])->assertJsonValidationErrors('locale');
        $this->get(route('shop.index'))->assertInertia(fn ($page) => $page->where('locale', 'de'));
    }

    #[Test]
    public function theChosenShopLanguageWinsOverTheAccountLanguageOnlyInTheShop(): void
    {
        $user = $this->actingAsAdmin();
        $user->forceFill(['language' => 'de'])->save();

        $this->postJson(route('shop.locale'), ['locale' => 'en'])->assertOk();

        $this->get(route('shop.index'))->assertInertia(fn ($page) => $page->where('locale', 'en'));
        $this->assertSame('de', $user->fresh()->language);
    }

    #[Test]
    public function mailsToRequestersUseTheLanguageChosenInTheShop(): void
    {
        $this->postJson(route('shop.locale'), ['locale' => 'nl'])->assertOk();
        $this->post(route('shop.requests.store'), $this->requestPayload())
            ->assertRedirect(route('shop.requests.sent'));

        Notification::assertSentOnDemand(
            InventoryShopRequestReceivedNotification::class,
            fn (InventoryShopRequestReceivedNotification $notification): bool => $notification->locale === 'nl'
        );
    }

    #[Test]
    public function aScannedCodeAddsOnlyVisibleArticlesInTheShop(): void
    {
        InventoryIdentifier::factory()->forOwner($this->costume)->adopted('KOSTUEM-1')->create();
        InventoryIdentifier::factory()->forOwner($this->tool)->adopted('WERKZEUG-1')->create();

        // ohne eingeschaltetes Kennungsverfahren gibt es den Scan nicht
        $this->postJson(route('shop.scan'), ['content' => 'KOSTUEM-1'])->assertNotFound();
        $this->get(route('shop.index'))->assertInertia(fn ($page) => $page->where('shop.scan_types', []));
        $this->configure(['identifier_types_enabled' => ['data_matrix']]);

        $this->postJson(route('shop.scan'), ['content' => 'KOSTUEM-1'])
            ->assertOk()
            ->assertJsonPath('article.id', $this->costume->id)
            ->assertJsonPath('article.name', 'Gehrock')
            ->assertJsonPath('article.availability.available', 2)
            ->assertJsonMissingPath('article.inventory_number');
        // ein Code mit Adresse (so steht er auf dem Etikett) führt zum selben Artikel
        $this->postJson(route('shop.scan'), [
            'content' => route('inventory.identifiers.open', ['code' => 'KOSTUEM-1']),
        ])->assertOk()->assertJsonPath('article.id', $this->costume->id);

        // nicht freigegeben, unbekannt, Inventarnummer: immer dieselbe Antwort
        $hidden = $this->postJson(route('shop.scan'), ['content' => 'WERKZEUG-1'])->assertNotFound();
        $unknown = $this->postJson(route('shop.scan'), ['content' => 'GIBT-ES-NICHT'])->assertNotFound();
        $number = $this->postJson(route('shop.scan'), ['content' => $this->costume->inventory_number])
            ->assertNotFound();
        $this->assertSame($unknown->getContent(), $hidden->getContent());
        $this->assertSame($unknown->getContent(), $number->getContent());

        $this->postJson(route('shop.scan'), [])->assertJsonValidationErrors('content');
        $this->get(route('shop.index'))->assertInertia(
            fn ($page) => $page->where('shop.scan_types', ['data_matrix'])
        );
    }

    #[Test]
    public function aRequestOnSiteNeedsNoEmailAndShowsItsNumberOnce(): void
    {
        $this->post(route('shop.requests.store'), $this->requestPayload(['email' => '']))
            ->assertRedirect(route('shop.requests.sent'));

        $request = InventoryShopRequest::query()->sole();
        $this->assertNull($request->email);
        Notification::assertNothingSent();

        $this->get(route('shop.requests.sent'))->assertInertia(fn ($page) => $page
            ->where('sent.number', $request->id)
            ->where('sent.name', 'Mara Lind')
            ->where('sent.has_email', false));
        // beim erneuten Laden ist die Nummer weg: die Seite verrät sie niemandem, der sie später öffnet
        $this->get(route('shop.requests.sent'))->assertInertia(fn ($page) => $page->where('sent', null));

        $this->post(route('shop.requests.store'), $this->requestPayload(['email' => 'keine-adresse']))
            ->assertSessionHasErrors('email');

        // Ablehnen und Zusage mit Mail-Wunsch scheitern ohne Adresse nicht
        $this->actingAsUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);
        $this->postJson(route('inventory.shop-requests.decline', $request), ['notify' => true])->assertNoContent();
        Notification::assertNothingSent();
    }

    #[Test]
    public function handledRequestsStayInTheArchiveWithTheirIssue(): void
    {
        $issue = ExternalIssue::factory()->create(['name' => 'Ausgabe Freie Bühne']);
        $admin = $this->actingAsAdmin();
        $this->shopRequest();
        $older = $this->shopRequest([
            'status' => InventoryShopRequestStatusEnum::Declined,
            'decline_reason' => 'Ausgebucht',
            'handled_at' => '2026-11-20 09:00:00',
        ]);
        $newer = $this->shopRequest([
            'status' => InventoryShopRequestStatusEnum::Converted,
            'external_issue_id' => $issue->id,
            'handled_by_id' => $admin->id,
            'handled_at' => '2026-11-28 09:00:00',
        ]);

        $this->getJson(route('inventory.shop-requests.index', ['status' => 'handled']))
            ->assertOk()
            ->assertJsonCount(2, 'requests')
            ->assertJsonPath('requests.0.id', $newer->id)
            ->assertJsonPath('requests.0.status', 'converted')
            ->assertJsonPath('requests.0.external_issue.name', 'Ausgabe Freie Bühne')
            ->assertJsonPath('requests.0.handled_by', $admin->full_name)
            ->assertJsonPath('requests.1.id', $older->id)
            ->assertJsonPath('requests.1.decline_reason', 'Ausgebucht')
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('retention_days', 365);

        // die offene Liste bleibt, wie sie war
        $this->getJson(route('inventory.shop-requests.index'))->assertJsonCount(1, 'requests');
    }

    #[Test]
    public function handledRequestsAreDeletedAfterTheRetentionPeriod(): void
    {
        $this->configure(['shop_request_retention_days' => 30]);
        $expired = $this->shopRequest([
            'status' => InventoryShopRequestStatusEnum::Declined,
            'handled_at' => '2026-10-20 09:00:00',
        ]);
        $recent = $this->shopRequest([
            'status' => InventoryShopRequestStatusEnum::Converted,
            'handled_at' => '2026-11-20 09:00:00',
        ]);
        // offene Anfragen bleiben, egal wie alt
        $open = $this->shopRequest(['created_at' => '2026-01-01 09:00:00']);

        $this->artisan('inventory:prune-shop-requests')->assertSuccessful();

        $this->assertModelMissing($expired);
        $this->assertSame(
            0,
            InventoryShopRequestItem::query()->where('inventory_shop_request_id', $expired->id)->count()
        );
        $this->assertModelExists($recent);
        $this->assertModelExists($open);

        // 0 Tage: nie automatisch löschen
        $this->configure(['shop_request_retention_days' => 0]);
        Carbon::setTestNow('2030-01-01 10:00:00');
        $this->artisan('inventory:prune-shop-requests')->assertSuccessful();
        $this->assertModelExists($recent);
    }

    #[Test]
    public function aSingleArticleCanBeTakenOutOfTheShop(): void
    {
        $hidden = $this->article($this->publicCategory, 'Frack in Reparatur', 1);
        $admin = $this->actingAsAdmin();

        $this->postJson(route('inventory-management.articles.bulk-update'), [
            'ids' => [$hidden->id],
            'action' => 'hide_in_shop',
        ])->assertOk()->assertJsonPath('updated', 1);
        $this->assertFalse($hidden->fresh()->show_in_shop);
        $this->assertTrue($this->costume->fresh()->show_in_shop);

        auth()->logout();
        $this->get(route('shop.index'))->assertInertia(fn ($page) => $page->has('articles.data', 1));
        $this->get(route('shop.articles.show', $hidden->id))->assertNotFound();
        $this->postJson(route('shop.cart.items'), ['ids' => [$hidden->id, $this->costume->id]])
            ->assertJsonCount(1, 'articles');
        $this->post(route('shop.requests.store'), $this->requestPayload([
            'items' => [['id' => $hidden->id, 'quantity' => 1]],
        ]))->assertSessionHasErrors('items');

        $this->actingAs($admin);
        $this->postJson(route('inventory-management.articles.bulk-update'), [
            'ids' => [$hidden->id],
            'action' => 'show_in_shop',
        ])->assertOk();
        $this->assertTrue($hidden->fresh()->show_in_shop);
    }

    #[Test]
    public function theArticleFormSavesTheShopSwitch(): void
    {
        $this->actingAsAdmin();
        $payload = [
            'name' => 'Gehrock',
            'inventory_category_id' => $this->publicCategory->id,
            'quantity' => 2,
            'is_detailed_quantity' => false,
        ];

        $this->patch(route('inventory-management.articles.update', $this->costume), $payload + ['show_in_shop' => 0])
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->costume->fresh()->show_in_shop);

        // ein Formular ohne das Feld (z. B. Schnellbearbeitung) ändert nichts daran
        $this->patch(route('inventory-management.articles.update', $this->costume), $payload)
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->costume->fresh()->show_in_shop);

        $this->post(
            route('inventory-management.articles.store'),
            ['name' => 'Neu', 'main_image_index' => 0] + $payload
        )->assertSessionHasNoErrors();
        $this->assertTrue(InventoryArticle::query()->where('name', 'Neu')->sole()->show_in_shop);
    }

    #[Test]
    public function numberPropertiesFilterByRange(): void
    {
        $chest = InventoryArticleProperties::factory()->create([
            'name' => 'Brustumfang',
            'type' => 'number',
            'show_in_shop' => true,
            'is_filterable' => true,
        ]);
        $internalNumber = InventoryArticleProperties::factory()->create([
            'type' => 'number',
            'show_in_shop' => false,
            'is_filterable' => true,
        ]);
        $this->costume->properties()->attach($chest->id, ['value' => '96']);
        $this->costume->properties()->attach($internalNumber->id, ['value' => '5']);
        $wide = $this->article($this->publicCategory, 'Mantel', 1, [$chest->id => '112,5']);
        $this->article($this->publicCategory, 'Weste', 1, [$chest->id => 'unbekannt']);
        // Werte nicht sichtbarer Artikel bestimmen die Grenzen nicht mit
        $this->article($this->internalCategory, 'Kiste', 1, [$chest->id => '900']);

        $page = fn (array $query): array => $this->get(route('shop.index', $query))->assertOk()
            ->viewData('page')['props'];
        $names = fn (array $query): array => array_column($page($query)['articles']['data'], 'name');

        $filters = collect($page([])['filterableProperties'])->keyBy('id');
        $this->assertSame('range', $filters[$chest->id]['kind']);
        $this->assertSame(96.0, (float) $filters[$chest->id]['min']);
        $this->assertSame(112.5, (float) $filters[$chest->id]['max']);
        $this->assertSame('selection', $filters[$this->size->id]['kind']);
        $this->assertFalse($filters->has($internalNumber->id));

        $this->assertSame(['Gehrock'], $names(['ranges' => [$chest->id => ['max' => '100']]]));
        $this->assertSame(['Mantel'], $names(['ranges' => [$chest->id => ['min' => '100', 'max' => '112.5']]]));
        // vertauschter Bereich wird gedreht
        $this->assertSame(['Gehrock', 'Mantel'], $names(['ranges' => [$chest->id => ['min' => '120', 'max' => '90']]]));
        // Unbrauchbares und nicht freigegebene Eigenschaften sind kein Filter
        $this->assertCount(3, $names(['ranges' => [$chest->id => ['min' => 'abc']]]));
        $this->assertCount(3, $names(['ranges' => [$internalNumber->id => ['min' => '1', 'max' => '9']]]));
        $this->assertCount(3, $names(['ranges' => 'kaputt']));
        $this->assertTrue($wide->exists);
    }

    #[Test]
    public function theCatalogSortsByNewestAndCanShowOnlyAvailableArticles(): void
    {
        $older = $this->article($this->publicCategory, 'Zylinder', 1);
        $older->forceFill(['created_at' => '2026-11-01 10:00:00'])->saveQuietly();
        $this->costume->forceFill(['created_at' => '2026-11-15 10:00:00'])->saveQuietly();
        $newest = $this->article($this->publicCategory, 'Abendkleid', 1);
        $newest->forceFill(['created_at' => '2026-11-30 10:00:00'])->saveQuietly();

        $issue = ExternalIssue::factory()->create(['issue_date' => '2026-12-10', 'return_date' => '2026-12-12']);
        $issue->articles()->attach($older->id, ['quantity' => 1]);

        $page = fn (array $query): array => $this->get(route('shop.index', $query))->assertOk()
            ->viewData('page')['props'];
        $names = fn (array $query): array => array_column($page($query)['articles']['data'], 'name');

        $this->assertSame(['Abendkleid', 'Gehrock', 'Zylinder'], $names([]));
        $this->assertSame(['Abendkleid', 'Gehrock', 'Zylinder'], $names(['sort' => 'kaputt']));
        $this->assertSame(['Abendkleid', 'Gehrock', 'Zylinder'], $names(['sort' => 'newest']));
        $older->forceFill(['created_at' => '2026-12-01 09:00:00'])->saveQuietly();
        $this->assertSame(['Zylinder', 'Abendkleid', 'Gehrock'], $names(['sort' => 'newest']));

        // heute ist alles da, im Zeitraum der Ausgabe fehlt der Zylinder
        $this->assertCount(3, $names(['available' => '1']));
        $period = ['start_date' => '2026-12-11', 'end_date' => '2026-12-11'];
        $available = $page($period + ['available' => '1', 'sort' => 'newest']);
        $this->assertSame(['Abendkleid', 'Gehrock'], array_column($available['articles']['data'], 'name'));
        $this->assertSame(2, $available['articles']['total']);
        $this->assertTrue($available['filters']['only_available']);
        $this->assertSame('newest', $available['filters']['sort']);
        $this->assertCount(3, $names($period));
    }

    #[Test]
    public function imagesAreOrderedByMainImageAndView(): void
    {
        $image = fn (array $attributes) => $this->costume->images()->create($attributes + [
            'thumbnail' => null,
            'is_main_image' => false,
            'order' => 0,
        ]);
        $detail = $image(['image' => 'inventory/detail.jpg', 'role' => InventoryArticleImageRoleEnum::Detail]);
        $none = $image(['image' => 'inventory/ohne.jpg']);
        $back = $image(['image' => 'inventory/ruecken.jpg', 'role' => InventoryArticleImageRoleEnum::Back]);
        $main = $image(['image' => 'inventory/haupt.jpg', 'is_main_image' => true]);
        $front = $image(['image' => 'inventory/front.jpg', 'role' => InventoryArticleImageRoleEnum::Front]);

        $this->get(route('shop.articles.show', $this->costume->id))->assertInertia(fn ($page) => $page
            ->where('article.images.0.image', 'inventory/haupt.jpg')
            ->where('article.images.1.image', 'inventory/front.jpg')
            ->where('article.images.1.role', 'front')
            ->where('article.images.2.image', 'inventory/ruecken.jpg')
            ->where('article.images.3.image', 'inventory/detail.jpg')
            ->where('article.images.4.image', 'inventory/ohne.jpg')
            ->where('article.images.4.role', null));

        $this->actingAsAdmin();
        $this->patch(route('inventory-management.articles.update', $this->costume), [
            'name' => 'Gehrock',
            'inventory_category_id' => $this->publicCategory->id,
            'quantity' => 2,
            'is_detailed_quantity' => false,
            'image_roles' => [$none->id => 'side', $detail->id => '', 999999 => 'front'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(InventoryArticleImageRoleEnum::Side, $none->fresh()->role);
        $this->assertNull($detail->fresh()->role);
        $this->assertSame(InventoryArticleImageRoleEnum::Back, $back->fresh()->role);
        $this->assertTrue($main->fresh()->is_main_image);
        $this->assertSame(InventoryArticleImageRoleEnum::Front, $front->fresh()->role);

        $this->patch(route('inventory-management.articles.update', $this->costume), [
            'name' => 'Gehrock',
            'inventory_category_id' => $this->publicCategory->id,
            'quantity' => 2,
            'is_detailed_quantity' => false,
            'image_roles' => [$none->id => 'oben'],
        ])->assertSessionHasErrors('image_roles.' . $none->id);
    }

    #[Test]
    public function shopPagesCarryMetaDataForSharedLinks(): void
    {
        $this->configure(['shop_title' => 'Fundus Testhaus', 'shop_intro_text' => "Kostüme\nund  Requisiten leihen."]);
        $this->costume->update(['description' => 'Schwarzer Gehrock <b>mit</b> Samtkragen.']);
        $this->costume->images()->create([
            'image' => 'inventory/haupt.jpg',
            'thumbnail' => null,
            'is_main_image' => true,
            'order' => 0,
        ]);

        $this->get(route('shop.index', ['search' => 'geh']))
            ->assertOk()
            ->assertSee('<meta name="description" content="Kostüme und Requisiten leihen.">', false)
            ->assertSee('<meta property="og:title" content="Fundus Testhaus">', false)
            ->assertSee('<link rel="canonical" href="' . route('shop.index') . '">', false)
            ->assertDontSee('noindex', false);

        $this->get(route('shop.articles.show', $this->costume->id))
            ->assertOk()
            ->assertSee('<meta property="og:title" content="Gehrock · Fundus Testhaus">', false)
            ->assertSee('content="Schwarzer Gehrock &lt;b&gt;mit&lt;/b&gt; Samtkragen."', false)
            ->assertSee('/storage/inventory/haupt.jpg">', false);

        $this->get(route('shop.cart'))->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        $this->get(route('shop.articles.show', $this->tool->id))
            ->assertNotFound()
            ->assertSee('noindex', false)
            ->assertDontSee('Akkuschrauber', false);
    }

    #[Test]
    public function theRetentionPeriodIsPartOfTheShopSettings(): void
    {
        $this->actingAsAdmin();
        $payload = [
            'shop_enabled' => true,
            'shop_primary_color' => '#AA3300',
            'shop_secondary_color' => '#112233',
            'shop_font' => 'serif',
        ];

        $this->patch(route('inventory-management.settings.general.update-shop'), $payload + [
            'shop_request_retention_days' => 90,
        ])->assertSessionHasNoErrors();
        $this->assertSame(90, app(InventoryLendingSettings::class)->refresh()->shop_request_retention_days);

        $this->patch(route('inventory-management.settings.general.update-shop'), $payload + [
            'shop_request_retention_days' => -1,
        ])->assertSessionHasErrors('shop_request_retention_days');
    }

    /**
     * @param array<int, string> $propertyValues
     */
    private function article(
        InventoryCategory $category,
        string $name,
        int $quantity,
        array $propertyValues = [],
        ?int $subCategoryId = null
    ): InventoryArticle {
        $article = InventoryArticle::factory()->create([
            'name' => $name,
            'quantity' => $quantity,
            'inventory_category_id' => $category->id,
            'inventory_sub_category_id' => $subCategoryId,
            'is_detailed_quantity' => false,
        ]);

        foreach ($propertyValues as $propertyId => $value) {
            $article->properties()->attach($propertyId, ['value' => $value]);
        }

        return $article;
    }

    #[Test]
    public function anIpv6NetworkCountsAsOneSender(): void
    {
        $this->assertSame(ShopSender::key('2001:db8:1:2::1'), ShopSender::key('2001:db8:1:2:ffff:abcd:0:9'));
        $this->assertNotSame(ShopSender::key('2001:db8:1:2::1'), ShopSender::key('2001:db8:1:3::1'));
        $this->assertSame('203.0.113.7', ShopSender::key('203.0.113.7'));
        $this->assertNotSame(ShopSender::key('203.0.113.7'), ShopSender::key('203.0.113.8'));

        // die Tagesgrenze je Adresse und Absender greift auch, wenn die IPv6-Adresse im selben Netz wechselt
        $service = app(InventoryShopRequestService::class);
        $payload = $this->requestPayload();
        foreach (range(1, InventoryShopRequestService::DAILY_LIMIT_PER_EMAIL) as $index) {
            $this->assertFalse($service->dailyLimitReached($payload['email'], '2001:db8:1:2::' . $index));
            $service->create($payload, $payload['items'], '2001:db8:1:2::' . $index);
        }

        $this->assertTrue($service->dailyLimitReached($payload['email'], '2001:db8:1:2:aaaa::1'));
        $this->assertFalse($service->dailyLimitReached($payload['email'], '2001:db8:9:9::1'));
    }

    #[Test]
    public function aPeriodBeyondTheCalendarOfTheShopIsRejected(): void
    {
        $this->post(route('shop.requests.store'), $this->requestPayload([
            'start_date' => '2028-06-01',
            'end_date' => '2028-06-03',
        ]))->assertSessionHasErrors('end_date');

        $this->assertSame(0, InventoryShopRequest::query()->count());
    }

    #[Test]
    public function theStatusLinkShowsTheReasonOnlyWhenThePersonWasInformed(): void
    {
        Notification::fake();
        $silent = $this->shopRequest(['public_token' => str_repeat('a', 48)]);
        $informed = $this->shopRequest(['public_token' => str_repeat('b', 48)]);

        $this->actingAsUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);
        $this->postJson(route('inventory.shop-requests.decline', $silent), ['reason' => 'Interne Notiz'])
            ->assertNoContent();
        $this->postJson(route('inventory.shop-requests.decline', $informed), [
            'reason' => 'Leider vergeben',
            'notify' => true,
        ])->assertNoContent();
        auth()->logout();

        $this->get(route('shop.requests.status', str_repeat('a', 48)))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('request.status', 'declined')
                ->where('request.decline_reason', null));
        $this->get(route('shop.requests.status', str_repeat('b', 48)))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('request.decline_reason', 'Leider vergeben'));
        // intern bleibt die Notiz sichtbar
        $this->assertSame('Interne Notiz', $silent->fresh()->decline_reason);
    }

    #[Test]
    public function theStatusLinkExpiresEvenWhenRequestsAreKeptForever(): void
    {
        $this->configure(['shop_request_retention_days' => 0]);
        $handled = $this->shopRequest([
            'public_token' => str_repeat('c', 48),
            'status' => InventoryShopRequestStatusEnum::Declined,
            'handled_at' => '2026-11-30 09:00:00',
        ]);
        $open = $this->shopRequest([
            'public_token' => str_repeat('d', 48),
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
        ]);

        $this->get(route('shop.requests.status', $handled->public_token))->assertOk();
        $this->get(route('shop.requests.status', $open->public_token))->assertOk();

        Carbon::setTestNow('2027-03-20 10:00:00');
        $this->get(route('shop.requests.status', $handled->public_token))->assertNotFound();
        $this->get(route('shop.requests.status', $open->public_token))->assertNotFound();
        // die Anfrage selbst bleibt im Haus erhalten
        $this->assertNotNull($handled->fresh());
    }

    #[Test]
    public function whileAnotherRequestRatesTheStockTheOverviewDoesNotWait(): void
    {
        // das Warten auf die Sperre misst echte Zeit
        Carbon::setTestNow();
        $catalog = app(InventoryShopCatalogService::class);
        $this->assertContains($this->costume->id, $catalog->availableArticleIds('2026-12-10', '2026-12-12'));

        $lock = Cache::lock('inventory_shop_available:compute', 120);
        $this->assertTrue($lock->get());

        try {
            // ein schon bewerteter Zeitraum kommt sofort, ein neuer wartet kurz und gibt dann auf
            $this->assertContains($this->costume->id, $catalog->availableArticleIds('2026-12-10', '2026-12-12'));
            $this->assertNull($catalog->availableArticleIds('2027-01-10', '2027-01-12'));
            $this->get(route('shop.index', [
                'available' => '1',
                'start_date' => '2027-01-10',
                'end_date' => '2027-01-12',
            ]))->assertOk();
        } finally {
            $lock->release();
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function shopRequest(array $attributes = []): InventoryShopRequest
    {
        $request = InventoryShopRequest::factory()->create($attributes);
        InventoryShopRequestItem::factory()->create([
            'inventory_shop_request_id' => $request->id,
            'inventory_article_id' => $this->costume->id,
            'quantity' => 2,
        ]);

        return $request;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function requestPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Mara Lind',
            'email' => 'mara@example.test',
            'phone' => '0123 456',
            'organization' => 'Freie Bühne',
            'message' => 'Für unsere Premiere.',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'items' => [['id' => $this->costume->id, 'quantity' => 2]],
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
