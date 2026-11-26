<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\ExternalIssue\Services\RentalCustomerService;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Notifications\RentalReturnReminderNotification;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Verleih-Ablauf vom Scan im Shop bis zur Rückgabe: Einzelstücke an den Positionen, Zustand bei der Rückgabe,
 * Verlängern, Tagesabschluss, Kund*innen im CRM, Erinnerungen und der Status-Link einer Anfrage.
 */
final class InventoryRentalWorkflowTest extends FeatureTestCase
{
    private InventoryCategory $category;
    private InventoryArticle $costume;
    private InventoryArticle $frock;
    private InventoryDetailedQuantityArticle $pieceA;
    private InventoryDetailedQuantityArticle $pieceB;
    private InventoryArticleStatus $ready;
    private InventoryArticleStatus $repair;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 10:00:00');

        $moduleSettings = app(ModuleSettings::class);
        $moduleSettings->inventory = true;
        $moduleSettings->crm = true;
        $moduleSettings->save();
        $this->configure([
            'rental_desk_enabled' => true,
            'rental_customer_reminders' => true,
            'pricing_enabled' => true,
            'shop_enabled' => true,
            'identifier_types_enabled' => ['data_matrix'],
        ]);

        $this->ready = $this->articleStatus('Einsatzbereit', true);
        $this->repair = $this->articleStatus('Reparatur');
        $this->category = InventoryCategory::factory()->create(['show_in_shop' => true]);

        // Artikel ohne Einzelstücke: 5 Stück einsatzbereit
        $this->costume = InventoryArticle::factory()->create([
            'name' => 'Gehrock',
            'quantity' => 5,
            'is_detailed_quantity' => false,
            'inventory_category_id' => $this->category->id,
        ]);
        $this->costume->statusValues()->attach([$this->ready->id => ['value' => 5]]);

        // Artikel mit zwei Einzelstücken
        $this->frock = InventoryArticle::factory()->create([
            'name' => 'Frack',
            'quantity' => 2,
            'is_detailed_quantity' => true,
            'inventory_category_id' => $this->category->id,
        ]);
        [$this->pieceA, $this->pieceB] = collect(['Frack A', 'Frack B'])->map(
            fn (string $name) => InventoryDetailedQuantityArticle::factory()->create([
                'inventory_article_id' => $this->frock->id,
                'inventory_article_status_id' => $this->ready->id,
                'name' => $name,
                'quantity' => 1,
            ])
        )->all();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function aScannedPieceTravelsFromTheShopIntoTheRental(): void
    {
        InventoryIdentifier::factory()->forOwner($this->pieceB)->adopted('FRACK-B')->create();
        $foreign = InventoryDetailedQuantityArticle::factory()->create();

        $this->postJson(route('shop.scan'), ['content' => 'FRACK-B'])
            ->assertOk()
            ->assertJsonPath('article.id', $this->frock->id)
            ->assertJsonPath('piece.id', $this->pieceB->id)
            ->assertJsonPath('piece.name', 'Frack B');

        $this->post(route('shop.requests.store'), [
            'name' => 'Mara Lind',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'items' => [
                // ein fremdes Stück wird übergangen, das eigene bleibt
                ['id' => $this->frock->id, 'quantity' => 1, 'pieces' => [$this->pieceB->id, $foreign->id]],
                ['id' => $this->costume->id, 'quantity' => 2],
            ],
        ])->assertRedirect(route('shop.requests.sent'));

        $request = InventoryShopRequest::query()->with('items')->sole();
        $frockItem = $request->items->firstWhere('inventory_article_id', $this->frock->id);
        $this->assertSame([$this->pieceB->id], $frockItem->detailed_article_ids);
        $this->assertNull($request->items->firstWhere('inventory_article_id', $this->costume->id)->detailed_article_ids);

        $this->actingAsAdmin();
        $listed = collect($this->getJson(route('inventory.shop-requests.index'))->json('requests.0.items'))
            ->firstWhere('article.id', $this->frock->id);
        $this->assertSame('Frack B', $listed['pieces'][0]['name']);

        $issue = $this->store([
            'shop_request_id' => $request->id,
            'articles' => [
                ['id' => $this->frock->id, 'quantity' => 1, 'detailed_article_ids' => [$this->pieceB->id, $foreign->id]],
                ['id' => $this->costume->id, 'quantity' => 2],
            ],
        ]);

        $pieces = $issue->load('articles')->article_pieces;
        $this->assertSame([$this->frock->id], array_keys($pieces));
        $this->assertSame('Frack B', $pieces[$this->frock->id][0]['name']);
        $this->assertCount(1, $pieces[$this->frock->id]);
    }

