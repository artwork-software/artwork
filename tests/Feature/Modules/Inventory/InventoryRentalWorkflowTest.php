<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;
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
            // nach außen heißt das Stück nach Artikel und laufender Nummer, nicht nach seinem internen Namen
            ->assertJsonPath('piece.name', 'Frack #' . $this->pieceB->detail_number);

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
        // erinnert wird nur, wer die Sachen abgeholt hat
        foreach ([$due, $later, $noMail] as $rental) {
            $this->postJson(route('extern-issue-of-material.hand-over', $rental), ['handed_over' => true])->assertOk();
        }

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

    #[Test]
    public function freePositionsAreAddedToTheRentalPriceWithoutDiscount(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store([
            'discount' => ['name' => 'Stammkundschaft', 'type' => 'percent', 'value' => 50],
            'charges' => [
                ['name' => 'Reinigung', 'amount' => 15],
                ['name' => 'Verspätung', 'amount' => '7.50'],
            ],
            'charges_present' => 1,
        ]);

        // 12 € Leihpreis, davon 50 % Rabatt, plus 22,50 € freie Positionen ohne Rabatt
        $pricing = $issue->load(['articles', 'charges'])->pricing;
        $this->assertEqualsWithDelta(6.0, $pricing['subtotal'] - $pricing['discount'], 0.001);
        $this->assertEqualsWithDelta(22.5, $pricing['charges_total'], 0.001);
        $this->assertEqualsWithDelta(28.5, $pricing['total'], 0.001);
        $this->assertSame(['Reinigung', 'Verspätung'], array_column($pricing['charges'], 'name'));

        $html = view('pdf.external_issue_statement', [
            'issue' => $issue,
            'note' => '',
            'sender' => ['name' => 'Fundus', 'street' => '', 'zip_code' => '', 'city' => '', 'email' => ''],
        ])->render();
        $this->assertStringContainsString('Reinigung', $html);
        $this->assertStringContainsString('28,50', $html);

        $update = fn (array $data) => $this->post(route('extern-issue-of-material.update', $issue), array_merge([
            '_method' => 'PATCH',
            'name' => 'Ausleihe',
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
            'external_name' => 'Freie Bühne',
            'articles' => [['id' => $this->costume->id, 'quantity' => 1, 'unit_price' => 12]],
        ], $data));

        // ein Formular, das die Positionen nicht kennt, lässt sie stehen
        $update([])->assertSessionHasNoErrors();
        $this->assertSame(2, $issue->charges()->count());
        // das Formular kennt sie und schickt keine mehr: sie sind weg
        $update(['charges_present' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $issue->charges()->count());

        $update(['charges' => [['name' => '', 'amount' => 5]]])->assertSessionHasErrors('charges.0.name');
        $update(['charges' => [['name' => 'Gebühr', 'amount' => 0]]])->assertSessionHasErrors('charges.0.amount');
    }

    #[Test]
    public function aRentalWithOnlyFreePositionsStillHasAPrice(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store([
            'articles' => [['id' => $this->costume->id, 'quantity' => 1]],
            'charges' => [['name' => 'Pauschale', 'amount' => 40]],
        ]);

        $this->assertEqualsWithDelta(40.0, $issue->load(['articles', 'charges'])->pricing['total'], 0.001);
        $this->get(route('extern-issue-of-material.statement', $issue))->assertOk();
    }

    #[Test]
    public function theBorrowerCanSignOnTheScreen(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();
        $issue = $this->store(['is_rental' => true]);
        // kleinstes gültiges PNG (1 x 1 Pixel)
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

        $this->postJson(route('extern-issue-of-material.signature', $issue), ['signature' => $png])
            ->assertJsonValidationErrors('signed_name');
        $this->postJson(route('extern-issue-of-material.signature', $issue), [
            'signed_name' => 'Mara Lind',
            'signature' => 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=',
        ])->assertJsonValidationErrors('signature');
        // als PNG ausgegeben, aber keines
        $this->postJson(route('extern-issue-of-material.signature', $issue), [
            'signed_name' => 'Mara Lind',
            'signature' => 'data:image/png;base64,' . base64_encode('<?php echo 1;'),
        ])->assertStatus(422);

        $this->postJson(route('extern-issue-of-material.signature', $issue), [
            'signed_name' => 'Mara Lind',
            'signature' => $png,
        ])->assertOk();

        $issue->refresh();
        $this->assertSame('Mara Lind', $issue->signed_name);
        $this->assertNotNull($issue->signed_at);
        Storage::disk('local')->assertExists($issue->signature_path);
        $firstPath = $issue->signature_path;
        // der Dateipfad geht nicht in die Antworten der Oberfläche
        $this->assertArrayNotHasKey('signature_path', $issue->toArray());

        // der Leihschein trägt die Unterschrift
        $this->get(route('extern-issue-of-material.print', ['externalIssue' => $issue->id, 'preview' => 1]))->assertOk();

        // neu unterschreiben ersetzt die Datei, entfernen löscht sie
        $this->postJson(route('extern-issue-of-material.signature', $issue), ['signed_name' => 'M. Lind', 'signature' => $png])
            ->assertOk();
        Storage::disk('local')->assertMissing($firstPath);
        $this->deleteJson(route('extern-issue-of-material.signature.destroy', $issue))->assertNoContent();
        $this->assertNull($issue->fresh()->signed_at);
        Storage::disk('local')->assertDirectoryEmpty('external_material_issues/signatures');

        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->postJson(route('extern-issue-of-material.signature', $issue), ['signed_name' => 'X', 'signature' => $png])
            ->assertForbidden();
    }

    #[Test]
    public function contactDetailsTravelBetweenTheRentalAndTheCrm(): void
    {
        $email = CrmProperty::factory()->create(['name' => 'E-Mail']);
        $phone = CrmProperty::factory()->create(['name' => 'Telefon']);
        $address = CrmProperty::factory()->create(['name' => 'Adresse']);
        $this->configure([
            'rental_crm_email_property_id' => $email->id,
            'rental_crm_phone_property_id' => $phone->id,
            'rental_crm_address_property_id' => $address->id,
        ]);
        $this->actingAsAdmin();

        // neue*r Funduskund*in: E-Mail, Telefon und Adresse des Verleihs landen in den gewählten CRM-Feldern
        $issue = $this->store([
            'external_name' => 'Mara Lind',
            'external_email' => 'mara@example.test',
            'external_phone' => '0123 456',
            'external_address' => 'Hafenweg 3, 20457 Hamburg',
            'create_crm_contact' => true,
        ]);
        $contact = CrmContact::query()->findOrFail($issue->crm_contact_id);

        // beim Verknüpfen kommen sie samt Name von dort zurück
        $this->getJson(route('extern-issue-of-material.customer-contact', $contact))
            ->assertOk()
            ->assertExactJson([
                'name' => 'Mara Lind',
                'email' => 'mara@example.test',
                'phone' => '0123 456',
                'address' => 'Hafenweg 3, 20457 Hamburg',
                'overdue_rentals' => 0,
            ]);

        // ohne gewählte Felder gibt es nur den Namen; ein gelöschtes Feld gilt als nicht gewählt
        $phone->delete();
        $this->configure(['rental_crm_email_property_id' => null, 'rental_crm_address_property_id' => null]);
        $this->getJson(route('extern-issue-of-material.customer-contact', $contact))
            ->assertExactJson(['name' => 'Mara Lind', 'email' => null, 'phone' => null, 'address' => null, 'overdue_rentals' => 0]);

        $this->patch(route('inventory-management.settings.general.update-rental'), [
            'rental_desk_enabled' => true,
            'rental_crm_address_property_id' => $address->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($address->id, app(InventoryLendingSettings::class)->rental_crm_address_property_id);

        $this->patch(route('inventory-management.settings.general.update-rental'), [
            'rental_desk_enabled' => true,
            'rental_crm_email_property_id' => $email->id,
            'rental_crm_phone_property_id' => 999999,
        ])->assertSessionHasErrors('rental_crm_phone_property_id');
    }

    #[Test]
    public function newArticlesGetACodeAutomaticallyWhenSwitchedOn(): void
    {
        $this->actingAsAdmin();
        $payload = fn (string $name): array => [
            'name' => $name,
            'inventory_category_id' => $this->category->id,
            'quantity' => 1,
            'is_detailed_quantity' => false,
            'main_image_index' => 0,
        ];

        $this->post(route('inventory-management.articles.store'), $payload('Ohne Automatik'))->assertSessionHasNoErrors();
        $this->assertSame(0, InventoryArticle::query()->where('name', 'Ohne Automatik')->sole()->identifiers()->count());

        $this->configure(['identifier_auto_generate' => true]);
        $this->post(route('inventory-management.articles.store'), $payload('Mit Automatik'))->assertSessionHasNoErrors();
        $this->assertSame(1, InventoryArticle::query()->where('name', 'Mit Automatik')->sole()->identifiers()->count());

        // ohne eingeschaltetes Verfahren entsteht trotz Schalter nichts
        $this->configure(['identifier_types_enabled' => []]);
        $this->post(route('inventory-management.articles.store'), $payload('Kein Verfahren'))->assertSessionHasNoErrors();
        $this->assertSame(0, InventoryArticle::query()->where('name', 'Kein Verfahren')->sole()->identifiers()->count());
    }

    #[Test]
    public function aRepeatedReturnDoesNotMoveStockASecondTimeAndForeignPiecesStayUntouched(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store([
            'articles' => [
                ['id' => $this->frock->id, 'quantity' => 1, 'detailed_article_ids' => [$this->pieceA->id]],
                ['id' => $this->costume->id, 'quantity' => 2],
            ],
        ]);
        $conditions = [
            // doppelt genannt: zählt einmal
            ['article_id' => $this->costume->id, 'status_id' => $this->repair->id],
            ['article_id' => $this->costume->id, 'status_id' => $this->repair->id],
            // Stück B gehört zum Artikel, hängt aber nicht an dieser Ausleihe
            ['article_id' => $this->frock->id, 'detailed_article_id' => $this->pieceB->id, 'status_id' => $this->repair->id],
        ];

        $this->post(route('extern-issue-of-material.return', $issue), ['conditions' => $conditions])
            ->assertSessionHasNoErrors();
        // die Rückgabe noch einmal bestätigen (z. B. über die Benachrichtigung): nichts wird erneut umgebucht
        $this->post(route('extern-issue-of-material.return', $issue), ['conditions' => $conditions])
            ->assertSessionHasNoErrors();

        $values = $this->costume->fresh()->statusValues->pluck('pivot.value', 'id');
        $this->assertSame(3, (int) $values[$this->ready->id]);
        $this->assertSame(2, (int) $values[$this->repair->id]);
        $this->assertSame($this->ready->id, $this->pieceB->fresh()->inventory_article_status_id);
    }

    #[Test]
    public function aWithdrawnAndRepeatedReturnDoesNotMoveStockASecondTime(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store(['articles' => [['id' => $this->costume->id, 'quantity' => 2]]]);
        $conditions = [['article_id' => $this->costume->id, 'status_id' => $this->repair->id]];
        $before = $this->costume->fresh()->statusValues->pluck('pivot.value', 'id');

        $this->post(route('extern-issue-of-material.return', $issue), ['conditions' => $conditions])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($issue->fresh()->return_conditions_applied_at);
        // Rückgabe zurücknehmen und erneut bestätigen: der Zustand ist schon gebucht
        $this->post(route('extern-issue-of-material.return-decline', $issue))->assertSessionHasNoErrors();
        $this->post(route('extern-issue-of-material.return', $issue), ['conditions' => $conditions])
            ->assertSessionHasNoErrors();

        $values = $this->costume->fresh()->statusValues->pluck('pivot.value', 'id');
        $this->assertSame((int) $before[$this->ready->id] - 2, (int) $values[$this->ready->id]);
        $this->assertSame((int) ($before[$this->repair->id] ?? 0) + 2, (int) $values[$this->repair->id]);
        $this->assertSame(ExternalIssue::RETURN_STATUS_RETURNED, $issue->fresh()->return_status);
    }

    #[Test]
    public function withoutTheDeskTheReturnDialogOffersNoStatusAndChangesNoStock(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store(['articles' => [['id' => $this->costume->id, 'quantity' => 2]]]);
        $this->configure(['rental_desk_enabled' => false]);

        $this->getJson(route('extern-issue-of-material.return-options', $issue))
            ->assertOk()
            ->assertJsonCount(0, 'positions')
            ->assertJsonCount(0, 'statuses');
        $this->post(route('extern-issue-of-material.return', $issue), [
            'conditions' => [['article_id' => $this->costume->id, 'status_id' => $this->repair->id]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(5, (int) $this->costume->fresh()->statusValues->firstWhere('id', $this->ready->id)->pivot->value);
        $this->getJson(route('extern-issue-of-material.lent-overview'))->assertNotFound();
    }

    #[Test]
    public function onlyTheDispositionCanTurnAShopRequestIntoARental(): void
    {
        $this->actingAsAdmin();
        $request = InventoryShopRequest::factory()->create(['email' => 'mara@example.test']);
        $request->items()->create(['inventory_article_id' => $this->costume->id, 'quantity' => 1]);

        // eine Person ohne das Recht der Materialdisposition (etwa mit Schreibrecht in einem Projekt): der Weg
        // über das Speichern einer Ausgabe darf die Anfrage nicht erledigen
        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);

        app(\Artwork\Modules\ExternalIssue\Services\ExternalIssueService::class)->store([
            'name' => 'Fremd',
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
            'external_name' => 'Freie Bühne',
            'shop_request_id' => $request->id,
            'notify_shop_requester' => true,
        ]);

        $this->assertTrue($request->fresh()->isOpen());
        $this->assertFalse(ExternalIssue::query()->where('name', 'Fremd')->sole()->is_rental);
        Notification::assertNothingSent();
    }

    #[Test]
    public function crmDataNeedsTheCrmRightEvenWithInventoryRights(): void
    {
        $contact = CrmContact::factory()->create(['display_name' => 'Jo Berg']);
        // darf disponieren, hat aber kein Recht auf das CRM
        $this->actingAsUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);

        $this->getJson(route('extern-issue-of-material.customer-contact', $contact))->assertForbidden();
        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertInertia(fn ($page) => $page->where('inventoryRentalCrm', false));

        $issue = $this->store(['crm_contact_id' => $contact->id, 'create_crm_contact' => true, 'external_name' => 'Neu Kundin']);
        $this->assertNull($issue->crm_contact_id);
        $this->assertSame(0, CrmContact::query()->where('display_name', 'Neu Kundin')->count());
    }

    #[Test]
    public function thePaidAmountIsFrozenForTheDayClose(): void
    {
        $this->configure(['price_mode' => 'per_day']);
        $this->actingAsAdmin();
        // 3 Tage zu 12 € = 36 €
        $issue = $this->store(['price_mode' => 'per_day']);
        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => true, 'payment_method' => 'cash'])
            ->assertOk()
            ->assertJsonPath('paid_amount', 36);

        // die Ausleihe kommt früher zurück und wird günstiger: der bezahlte Betrag des Tages bleibt
        $issue->update(['return_date' => '2026-12-10']);
        $this->assertEqualsWithDelta(12.0, $issue->fresh()->load('articles')->pricing['total'], 0.001);
        $this->getJson(route('extern-issue-of-material.payments', ['date' => '2026-12-01']))
            ->assertJsonPath('rows.0.total', 36)
            ->assertJsonPath('total', 36);

        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => false])->assertOk();
        $this->assertNull($issue->fresh()->paid_amount);
    }

    #[Test]
    public function aNewReturnDateRearmsAllRemindersOnBothWays(): void
    {
        $this->actingAsAdmin();
        $flags = [
            'customer_reminder_sent_at' => now(),
            'customer_overdue_notice_sent_at' => now(),
            'return_notification_sent_at' => now(),
        ];
        $extended = $this->store(['name' => 'Verschoben']);
        $extended->forceFill($flags)->save();
        $edited = $this->store(['name' => 'Bearbeitet']);
        $edited->forceFill($flags)->save();

        $this->postJson(route('extern-issue-of-material.extend', $extended), ['return_date' => '2026-12-14'])->assertOk();
        $this->post(route('extern-issue-of-material.update', $edited), [
            '_method' => 'PATCH',
            'name' => 'Bearbeitet',
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-14',
            'external_name' => 'Freie Bühne',
            'articles' => [['id' => $this->costume->id, 'quantity' => 1, 'unit_price' => 12]],
        ])->assertSessionHasNoErrors();

        foreach ([$extended->fresh(), $edited->fresh()] as $issue) {
            $this->assertSame('2026-12-14', $issue->return_date->toDateString());
            $this->assertNull($issue->customer_reminder_sent_at);
            $this->assertNull($issue->customer_overdue_notice_sent_at);
            $this->assertNull($issue->return_notification_sent_at);
        }
    }

    #[Test]
    public function longOverdueRentalsGetNoNoticeWhenRemindersAreSwitchedOn(): void
    {
        $this->actingAsAdmin();
        $old = $this->store(['name' => 'Alt', 'issue_date' => '2026-12-02', 'return_date' => '2026-12-03', 'external_email' => 'a@example.test', 'is_rental' => true]);

        Carbon::setTestNow('2027-02-01 08:30:00');
        $this->artisan('inventory:send-rental-customer-reminders')->assertSuccessful();

        Notification::assertNothingSent();
        $this->assertNull($old->fresh()->customer_overdue_notice_sent_at);
    }

    #[Test]
    public function theSignatureFileIsDeletedWithTheRental(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();
        $issue = $this->store(['is_rental' => true]);
        $this->postJson(route('extern-issue-of-material.signature', $issue), [
            'signed_name' => 'Mara Lind',
            'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
        ])->assertOk();
        $path = $issue->fresh()->signature_path;
        Storage::disk('local')->assertExists($path);

        $this->delete(route('extern-issue-of-material.destroy', $issue))->assertSessionHasNoErrors();

        Storage::disk('local')->assertMissing($path);
    }

    #[Test]
    public function savingAndExtendingARentalDoNotQueryPerPosition(): void
    {
        $this->actingAsAdmin();
        $others = InventoryArticle::factory()->count(4)->create([
            'quantity' => 3,
            'is_detailed_quantity' => false,
            'inventory_category_id' => $this->category->id,
        ]);
        $positions = $others->map(fn (InventoryArticle $article): array => [
            'id' => $article->id, 'quantity' => 1, 'unit_price' => 5,
        ])->all();
        $issue = $this->store(['articles' => $positions]);

        $perTable = [];
        DB::listen(function ($query) use (&$perTable): void {
            foreach (['inventory_property_values', 'internal_issues', 'external_issues'] as $table) {
                if (str_starts_with($query->sql, 'select') && str_contains($query->sql, $table)) {
                    $perTable[$table] = ($perTable[$table] ?? 0) + 1;
                }
            }
        });

        // ein später Engpass bei einem der Artikel: die Prüfung findet ihn weiter
        $this->postJson(route('extern-issue-of-material.extend', $issue), ['return_date' => '2026-12-14'])
            ->assertOk();
        // die Ausgaben des zusätzlichen Zeitraums kommen für alle Positionen gemeinsam
        $this->assertLessThanOrEqual(2, $perTable['internal_issues'] ?? 0);

        $blocker = $this->store([
            'name' => 'Blockiert',
            'issue_date' => '2026-12-16',
            'return_date' => '2026-12-18',
            'articles' => [['id' => $others[0]->id, 'quantity' => 3, 'unit_price' => 5]],
        ]);
        $this->postJson(route('extern-issue-of-material.extend', $issue), ['return_date' => '2026-12-17'])
            ->assertStatus(409)
            ->assertJsonCount(1, 'conflicts')
            ->assertJsonPath('conflicts.0.article_id', $others[0]->id)
            ->assertJsonPath('conflicts.0.available', 0);
        $this->assertNotNull($blocker);
    }

    #[Test]
    public function stepsAtTheCashDeskAppearInTheIssueLog(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();
        $issue = $this->store(['is_rental' => true]);
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $events = fn (): array => Activity::query()
            ->where('log_name', 'material_issue')
            ->where('subject_id', $issue->id)
            ->orderBy('id')
            ->pluck('event')
            ->all();

        // ein Vermerk, den es nicht gab, lässt sich nicht zurücknehmen: kein Eintrag
        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => false])->assertOk();
        $this->deleteJson(route('extern-issue-of-material.signature.destroy', $issue))->assertNoContent();
        $this->assertSame(['created'], $events());

        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => true, 'payment_method' => 'card'])
            ->assertOk();
        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => false])->assertOk();
        $this->postJson(route('extern-issue-of-material.signature', $issue), ['signed_name' => 'Mara Lind', 'signature' => $png])
            ->assertOk();
        $this->deleteJson(route('extern-issue-of-material.signature.destroy', $issue))->assertNoContent();
        $this->postJson(route('extern-issue-of-material.extend', $issue), ['return_date' => '2026-12-15'])->assertOk();

        $this->assertSame(
            ['created', 'paid', 'payment_removed', 'signed', 'signature_removed', 'updated'],
            $events()
        );

        $logs = collect($this->getJson(route('material-issue-log.index', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]))->assertOk()->json('logs.data'))->keyBy('event');

        $this->assertSame('External issue marked as paid', $logs['paid']['properties']['translation_key']);
        $this->assertSame('card', $logs['paid']['properties']['attributes']['payment_method']);
        $this->assertEqualsWithDelta(12.0, $logs['paid']['properties']['attributes']['paid_amount'], 0.001);
        $this->assertNull($logs['paid']['properties']['old']['payment_method']);
        $this->assertSame('card', $logs['payment_removed']['properties']['old']['payment_method']);
        $this->assertSame('Mara Lind', $logs['signed']['properties']['attributes']['signed_name']);
        $this->assertSame('Mara Lind', $logs['signature_removed']['properties']['old']['signed_name']);
        // das Verschieben läuft über das Bearbeiten und nennt altes und neues Rückgabedatum
        $this->assertSame('12.12.2026', $logs['updated']['properties']['old']['return_date']);
        $this->assertSame('15.12.2026', $logs['updated']['properties']['attributes']['return_date']);
        // das Bild der Unterschrift steht nicht im Logbuch
        $this->assertStringNotContainsString('signature_path', json_encode($logs->all()));
    }

    #[Test]
    public function theDayCloseCanBeDownloadedForBookkeeping(): void
    {
        $this->actingAsAdmin();
        $cash = $this->store(['name' => 'Bar', 'external_name' => '=SUMME(A1)']);
        $card = $this->store(['name' => 'Karte', 'articles' => [['id' => $this->costume->id, 'quantity' => 2, 'unit_price' => 10.5]]]);
        $this->store(['name' => 'Offen']);
        $this->postJson(route('extern-issue-of-material.payment', $cash), ['paid' => true, 'payment_method' => 'cash']);
        $this->postJson(route('extern-issue-of-material.payment', $card), ['paid' => true, 'payment_method' => 'card']);

        $response = $this->get(route('extern-issue-of-material.payments.export', ['date' => '2026-12-01', 'format' => 'csv']))
            ->assertOk();
        $this->assertStringContainsString('tagesabschluss-2026-12-01.csv', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $csv = (string) $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_map(
            static fn (string $line): array => str_getcsv($line, ';', '"', ''),
            explode("\n", trim(substr($csv, 3)))
        );
        // Kopfzeile, zwei Ausleihen, Leerzeile, zwei Zahlungsarten, Gesamtsumme
        $this->assertCount(7, $lines);
        $this->assertSame((string) $cash->id, $lines[1][0]);
        // ein Empfängername, der wie eine Formel beginnt, wird entschärft
        $this->assertSame("'=SUMME(A1)", $lines[1][2]);
        $this->assertSame(__('Cash'), $lines[1][4]);
        $this->assertSame('12,00', $lines[1][5]);
        $this->assertSame('21,00', $lines[2][5]);
        $this->assertSame('33,00', $lines[6][5]);
        $this->assertStringNotContainsString('Offen', $csv);

        $html = view('pdf.external_issue_day_close', [
            'dayClose' => $this->getJson(route('extern-issue-of-material.payments', ['date' => '2026-12-01']))->json(),
            'createdBy' => 'Kasse',
        ])->render();
        $this->assertStringContainsString('01.12.2026', $html);
        $this->assertStringContainsString('33,00', $html);
        $this->assertStringContainsString(__('Card') . ' (1)', $html);

        $pdf = $this->get(route('extern-issue-of-material.payments.export', ['date' => '2026-12-01', 'format' => 'pdf']))
            ->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->get(route('extern-issue-of-material.payments.export', ['format' => 'csv']))->assertForbidden();
        $this->actingAsAdmin();
        $this->configure(['rental_desk_enabled' => false]);
        $this->get(route('extern-issue-of-material.payments.export', ['format' => 'csv']))->assertNotFound();
    }

    #[Test]
    public function listsLoadThePiecesOfAllRentalsInOneQuery(): void
    {
        $this->actingAsAdmin();
        foreach ([$this->pieceA, $this->pieceB] as $index => $piece) {
            $this->store([
                'name' => 'Frack ' . $index,
                'is_rental' => true,
                'articles' => [['id' => $this->frock->id, 'quantity' => 1, 'detailed_article_ids' => [$piece->id]]],
            ]);
        }

        $pieceQueries = 0;
        DB::listen(function ($query) use (&$pieceQueries): void {
            if (
                str_contains($query->sql, 'inventory_detailed_quantity_articles')
                && str_contains($query->sql, 'inventory_number')
            ) {
                $pieceQueries++;
            }
        });

        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rentals', 2)
                ->where('rentals.0.article_pieces.' . $this->frock->id . '.0.id', $this->pieceA->id)
                ->where('rentals.1.article_pieces.' . $this->frock->id . '.0.id', $this->pieceB->id));
        $this->assertSame(1, $pieceQueries);

        $pieceQueries = 0;
        $this->get(route('extern-issue-of-material.index', ['rental_only' => 1]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('issues.data.0.article_pieces.' . $this->frock->id, 1));
        $this->assertSame(1, $pieceQueries);

        // nach einer Änderung der Stücke an derselben Instanz wird nachgeladen statt Altes gezeigt
        $issue = ExternalIssue::query()->with('articles')->where('name', 'Frack 0')->sole();
        ExternalIssue::preloadArticlePieces([$issue]);
        $issue->articles()->updateExistingPivot($this->frock->id, ['detailed_article_ids' => json_encode([$this->pieceB->id])]);
        $this->assertSame($this->pieceB->id, $issue->load('articles')->article_pieces[$this->frock->id][0]['id']);
    }

    #[Test]
    public function aPieceCannotBeLentTwiceInTheSamePeriod(): void
    {
        $this->actingAsAdmin();
        $pieceA = ['id' => $this->frock->id, 'quantity' => 1, 'detailed_article_ids' => [$this->pieceA->id]];
        $first = $this->store(['name' => 'Erste Ausleihe', 'articles' => [$pieceA]]);

        $second = [
            'name' => 'Zweite Ausleihe',
            'material_value' => 0,
            'issue_date' => '2026-12-11',
            'return_date' => '2026-12-14',
            'external_name' => 'Kleine Bühne',
            'articles' => [$pieceA],
        ];
        $this->post(route('extern-issue-of-material.store'), $second)->assertSessionHasErrors('articles');
        $this->assertSame(0, ExternalIssue::query()->where('name', 'Zweite Ausleihe')->count());

        // das andere Stück und ein anderer Zeitraum gehen, ebenso das Speichern der ersten Ausleihe selbst
        $this->store([...$second, 'articles' => [[...$pieceA, 'detailed_article_ids' => [$this->pieceB->id]]]]);
        $this->store([...$second, 'name' => 'Später', 'issue_date' => '2026-12-20', 'return_date' => '2026-12-22']);
        $this->patch(route('extern-issue-of-material.update', $first), [
            'name' => 'Erste Ausleihe',
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
            'external_name' => 'Freie Bühne',
            'articles' => [$pieceA],
        ])->assertSessionHasNoErrors();

        // überfällig und nicht zurück: das Stück bleibt bis heute belegt
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->post(route('extern-issue-of-material.store'), [
            ...$second,
            'name' => 'Dritte Ausleihe',
            'issue_date' => '2026-12-18',
            'return_date' => '2026-12-19',
        ])->assertSessionHasErrors('articles');

        // nach der Rückgabe ist es wieder frei
        $first->update(['return_status' => ExternalIssue::RETURN_STATUS_RETURNED]);
        $this->store([...$second, 'name' => 'Dritte Ausleihe', 'issue_date' => '2026-12-18', 'return_date' => '2026-12-19']);
    }

    #[Test]
    public function aChargeAfterThePaidNoteShowsAsStillToPay(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store(['is_rental' => true, 'price_mode' => 'per_day']);
        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => true, 'payment_method' => 'cash'])
            ->assertOk()
            ->assertJsonPath('payment_open', null);
        $this->assertNull($issue->fresh()->load(['articles', 'charges'])->payment_open);
        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertInertia(fn ($page) => $page->where('stats.unpaid', 0));

        $this->patch(route('extern-issue-of-material.update', $issue), [
            'name' => 'Ausleihe',
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
            'external_name' => 'Freie Bühne',
            'price_mode' => 'per_day',
            'is_rental' => true,
            'articles' => [['id' => $this->costume->id, 'quantity' => 1, 'unit_price' => 12]],
            'charges' => [['name' => 'Reinigung', 'amount' => 15]],
            'charges_present' => 1,
        ])->assertSessionHasNoErrors();

        $issue = $issue->fresh()->load(['articles', 'charges']);
        $this->assertEqualsWithDelta(15.0, $issue->payment_open, 0.001);
        $this->assertEqualsWithDelta((float) $issue->pricing['total'] - 15, (float) $issue->paid_amount, 0.001);
        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertInertia(fn ($page) => $page->where('stats.unpaid', 0)->where('stats.rest_open', 1));

        // frühere Rückgabe: ein Tag weniger, es entsteht ein Guthaben
        $issue->charges()->delete();
        $issue->update(['return_date' => '2026-12-11']);
        $this->assertLessThan(0, $issue->fresh()->load(['articles', 'charges'])->payment_open);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    public function theRentalDialogOnlyOffersArticlesReleasedForRental(): void
    {
        $this->actingAsAdmin();
        $hiddenArticle = InventoryArticle::factory()->create([
            'name' => 'Leihgabe Museum',
            'inventory_category_id' => $this->category->id,
            'show_in_shop' => false,
        ]);
        $hiddenCategory = InventoryCategory::factory()->create(['show_in_shop' => false]);
        $articleInHiddenCategory = InventoryArticle::factory()->create([
            'name' => 'Werkstattleiter',
            'inventory_category_id' => $hiddenCategory->id,
        ]);

        $names = fn (array $query): array => collect(
            $this->getJson(route('inventory.articles.api', $query))->assertOk()->json('articles.data')
        )->pluck('name')->all();

        // Materialausgabe: alle Artikel
        $all = $names([]);
        $this->assertContains($hiddenArticle->name, $all);
        $this->assertContains($articleInHiddenCategory->name, $all);

        // Verleih: nur was am Artikel und an der Kategorie freigegeben ist, auch mit Suchbegriff
        $rental = $names(['rental_only' => 1]);
        $this->assertContains('Gehrock', $rental);
        $this->assertContains('Frack', $rental);
        $this->assertNotContains($hiddenArticle->name, $rental);
        $this->assertNotContains($articleInHiddenCategory->name, $rental);
        $this->assertSame([], $names(['rental_only' => 1, 'search' => 'Leihgabe']));
        $this->assertSame(['Gehrock'], $names(['rental_only' => 1, 'search' => 'Gehrock']));
    }

    #[Test]
    public function thePlanningKnowsTheArticlesWithOpenReturns(): void
    {
        $this->actingAsAdmin();
        // Rückgabe am 12.12. fällig
        $overdue = $this->store(['name' => 'Überfällig']);
        $running = $this->store([
            'name' => 'Läuft noch',
            'return_date' => '2026-12-20',
            'articles' => [['id' => $this->frock->id, 'quantity' => 1, 'unit_price' => 12]],
        ]);
        $planning = app(\Artwork\Modules\Inventory\Services\InventoryPlanningService::class);
        $ids = [$this->costume->id, $this->frock->id];

        // am Rückgabetag selbst ist noch nichts offen
        Carbon::setTestNow('2026-12-12 09:00:00');
        $this->assertSame([], $planning->articleIdsWithOpenReturns($ids));

        // danach nur der Artikel der überfälligen Ausgabe
        Carbon::setTestNow('2026-12-15 09:00:00');
        $this->assertSame([$this->costume->id], $planning->articleIdsWithOpenReturns($ids));
        $this->assertSame([], $planning->articleIdsWithOpenReturns([$this->frock->id]));
        $this->assertSame([], $planning->articleIdsWithOpenReturns([]));

        $this->get(route('inventory-management.article.planning'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('openReturns.' . $this->costume->id . '.0.borrower', 'Freie Bühne')
                ->where('openReturns.' . $this->costume->id . '.0.return_date', '2026-12-12')
                ->where('openReturns.' . $this->costume->id . '.0.quantity', 1)
                ->missing('openReturns.' . $this->frock->id));

        // Rückgabe eingetragen: der Artikel ist wieder da
        $overdue->forceFill(['return_status' => ExternalIssue::RETURN_STATUS_RETURNED])->save();
        $this->assertSame([], $planning->articleIdsWithOpenReturns($ids));
        $this->assertFalse($running->fresh()->overdue_unreturned);
    }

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
