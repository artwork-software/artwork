<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Models\InventoryShopRequestItem;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Verleih-Arbeitsplatz: eigene Seite für die Kasse, Verleih-Marke an Ausgaben und Bezahlt-Vermerk.
 * Alles hängt am Schalter in den Inventar-Einstellungen; ausgeschaltet bleibt die externe Ausgabe wie zuvor.
 */
final class InventoryRentalDeskTest extends FeatureTestCase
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
    public function theDeskShowsRunningRentalsWithTheirKeyFigures(): void
    {
        $this->actingAsAdmin();
        $this->store(['name' => 'Läuft', 'is_rental' => true, 'return_date' => '2026-12-11']);
        $this->store([
            'name' => 'Überfällig',
            'is_rental' => true,
            'issue_date' => '2026-12-01',
            'return_date' => '2026-12-05',
        ]);
        $this->store(['name' => 'Bezahlt', 'is_rental' => true]);
        $this->store(['name' => 'Kein Verleih']);
        $returned = $this->store(['name' => 'Zurück', 'is_rental' => true]);
        $returned->update(['return_status' => ExternalIssue::RETURN_STATUS_RETURNED]);
        $this->postJson(route('extern-issue-of-material.payment', $this->issue('Bezahlt')), [
            'paid' => true,
            'payment_method' => 'cash',
        ])->assertOk();

        $this->get(route('extern-issue-of-material.rental-desk'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('IssueOfMaterial/RentalDesk')
                ->has('rentals', 3)
                // früheste Rückgabe zuerst
                ->where('rentals.0.name', 'Überfällig')
                ->where('rentals.0.overdue_unreturned', true)
                ->where('rentals.0.pricing.total', 12)
                ->where('stats.active', 3)
                ->where('stats.overdue', 1)
                ->where('stats.due_today', 1)
                ->where('stats.unpaid', 2));
    }

    #[Test]
    public function theDeskNeedsTheSwitchAndThePermission(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->get(route('extern-issue-of-material.rental-desk'))->assertForbidden();

        $this->actingAsAdmin();
        $this->get(route('extern-issue-of-material.rental-desk'))->assertOk();

        $this->configure(['rental_desk_enabled' => false]);
        $this->get(route('extern-issue-of-material.rental-desk'))->assertNotFound();
    }

    #[Test]
    public function withTheDeskSwitchedOffExternalIssuesWorkAsBefore(): void
    {
        $this->configure(['rental_desk_enabled' => false]);
        $this->actingAsAdmin();

        // die Marke lässt sich nicht setzen, die Ausgabe selbst entsteht wie immer
        $issue = $this->store(['name' => 'Tausch mit Nachbarhaus', 'is_rental' => true]);
        $this->assertFalse($issue->is_rental);
        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => true, 'payment_method' => 'cash'])
            ->assertNotFound();
        $this->assertNull($issue->fresh()->paid_at);

        $this->get(route('extern-issue-of-material.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('inventoryRentalEnabled', false)
                ->has('issues.data', 1));

        // eine Shop-Anfrage wird übernommen, ohne zur Verleih-Ausgabe zu werden
        $request = $this->shopRequest();
        $converted = $this->store(['name' => 'Aus Anfrage', 'shop_request_id' => $request->id]);
        $this->assertFalse($converted->is_rental);
    }

    #[Test]
    public function anIssueFromAShopRequestCountsAsRental(): void
    {
        $this->actingAsAdmin();
        $request = $this->shopRequest();

        $this->assertTrue($this->store(['name' => 'Aus Anfrage', 'shop_request_id' => $request->id])->is_rental);
        $this->assertFalse($this->store(['name' => 'Von Hand'])->is_rental);
        $this->assertTrue($this->store(['name' => 'An der Kasse', 'is_rental' => true])->is_rental);

        $this->get(route('extern-issue-of-material.index', ['rental_only' => 1]))
            ->assertInertia(fn ($page) => $page->has('issues.data', 2));
        // ohne den Schalter zeigt die Liste nur die Materialausgaben
        $this->get(route('extern-issue-of-material.index'))
            ->assertInertia(fn ($page) => $page->has('issues.data', 1)->where('issues.data.0.name', 'Von Hand'));
    }

    #[Test]
    public function aRentalCanBeMarkedAsPaidAndUnmarked(): void
    {
        $this->actingAsAdmin();
        $issue = $this->store(['name' => 'Kasse', 'is_rental' => true]);

        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => true])
            ->assertJsonValidationErrors('payment_method');
        $this->postJson(route('extern-issue-of-material.payment', $issue), [
            'paid' => true,
            'payment_method' => 'bitcoin',
        ])->assertJsonValidationErrors('payment_method');

        $this->postJson(route('extern-issue-of-material.payment', $issue), [
            'paid' => true,
            'payment_method' => 'card',
        ])->assertOk()->assertJsonPath('payment_method', 'card');
        $issue->refresh();
        $this->assertSame('card', $issue->payment_method);
        $this->assertSame('2026-12-11 10:00:00', $issue->paid_at->format('Y-m-d H:i:s'));

        $html = view('pdf.external_issue_statement', [
            'issue' => $issue->load('articles'),
            'note' => '',
            'showPayment' => true,
            'sender' => ['name' => 'Fundus', 'street' => '', 'zip_code' => '', 'city' => '', 'email' => ''],
        ])->render();
        $this->assertStringContainsString('11.12.2026', $html);

        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => false])->assertOk();
        $this->assertNull($issue->fresh()->paid_at);
        $this->assertNull($issue->fresh()->payment_method);

        // das Bearbeiten der Ausgabe lässt den Vermerk stehen
        $this->postJson(route('extern-issue-of-material.payment', $issue), [
            'paid' => true,
            'payment_method' => 'cash',
        ])->assertOk();
        $this->post(route('extern-issue-of-material.update', $issue), $this->payload([
            'name' => 'Kasse geändert',
            '_method' => 'PATCH',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('cash', $issue->fresh()->payment_method);

        $this->actingAsUserWith(PermissionEnum::INVENTORY_VIEW->value);
        $this->postJson(route('extern-issue-of-material.payment', $issue), ['paid' => false])->assertForbidden();
    }

    #[Test]
    public function theRentalSwitchIsSavedInTheInventorySettings(): void
    {
        $this->actingAsAdmin();

        $this->patch(route('inventory-management.settings.general.update-rental'), ['rental_desk_enabled' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse(app(InventoryLendingSettings::class)->refresh()->rental_desk_enabled);

        $this->patch(route('inventory-management.settings.general.update-rental'), [])
            ->assertSessionHasErrors('rental_desk_enabled');

        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);
        $this->patch(route('inventory-management.settings.general.update-rental'), ['rental_desk_enabled' => true])
            ->assertForbidden();
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function store(array $overrides = []): ExternalIssue
    {
        $this->post(route('extern-issue-of-material.store'), $this->payload($overrides))->assertSessionHasNoErrors();

        return $this->issue($overrides['name'] ?? 'Ausleihe');
    }

    private function issue(string $name): ExternalIssue
    {
        return ExternalIssue::query()->where('name', $name)->sole();
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ausleihe',
            'material_value' => 0,
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-14',
            'external_name' => 'Freie Bühne',
            'articles' => [['id' => $this->costume->id, 'quantity' => 1, 'unit_price' => 12]],
        ], $overrides);
    }

    private function shopRequest(): InventoryShopRequest
    {
        $request = InventoryShopRequest::factory()->create();
        InventoryShopRequestItem::factory()->create([
            'inventory_shop_request_id' => $request->id,
            'inventory_article_id' => $this->costume->id,
            'quantity' => 1,
        ]);

        return $request;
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