    #[Test]
    public function theReturnRecordsTheConditionOfPiecesAndArticles(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store([
            'articles' => [
                ['id' => $this->frock->id, 'quantity' => 1, 'detailed_article_ids' => [$this->pieceA->id]],
                ['id' => $this->costume->id, 'quantity' => 2],
            ],
        ]);

        $this->getJson(route('extern-issue-of-material.return-options', $issue))
            ->assertOk()
            ->assertJsonPath('default_status_id', $this->ready->id)
            ->assertJsonCount(2, 'statuses')
            ->assertJsonPath('positions.0.pieces.0.id', $this->pieceA->id)
            ->assertJsonPath('positions.1.quantity', 2);

        $this->post(route('extern-issue-of-material.return', $issue), [
            'return_remarks' => 'Naht offen',
            'conditions' => [
                ['article_id' => $this->frock->id, 'detailed_article_id' => $this->pieceA->id, 'status_id' => $this->repair->id],
                // ein Stück eines anderen Artikels lässt sich so nicht umstellen
                ['article_id' => $this->costume->id, 'detailed_article_id' => $this->pieceB->id, 'status_id' => $this->repair->id],
                ['article_id' => $this->costume->id, 'status_id' => $this->repair->id],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->repair->id, $this->pieceA->fresh()->inventory_article_status_id);
        $this->assertSame($this->ready->id, $this->pieceB->fresh()->inventory_article_status_id);
        // die zwei ausgegebenen Gehröcke wandern von "einsatzbereit" nach "Reparatur"
        $values = $this->costume->fresh()->statusValues->pluck('pivot.value', 'id');
        $this->assertSame(3, (int) $values[$this->ready->id]);
        $this->assertSame(2, (int) $values[$this->repair->id]);
        $this->assertSame(ExternalIssue::RETURN_STATUS_RETURNED, $issue->fresh()->return_status);

        // nicht einsatzbereit heißt: im Shop nicht verfügbar
        auth()->logout();
        $this->get(route('shop.articles.show', $this->frock->id))
            ->assertInertia(fn ($page) => $page->where('article.availability.available', 1));
        $this->get(route('shop.articles.show', $this->costume->id))
            ->assertInertia(fn ($page) => $page->where('article.availability.available', 3));
    }

    #[Test]
    public function aReturnWithoutConditionsWorksAsBefore(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store();

        $this->post(route('extern-issue-of-material.return', $issue), ['return_remarks' => 'Alles gut'])
            ->assertSessionHasNoErrors();
        $this->post(route('extern-issue-of-material.return', $issue), [
            'conditions' => [['article_id' => $this->costume->id, 'status_id' => 999999]],
        ])->assertSessionHasErrors('conditions.0.status_id');

        $this->assertSame(5, (int) $this->costume->fresh()->statusValues->firstWhere('id', $this->ready->id)->pivot->value);
    }

    #[Test]
    public function extendingARentalWarnsAboutBookingsInTheAddedPeriod(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store(['articles' => [['id' => $this->costume->id, 'quantity' => 3, 'unit_price' => 12]]]);
        $issue->update(['customer_reminder_sent_at' => now()]);
        // ab dem 16. braucht eine andere Ausleihe 3 der 5 Gehröcke
        $this->store([
            'name' => 'Nachfolger',
            'issue_date' => '2026-12-16',
            'return_date' => '2026-12-20',
            'articles' => [['id' => $this->costume->id, 'quantity' => 3, 'unit_price' => 12]],
        ]);

        // bis zum 15. ist alles frei
        $this->postJson(route('extern-issue-of-material.extend', $issue), ['return_date' => '2026-12-15'])
            ->assertOk()
            ->assertJsonPath('return_date', '2026-12-15');
        $this->assertNull($issue->fresh()->customer_reminder_sent_at);

        $this->postJson(route('extern-issue-of-material.extend', $issue), ['return_date' => '2026-12-18'])
            ->assertStatus(409)
            ->assertJsonPath('conflicts.0.name', 'Gehrock')
            ->assertJsonPath('conflicts.0.quantity', 3)
            ->assertJsonPath('conflicts.0.available', 2);
        $this->assertSame('2026-12-15', $issue->fresh()->return_date->toDateString());

        $this->postJson(route('extern-issue-of-material.extend', $issue), ['return_date' => '2026-12-18', 'force' => true])
            ->assertOk();
        $this->assertSame('2026-12-18', $issue->fresh()->return_date->toDateString());

        $this->postJson(route('extern-issue-of-material.extend', $issue), ['return_date' => '2026-12-01'])
            ->assertJsonValidationErrors('return_date');
        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->postJson(route('extern-issue-of-material.extend', $issue), ['return_date' => '2026-12-19'])
            ->assertForbidden();
    }

    #[Test]
    public function theDayCloseSumsPaidRentalsByMethod(): void
    {
        $this->actingAsAdmin();
        $cash = $this->store(['name' => 'Bar 1']);
        $cashTwo = $this->store(['name' => 'Bar 2', 'articles' => [['id' => $this->costume->id, 'quantity' => 2, 'unit_price' => 10]]]);
        $card = $this->store(['name' => 'Karte']);
        $this->store(['name' => 'Offen']);
        foreach ([[$cash, 'cash'], [$cashTwo, 'cash'], [$card, 'card']] as [$issue, $method]) {
            $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => true, 'payment_method' => $method]);
        }
        $card->update(['paid_at' => '2026-11-30 12:00:00']);

        $response = $this->getJson(route('extern-issue-of-material.payments', ['date' => '2026-12-01']))
            ->assertOk()
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('by_method.0.payment_method', 'cash')
            ->assertJsonPath('by_method.0.count', 2);
        $this->assertEqualsWithDelta(32.0, $response->json('total'), 0.001);

        $this->getJson(route('extern-issue-of-material.payments', ['date' => '2026-11-30']))
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.payment_method', 'card');
        // ohne oder mit unbrauchbarem Datum: heute
        $this->getJson(route('extern-issue-of-material.payments', ['date' => 'kaputt']))->assertJsonPath('date', '2026-12-01');

        $this->configure(['rental_desk_enabled' => false]);
        $this->getJson(route('extern-issue-of-material.payments'))->assertNotFound();
    }

