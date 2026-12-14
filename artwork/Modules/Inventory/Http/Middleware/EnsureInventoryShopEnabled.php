<?php

namespace Artwork\Modules\Inventory\Http\Middleware;

use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Der öffentliche Shop existiert nach außen nur, wenn er in den Inventar-Einstellungen
 * eingeschaltet und das Inventar-Modul aktiv ist (sonst 404).
 */
class EnsureInventoryShopEnabled
{
    public function __construct(
        private readonly InventoryLendingSettings $settings,
        private readonly ModuleSettings $moduleSettings,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->settings->shop_enabled && $this->moduleSettings->inventory, 404);

        return $next($request);
    }
}
