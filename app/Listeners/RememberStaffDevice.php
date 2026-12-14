<?php

namespace App\Listeners;

use Artwork\Modules\Inventory\Services\InventoryShopStartPage;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Cookie\QueueingFactory as CookieJar;

/**
 * Merkt sich nach jeder Browser-Anmeldung, dass dieses Gerät zum Haus gehört. Ist der Shop die
 * Startseite, führt die Startadresse auf solchen Geräten weiter zur Anmeldung statt in den Shop.
 */
class RememberStaffDevice
{
    public function __construct(private readonly CookieJar $cookieJar)
    {
    }

    public function handle(Login $event): void
    {
        if (!$event->user instanceof User || $event->guard !== config('fortify.guard', 'web')) {
            return;
        }

        $this->cookieJar->queue(
            InventoryShopStartPage::STAFF_DEVICE_COOKIE,
            '1',
            InventoryShopStartPage::STAFF_DEVICE_DAYS * 24 * 60
        );
    }
}