    #[Test]
    public function borrowersBecomeFundusCustomersInTheCrm(): void
    {
        $this->actingAsAdmin();

        $issue = $this->store(['external_name' => 'Mara Lind', 'create_crm_contact' => true]);
        $contact = CrmContact::query()->where('display_name', 'Mara Lind')->sole();
        $this->assertSame($contact->id, $issue->crm_contact_id);
        $this->assertSame(RentalCustomerService::CUSTOMER_TYPE_SLUG, $contact->contactType->slug);

        // ein vorhandener Kontakt beliebigen Typs (z. B. Künstler*in) lässt sich wählen; es entsteht kein zweiter
        $artist = CrmContact::factory()->create(['display_name' => 'Jo Berg']);
        $second = $this->store(['name' => 'Für Jo', 'crm_contact_id' => $artist->id, 'create_crm_contact' => true]);
        $this->assertSame($artist->id, $second->crm_contact_id);
        $this->assertSame(1, CrmContactType::query()->where('slug', RentalCustomerService::CUSTOMER_TYPE_SLUG)->count());
        $this->assertSame(0, CrmContact::query()->where('display_name', 'Freie Bühne')->count());

        $second->update(['return_status' => ExternalIssue::RETURN_STATUS_RETURNED]);
        $this->store(['name' => 'Noch eine', 'crm_contact_id' => $artist->id]);
        $this->getJson(route('crm.contacts.rentals', $artist))
            ->assertOk()
            ->assertJsonCount(2, 'rentals')
            ->assertJsonPath('rentals.0.articles.0.name', 'Gehrock')
            ->assertJsonFragment(['name' => 'Für Jo', 'returned' => true])
            ->assertJsonFragment(['name' => 'Noch eine', 'returned' => false]);

        // ohne Haken und ohne Kontakt bleibt die Ausleihe unverknüpft
        $this->assertNull($this->store(['name' => 'Ohne'])->crm_contact_id);
    }

