<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Illuminate\Http\Request;

/**
 * Der öffentliche Shop als Startseite: Wer die Adresse der Instanz ohne Pfad aufruft und nicht zum Haus
 * gehört, landet im Shop statt auf der Anmeldung.
 */
class InventoryShopStartPage
{
    /**
     * Merker „auf diesem Gerät hat sich schon jemand vom Haus angemeldet“. Enthält keine Anmeldung und
     * keine Person, er entscheidet nur, wohin die Startadresse führt.
     */
    public const STAFF_DEVICE_COOKIE = 'artwork_staff_device';

    public const STAFF_DEVICE_DAYS = 365;

    public function __construct(
        private readonly InventoryLendingSettings $lendingSettings,
        private readonly ModuleSettings $moduleSettings,
    ) {
    }

    public function isActive(): bool
    {
        return $this->lendingSettings->shop_as_start_page
            && $this->lendingSettings->shop_enabled
            && $this->moduleSettings->inventory;
    }

    public function sendsToShop(Request $request): bool
    {
        return $this->isActive()
            && $request->user() === null
            && !$request->hasCookie(self::STAFF_DEVICE_COOKIE);
    }
}
