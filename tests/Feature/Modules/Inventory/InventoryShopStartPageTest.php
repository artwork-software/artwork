<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Services\InventoryShopStartPage;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cookie;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Shop als Startseite: Die Adresse der Instanz ohne Pfad führt Besucher*innen in den Shop, Mitarbeitende
 * zur Anmeldung.
 */
final class InventoryShopStartPageTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $general = app(GeneralSettings::class);
        $general->setup_finished = true;
        $general->save();

        $this->configure(inventoryModule: true, shopEnabled: true, startPage: true);
    }

    private function configure(bool $inventoryModule, bool $shopEnabled, bool $startPage): void
    {
        $moduleSettings = app(ModuleSettings::class);
        $moduleSettings->inventory = $inventoryModule;
        $moduleSettings->save();

        $settings = app(InventoryLendingSettings::class);
        $settings->shop_enabled = $shopEnabled;
        $settings->shop_as_start_page = $startPage;
        $settings->save();
    }

    #[Test]
    public function visitorsWithoutSignInLandInTheShop(): void
    {
        $this->get('/')->assertRedirect(route('shop.index'));
    }

    #[Test]
    public function withoutTheSwitchTheStartAddressLeadsToTheSignInAsBefore(): void
    {
        $this->configure(inventoryModule: true, shopEnabled: true, startPage: false);

        $this->get('/')->assertRedirect(route('login'));
    }

    #[Test]
    public function aSwitchedOffShopOrInventoryModuleNeverReceivesVisitors(): void
    {
        $this->configure(inventoryModule: true, shopEnabled: false, startPage: true);
        $this->get('/')->assertRedirect(route('login'));

        $this->configure(inventoryModule: false, shopEnabled: true, startPage: true);
        $this->get('/')->assertRedirect(route('login'));
    }

    #[Test]
    public function devicesOfTheHouseGetTheSignInPage(): void
    {
        $this->withCookie(InventoryShopStartPage::STAFF_DEVICE_COOKIE, '1')
            ->get('/')
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function signedInStaffAreNotSentToTheShop(): void
    {
        $this->actingAsAdmin();

        $this->get('/')->assertRedirect(route('login'));
    }

    #[Test]
    public function anUnfinishedSetupStillLeadsToTheSetup(): void
    {
        $general = app(GeneralSettings::class);
        $general->setup_finished = false;
        $general->save();

        $this->get('/')->assertRedirect(route('setup'));
    }

    #[Test]
    public function everyBrowserSignInMarksTheDeviceForAYear(): void
    {
        $user = User::factory()->create();

        event(new Login('web', $user, false));

        $cookie = Cookie::queued(InventoryShopStartPage::STAFF_DEVICE_COOKIE);
        $this->assertNotNull($cookie);
        $this->assertSame('1', $cookie->getValue());
        $this->assertEqualsWithDelta(now()->addDays(365)->timestamp, $cookie->getExpiresTime(), 120);
    }

    #[Test]
    public function tokenSignInsDoNotMarkTheDevice(): void
    {
        event(new Login('api', User::factory()->create(), false));

        $this->assertNull(Cookie::queued(InventoryShopStartPage::STAFF_DEVICE_COOKIE));
    }

    #[Test]
    public function theShopFooterLeadsStaffToTheSignInOnlyWhileTheShopIsTheStartPage(): void
    {
        $this->get(route('shop.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('shop.staff_login_url', route('login')));

        $this->configure(inventoryModule: true, shopEnabled: true, startPage: false);

        $this->get(route('shop.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('shop.staff_login_url', null));
    }

    #[Test]
    public function theSignInPagePointsToTheShopOnlyWhileTheShopIsTheStartPage(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('shopUrl', route('shop.index')));

        $this->configure(inventoryModule: true, shopEnabled: true, startPage: false);

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('shopUrl', null));
    }

    #[Test]
    public function theSwitchIsSavedWithTheShopSettingsAndShownOnTheSettingsPage(): void
    {
        $this->configure(inventoryModule: true, shopEnabled: true, startPage: false);
        $this->actingAsUserWith(PermissionEnum::INVENTORY_SETTINGS->value);
        $payload = [
            'shop_enabled' => true,
            'shop_primary_color' => '#222831',
            'shop_secondary_color' => '#276293',
            'shop_font' => 'default',
        ];

        $this->patch(
            route('inventory-management.settings.general.update-shop'),
            $payload + ['shop_as_start_page' => true]
        )->assertSessionHasNoErrors();
        $this->assertTrue(app(InventoryLendingSettings::class)->refresh()->shop_as_start_page);

        // Ältere Aufrufe ohne das Feld lassen den Schalter, wie er ist.
        $this->patch(route('inventory-management.settings.general.update-shop'), $payload)
            ->assertSessionHasNoErrors();
        $this->assertTrue(app(InventoryLendingSettings::class)->refresh()->shop_as_start_page);

        $this->patch(
            route('inventory-management.settings.general.update-shop'),
            $payload + ['shop_as_start_page' => 'vielleicht']
        )->assertSessionHasErrors('shop_as_start_page');

        $this->get(route('inventory-management.settings.general'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('shopSettings.shop_as_start_page', true)
                ->where('shopSettings.start_url', url('/')));
    }
}