    #[Test]
    public function withoutTheCrmModuleOrTheDeskNoContactIsLinkedOrCreated(): void
    {
        $this->actingAsAdmin();
        $contact = CrmContact::factory()->create();
        $moduleSettings = app(ModuleSettings::class);
        $moduleSettings->crm = false;
        $moduleSettings->save();

        $issue = $this->store(['crm_contact_id' => $contact->id, 'create_crm_contact' => true]);
        $this->assertNull($issue->crm_contact_id);
        $this->assertSame(0, CrmContactType::query()->where('slug', RentalCustomerService::CUSTOMER_TYPE_SLUG)->count());
        $this->getJson(route('crm.contacts.rentals', $contact))->assertNotFound();
    }

    #[Test]
    public function borrowersAreRemindedOnceBeforeTheReturnAndOnceWhenOverdue(): void
    {
        $this->actingAsAdmin();
        $due = $this->store(['name' => 'Morgen', 'return_date' => '2026-12-11', 'external_email' => 'a@example.test', 'is_rental' => true]);
        $later = $this->store(['name' => 'Später', 'return_date' => '2026-12-20', 'external_email' => 'b@example.test', 'is_rental' => true]);
        $noMail = $this->store(['name' => 'Ohne Mail', 'return_date' => '2026-12-11', 'is_rental' => true]);
        $noRental = $this->store(['name' => 'Tausch', 'return_date' => '2026-12-11', 'external_email' => 'c@example.test']);

        Carbon::setTestNow('2026-12-10 08:30:00');
        $this->artisan('inventory:send-rental-customer-reminders')->assertSuccessful();
        $this->artisan('inventory:send-rental-customer-reminders')->assertSuccessful();

        Notification::assertSentOnDemandTimes(RentalReturnReminderNotification::class, 1);
        Notification::assertSentOnDemand(
            RentalReturnReminderNotification::class,
            fn (RentalReturnReminderNotification $notification, array $channels, object $notifiable): bool
                => $notifiable->routes['mail'] === 'a@example.test'
                && !$notification->overdue
                && str_contains((string) $notification->toMail($notifiable)->render(), 'Gehrock')
        );
        $this->assertNotNull($due->fresh()->customer_reminder_sent_at);
        $this->assertNull($later->fresh()->customer_reminder_sent_at);
        $this->assertNull($noMail->fresh()->customer_reminder_sent_at);
        $this->assertNull($noRental->fresh()->customer_reminder_sent_at);

        // nach Ablauf genau eine Mahnung
        Carbon::setTestNow('2026-12-13 08:30:00');
        $this->artisan('inventory:send-rental-customer-reminders')->assertSuccessful();
        $this->artisan('inventory:send-rental-customer-reminders')->assertSuccessful();
        Notification::assertSentOnDemandTimes(RentalReturnReminderNotification::class, 2);
        $this->assertNotNull($due->fresh()->customer_overdue_notice_sent_at);

        // abgeschaltet: nichts
        $this->configure(['rental_customer_reminders' => false]);
        Carbon::setTestNow('2026-12-19 08:30:00');
        $this->artisan('inventory:send-rental-customer-reminders')->assertSuccessful();
        Notification::assertSentOnDemandTimes(RentalReturnReminderNotification::class, 2);
    }

