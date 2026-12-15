<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Enums\InventoryShopRequestStatusEnum;
use Artwork\Modules\Inventory\Notifications\InventoryShopRequestDeclinedNotification;
use Artwork\Modules\Inventory\Notifications\RentalReturnReminderNotification;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Verleih als eigene Art: Reservierung und Übergabe, Absage, eigenes Recht, getrennte Listen,
 * nur freigegebene Artikel und kein Materialwert.
 */
final class InventoryRentalEntityTest extends FeatureTestCase
{
    private InventoryArticle $costume;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-11 10:00:00');

        $moduleSettings = app(ModuleSettings::class);
        $moduleSettings->inventory = true;
        $moduleSettings->save();
        $this->configure(['rental_desk_enabled' => true, 'pricing_enabled' => true, 'shop_enabled' => true]);

        $this->costume = InventoryArticle::factory()->create([
            'name' => 'Gehrock',
            'quantity' => 5,
            'is_detailed_quantity' => false,
            'inventory_category_id' => InventoryCategory::factory()->create(['show_in_shop' => true])->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function aRentalStartingLaterIsReservedUntilItIsHandedOver(): void
    {
        $this->actingAsAdmin();
        $today = $this->store(['name' => 'Heute', 'issue_date' => '2026-12-11', 'return_date' => '2026-12-12']);
        $later = $this->store(['name' => 'Später', 'issue_date' => '2026-12-20', 'return_date' => '2026-12-22']);
        $plain = $this->store(['name' => 'Materialausgabe', 'is_rental' => false, 'material_value' => 10]);

        $this->assertSame(ExternalIssue::RENTAL_STATE_LENT, $today->rental_state);
        $this->assertNotNull($today->handed_over_at);
        $this->assertSame(ExternalIssue::RENTAL_STATE_RESERVED, $later->rental_state);
        $this->assertNull($plain->rental_state);
        $this->assertNull($plain->handed_over_at);

        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertInertia(fn ($page) => $page
                ->where('stats.active', 2)
                ->where('stats.reserved', 1)
                ->where('rentals.1.rental_state', 'reserved'));
        // "Verliehen" zeigt nur, was das Haus verlassen hat: die Reservierung fehlt
        $this->getJson(route('extern-issue-of-material.lent-overview'))
            ->assertJsonPath('issue_count', 2)
            ->assertJsonMissing(['issue_name' => 'Später']);

        // Abholung: übergeben, und wieder zurück
        $this->postJson(route('extern-issue-of-material.hand-over', $later), ['handed_over' => true])
            ->assertOk()
            ->assertJsonPath('rental_state', 'lent');
        $this->assertNotNull($later->fresh()->handed_over_at);
        $this->postJson(route('extern-issue-of-material.hand-over', $later), ['handed_over' => false])
            ->assertOk()
            ->assertJsonPath('rental_state', 'reserved');

        // keine Übergabe für Materialausgaben und nach der Rückgabe
        $this->postJson(route('extern-issue-of-material.hand-over', $plain), ['handed_over' => true])->assertNotFound();
        $today->update(['return_status' => ExternalIssue::RETURN_STATUS_RETURNED]);
        $this->assertSame(ExternalIssue::RENTAL_STATE_RETURNED, $today->fresh()->rental_state);
        // zurück, aber unbezahlt: die Kasse weist darauf hin, bis der Bezahlt-Vermerk steht
        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertInertia(fn ($page) => $page->where('returnedUnpaid', 1));
        $this->postJson(route('extern-issue-of-material.payment', $today), ['paid' => true, 'payment_method' => 'cash'])
            ->assertOk();
        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertInertia(fn ($page) => $page->where('returnedUnpaid', 0));
        $this->postJson(route('extern-issue-of-material.hand-over', $today), ['handed_over' => false])->assertStatus(409);
    }

    #[Test]
    public function aReservationThatWasNeverCollectedIsNotOverdueAndGetsNoReminder(): void
    {
        Notification::fake();
        $this->actingAsAdmin();
        $reserved = $this->store([
            'name' => 'Nie abgeholt',
            'issue_date' => '2026-12-20',
            'return_date' => '2026-12-22',
            'external_email' => 'kundin@example.test',
        ]);
        $lent = $this->store([
            'name' => 'Abgeholt',
            'issue_date' => '2026-12-11',
            'return_date' => '2026-12-22',
            'external_email' => 'kunde@example.test',
        ]);

        Carbon::setTestNow('2026-12-23 08:00:00');
        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertInertia(fn ($page) => $page->where('stats.overdue', 1)->where('stats.reserved', 1));

        $this->artisan('inventory:send-rental-customer-reminders')->assertSuccessful();
        Notification::assertSentOnDemandTimes(RentalReturnReminderNotification::class, 1);
        $this->assertNull($reserved->fresh()->customer_overdue_notice_sent_at);
        $this->assertNotNull($lent->fresh()->customer_overdue_notice_sent_at);
    }

    #[Test]
    public function theDialogLearnsAboutOverdueRentalsOfAContact(): void
    {
        $this->actingAsAdmin();
        $moduleSettings = app(ModuleSettings::class);
        $moduleSettings->crm = true;
        $moduleSettings->save();
        $contact = \Artwork\Modules\Crm\Models\CrmContact::factory()->create(['display_name' => 'Jo Berg']);
        $this->store(['name' => 'Abgeholt', 'crm_contact_id' => $contact->id, 'return_date' => '2026-12-12']);
        $this->store([
            'name' => 'Nur reserviert',
            'crm_contact_id' => $contact->id,
            'issue_date' => '2026-12-12',
            'return_date' => '2026-12-12',
        ]);

        $this->getJson(route('extern-issue-of-material.customer-contact', $contact))
            ->assertOk()
            ->assertJsonPath('overdue_rentals', 0);

        // nur die abgeholte Ausleihe ist nach dem Rückgabedatum überfällig
        Carbon::setTestNow('2026-12-14 09:00:00');
        $this->getJson(route('extern-issue-of-material.customer-contact', $contact))
            ->assertJsonPath('overdue_rentals', 1);
    }

    #[Test]
    public function cancellingAReservationFreesTheArticlesAndDeclinesTheShopRequest(): void
    {
        Notification::fake();
        $this->actingAsAdmin();
        $request = InventoryShopRequest::query()->create([
            'public_token' => str_repeat('a', 40),
            'name' => 'Mara Lind',
            'email' => 'mara@example.test',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'status' => InventoryShopRequestStatusEnum::Open,
        ]);
        $reserved = $this->store([
            'name' => 'Reservierung',
            'issue_date' => '2026-12-20',
            'return_date' => '2026-12-22',
            'shop_request_id' => $request->id,
        ]);
        $this->assertSame($reserved->id, $request->fresh()->external_issue_id);

        $this->postJson(route('extern-issue-of-material.cancel-reservation', $reserved), [
            'reason' => 'Der Gehrock ist in der Reinigung.',
            'notify_requester' => true,
        ])->assertNoContent();

        $this->assertNull(ExternalIssue::query()->find($reserved->id));
        $request->refresh();
        $this->assertSame(InventoryShopRequestStatusEnum::Declined, $request->status);
        $this->assertSame('Der Gehrock ist in der Reinigung.', $request->decline_reason);
        $this->assertNull($request->external_issue_id);
        Notification::assertSentOnDemand(InventoryShopRequestDeclinedNotification::class);

        // übergeben ist keine Reservierung mehr
        $lent = $this->store(['name' => 'Übergeben', 'issue_date' => '2026-12-11']);
        $this->postJson(route('extern-issue-of-material.cancel-reservation', $lent))->assertStatus(409);
        $this->assertNotNull(ExternalIssue::query()->find($lent->id));
    }

    #[Test]
    public function theRentalPermissionCoversTheDeskButNotOtherMaterialIssues(): void
    {
        $this->actingAsAdmin();
        $plain = $this->store(['name' => 'Partnerhaus', 'is_rental' => false, 'material_value' => 50]);
        $rental = $this->store(['name' => 'Kundin']);

        $this->actingAsUserWith(PermissionEnum::INVENTORY_RENTAL->value);
        $this->get(route('extern-issue-of-material.rental-desk'))->assertOk();
        $this->getJson(route('extern-issue-of-material.lent-overview'))
            ->assertOk()
            ->assertJsonPath('issue_count', 1);
        $this->getJson(route('inventory.shop-requests.index'))->assertOk();
        $this->getJson(route('inventory.articles.api', ['rental_only' => 1]))->assertOk();

        // eigene Ausleihe anlegen und bearbeiten
        $own = $this->store(['name' => 'Neu an der Kasse', 'issue_date' => '2026-12-20', 'return_date' => '2026-12-21']);
        $this->postJson(route('extern-issue-of-material.hand-over', $rental), ['handed_over' => false])->assertOk();
        $this->postJson(route('extern-issue-of-material.payment', $rental), ['paid' => true, 'payment_method' => 'cash'])
            ->assertOk();
        $this->postJson(route('extern-issue-of-material.cancel-reservation', $own))->assertNoContent();

        // die Liste zeigt nur Ausleihen; Materialausgaben bleiben verschlossen
        $this->get(route('extern-issue-of-material.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('issues.data', 1)->where('issues.data.0.name', 'Kundin'));
        // auch eine ausdrückliche Auswahl (ids) öffnet keine Materialausgaben
        $this->get(route('extern-issue-of-material.index', ['ids' => $plain->id . ',' . $rental->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('issues.data', 1)->where('issues.data.0.name', 'Kundin'));
        $this->get(route('extern-issue-of-material.print', ['externalIssue' => $plain->id, 'preview' => 1]))
            ->assertForbidden();
        $this->post(route('extern-issue-of-material.store'), $this->payload(['is_rental' => false, 'material_value' => 1]))
            ->assertForbidden();
        $this->get(route('issue-of-material.index'))->assertForbidden();
        $this->get(route('inventory-management.article.planning'))->assertForbidden();

        // ohne das Recht bleibt auch der Verleih zu
        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->get(route('extern-issue-of-material.rental-desk'))->assertForbidden();
        $this->getJson(route('inventory.shop-requests.index'))->assertForbidden();
        $this->postJson(route('extern-issue-of-material.hand-over', $rental), ['handed_over' => true])->assertForbidden();
    }

    #[Test]
    public function theListKeepsRentalsAndMaterialIssuesApart(): void
    {
        $this->actingAsAdmin();
        $plain = $this->store(['name' => 'Partnerhaus', 'is_rental' => false, 'material_value' => 50]);
        $rental = $this->store(['name' => 'Kundin']);
        $names = fn (array $query): array => collect(
            $this->get(route('extern-issue-of-material.index', $query))->viewData('page')['props']['issues']['data']
        )->pluck('name')->all();

        $this->assertSame(['Partnerhaus'], $names([]));
        $this->assertSame(['Kundin'], $names(['rental_only' => 1]));
        // der Link auf eine bestimmte Ausleihe zeigt ihre Art
        $this->assertSame(['Kundin'], $names(['issue' => $rental->id]));
        $this->assertSame(['Partnerhaus'], $names(['issue' => $plain->id]));

        // ohne Verleih-Arbeitsplatz gibt es die Trennung nicht
        $this->configure(['rental_desk_enabled' => false]);
        $this->assertEqualsCanonicalizing(['Partnerhaus', 'Kundin'], $names([]));
    }

    #[Test]
    public function aRentalNeedsNoMaterialValueButOnlyTakesReleasedArticles(): void
    {
        $this->actingAsAdmin();
        $hidden = InventoryArticle::factory()->create([
            'name' => 'Leihgabe Museum',
            'inventory_category_id' => $this->costume->inventory_category_id,
            'show_in_shop' => false,
        ]);

        // Materialausgabe: Materialwert bleibt Pflicht, jeder Artikel ist erlaubt
        $this->post(route('extern-issue-of-material.store'), $this->payload(['is_rental' => false, 'material_value' => null]))
            ->assertSessionHasErrors('material_value');
        $this->post(route('extern-issue-of-material.store'), $this->payload([
            'name' => 'Mit Leihgabe',
            'is_rental' => false,
            'material_value' => 5,
            'articles' => [['id' => $hidden->id, 'quantity' => 1]],
        ]))->assertSessionHasNoErrors();

        // Verleih: ohne Materialwert, aber nur mit freigegebenen Artikeln
        $rental = $this->store(['name' => 'Ohne Wert', 'material_value' => null]);
        $this->assertEqualsWithDelta(0.0, (float) $rental->material_value, 0.001);
        $this->post(route('extern-issue-of-material.store'), $this->payload([
            'name' => 'Gesperrt',
            'articles' => [['id' => $hidden->id, 'quantity' => 1]],
        ]))->assertSessionHasErrors('articles');
        $this->assertSame(0, ExternalIssue::query()->where('name', 'Gesperrt')->count());

        // ein bestehender Verleih bleibt bearbeitbar, wenn die Freigabe später entfällt
        $this->costume->update(['show_in_shop' => false]);
        $this->patch(route('extern-issue-of-material.update', $rental), $this->payload([
            'name' => 'Ohne Wert',
            'return_date' => '2026-12-13',
        ]))->assertSessionHasNoErrors();
        $this->patch(route('extern-issue-of-material.update', $rental), $this->payload([
            'name' => 'Ohne Wert',
            'articles' => [
                ['id' => $this->costume->id, 'quantity' => 1],
                ['id' => $hidden->id, 'quantity' => 1],
            ],
        ]))->assertSessionHasErrors('articles');
    }

    #[Test]
    public function anOverdueRentalCanBeRemindedByHandAndGetsALateFee(): void
    {
        Notification::fake();
        $this->actingAsAdmin();
        $overdue = $this->store([
            'name' => 'Überfällig',
            'issue_date' => '2026-12-05',
            'return_date' => '2026-12-08',
            'external_email' => 'kundin@example.test',
        ]);
        $running = $this->store(['name' => 'Läuft', 'external_email' => 'kundin@example.test']);
        $noMail = $this->store(['name' => 'Ohne Mail', 'issue_date' => '2026-12-05', 'return_date' => '2026-12-08']);

        // Erinnerung: nur überfällig und nur mit Adresse; der Zeitpunkt wird festgehalten
        $this->postJson(route('extern-issue-of-material.remind', $running))->assertStatus(409);
        $this->postJson(route('extern-issue-of-material.remind', $noMail))->assertStatus(422);
        $this->postJson(route('extern-issue-of-material.remind', $overdue))
            ->assertOk()
            ->assertJsonPath('customer_overdue_notice_sent_at', now()->toIso8601String());
        Notification::assertSentOnDemandTimes(RentalReturnReminderNotification::class, 1);
        $this->assertNotNull($overdue->fresh()->customer_overdue_notice_sent_at);

        // Verspätungsgebühr: freie Position mit den überfälligen Tagen, nach dem Bezahlen als offener Rest
        $this->postJson(route('extern-issue-of-material.payment', $overdue), ['paid' => true, 'payment_method' => 'cash'])
            ->assertOk();
        $this->postJson(route('extern-issue-of-material.late-fee', $running), ['amount' => 5])->assertStatus(409);
        $this->postJson(route('extern-issue-of-material.late-fee', $overdue), ['amount' => 0])->assertStatus(422);
        $this->postJson(route('extern-issue-of-material.late-fee', $overdue), ['amount' => 9.5])
            ->assertOk()
            ->assertJsonPath('pricing.total', 21.5)
            ->assertJsonPath('pricing.charges.0.amount', 9.5)
            ->assertJsonPath('payment_open', 9.5);
        $this->assertStringContainsString('3', (string) $overdue->charges()->first()->name);

        // ohne Preise keine Gebühr
        $this->configure(['pricing_enabled' => false]);
        $this->postJson(route('extern-issue-of-material.late-fee', $overdue), ['amount' => 5])->assertNotFound();
    }

    #[Test]
    public function theDeskFlagsPositionsWithoutAPrice(): void
    {
        $this->actingAsAdmin();
        $this->store(['name' => 'Mit Preis']);
        $this->store([
            'name' => 'Ohne Preis',
            'return_date' => '2026-12-13',
            'articles' => [['id' => $this->costume->id, 'quantity' => 1, 'unit_price' => 0]],
        ]);

        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertInertia(fn ($page) => $page
                ->where('rentals.0.unpriced_positions', 0)
                ->where('rentals.1.unpriced_positions', 1));

        // ohne Preise an der Instanz gibt es die Angabe nicht
        $this->configure(['pricing_enabled' => false]);
        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertInertia(fn ($page) => $page->missing('rentals.0.unpriced_positions'));
    }

    #[Test]
    public function reservationsThatWereNotPickedUpAreCancelledAfterTheConfiguredDays(): void
    {
        Notification::fake();
        $this->actingAsAdmin();
        $old = $this->store(['name' => 'Alt', 'issue_date' => '2026-12-20', 'return_date' => '2026-12-22']);
        $paid = $this->store(['name' => 'Alt bezahlt', 'issue_date' => '2026-12-20', 'return_date' => '2026-12-22']);
        $fresh = $this->store(['name' => 'Frisch', 'issue_date' => '2026-12-23', 'return_date' => '2026-12-24']);
        $collected = $this->store(['name' => 'Abgeholt', 'issue_date' => '2026-12-20', 'return_date' => '2026-12-30']);
        $collected->update(['handed_over_at' => now()]);
        $paid->update(['paid_at' => now(), 'payment_method' => 'cash', 'paid_amount' => 12]);
        $request = InventoryShopRequest::query()->create([
            'token' => str_repeat('a', 40),
            'name' => 'Anfragende',
            'email' => 'anfrage@example.test',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'status' => InventoryShopRequestStatusEnum::Converted,
            'external_issue_id' => $old->id,
        ]);

        // ausgeschaltet (0 Tage): nichts passiert
        Carbon::setTestNow('2026-12-24 06:30:00');
        $this->artisan('inventory:cancel-unclaimed-rental-reservations')->assertSuccessful();
        $this->assertNotNull($old->fresh());

        // drei Tage nach dem Abholtermin: nur die unbezahlte, nicht abgeholte Reservierung fällt weg
        $this->configure(['rental_auto_cancel_days' => 3]);
        $this->artisan('inventory:cancel-unclaimed-rental-reservations')->assertSuccessful();
        $this->assertNull($old->fresh());
        $this->assertNotNull($paid->fresh());
        $this->assertNotNull($fresh->fresh());
        $this->assertNotNull($collected->fresh());
        $this->assertSame(InventoryShopRequestStatusEnum::Declined, $request->fresh()->status);
        // der Lauf schreibt niemandem von sich aus
        Notification::assertNothingSent();

        // die Einstellung lässt sich speichern und begrenzt den Wert
        $this->patch(route('inventory-management.settings.general.update-rental'), [
            'rental_desk_enabled' => true,
            'rental_auto_cancel_days' => 7,
        ])->assertSessionHasNoErrors();
        $this->assertSame(7, app(InventoryLendingSettings::class)->refresh()->rental_auto_cancel_days);
        $this->patch(route('inventory-management.settings.general.update-rental'), [
            'rental_desk_enabled' => true,
            'rental_auto_cancel_days' => -1,
        ])->assertSessionHasErrors('rental_auto_cancel_days');
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ausleihe',
            'is_rental' => true,
            'issue_date' => '2026-12-11',
            'return_date' => '2026-12-12',
            'external_name' => 'Freie Bühne',
            'articles' => [['id' => $this->costume->id, 'quantity' => 1, 'unit_price' => 12]],
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function store(array $overrides = []): ExternalIssue
    {
        $payload = $this->payload($overrides);
        $this->post(route('extern-issue-of-material.store'), $payload)->assertSessionHasNoErrors();

        return ExternalIssue::query()->where('name', $payload['name'])->latest('id')->firstOrFail();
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