    #[Test]
    public function requestersSeeTheStatusOfTheirRequestViaTheirLink(): void
    {
        $this->post(route('shop.requests.store'), [
            'name' => 'Mara Lind',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'items' => [['id' => $this->costume->id, 'quantity' => 2]],
        ]);
        $request = InventoryShopRequest::query()->sole();
        $this->assertSame(48, strlen($request->public_token));
        $url = route('shop.requests.status', ['token' => $request->public_token]);

        $this->get(route('shop.requests.sent'))->assertInertia(fn ($page) => $page->where('sent.status_url', $url));
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page
            ->component('Shop/RequestStatus')
            ->where('request.number', $request->id)
            ->where('request.status', 'open')
            ->where('request.items.0.name', 'Gehrock')
            ->where('request.items.0.quantity', 2)
            ->where('request.rental', null)
            ->missing('request.email'));

        $this->actingAsAdmin();
        $this->store(['shop_request_id' => $request->id, 'issue_date' => '2026-12-10', 'return_date' => '2026-12-14']);
        auth()->logout();
        $this->get($url)->assertInertia(fn ($page) => $page
            ->where('request.status', 'converted')
            ->where('request.rental.return_date', '2026-12-14')
            ->where('request.rental.returned', false));

        $this->get(route('shop.requests.status', ['token' => str_repeat('x', 48)]))->assertNotFound();
        $this->get('/shop/requests/status/kurz')->assertNotFound();
    }

    #[Test]
    public function aPropertyCanBeOfferedAsQuickFilterInTheShop(): void
    {
        $size = InventoryArticleProperties::factory()->create([
            'name' => 'Größe',
            'type' => 'selection',
            'select_values' => ['S', 'M'],
            'show_in_shop' => true,
            'is_filterable' => true,
        ]);
        $this->actingAsAdmin();

        $this->patch(route('inventory-management.settings.properties.update', $size), [
            'id' => $size->id,
            'name' => 'Größe',
            'type' => 'selection',
            'select_values' => ['S', 'M'],
            'is_filterable' => true,
            'show_in_list' => false,
            'show_in_shop' => true,
            'shop_quick_filter' => true,
            'is_required' => false,
            'across_articles' => false,
            'individual_value' => false,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($size->fresh()->shop_quick_filter);

        auth()->logout();
        $this->get(route('shop.index'))->assertInertia(fn ($page) => $page
            ->where('filterableProperties.0.name', 'Größe')
            ->where('filterableProperties.0.quick', true));
    }

    #[Test]
    public function theAvailableOnlyListFollowsNewRentalsImmediately(): void
    {
        $names = fn (): array => array_column(
            $this->get(route('shop.index', ['available' => '1', 'start_date' => '2026-12-10', 'end_date' => '2026-12-12']))
                ->assertOk()->viewData('page')['props']['articles']['data'],
            'name'
        );

        $this->assertSame(['Frack', 'Gehrock'], $names());

        // alle fünf Gehröcke gehen raus: beim nächsten Aufruf fehlt der Artikel, ohne Wartezeit
        $admin = $this->actingAsAdmin();
        Carbon::setTestNow('2026-12-01 10:00:05');
        $this->store(['articles' => [['id' => $this->costume->id, 'quantity' => 5, 'unit_price' => 12]]]);
        auth()->logout();

        $this->assertSame(['Frack'], $names());
        $this->assertNotNull($admin);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function store(array $overrides = []): ExternalIssue
    {
        $payload = array_merge([
            'name' => 'Ausleihe',
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
            'external_name' => 'Freie Bühne',
            'articles' => [['id' => $this->costume->id, 'quantity' => 1, 'unit_price' => 12]],
        ], $overrides);

        $this->post(route('extern-issue-of-material.store'), $payload)->assertSessionHasNoErrors();

        return ExternalIssue::query()->where('name', $payload['name'])->latest('id')->firstOrFail();
    }

    private function articleStatus(string $name, bool $default = false): InventoryArticleStatus
    {
        $status = InventoryArticleStatus::factory()->create(['name' => $name]);
        $status->default = $default;
        $status->save();

        return $status;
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
