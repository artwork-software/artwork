<?php

namespace Artwork\Modules\Inventory\Http\Middleware;

use Artwork\Core\Localization\SupportedLocales;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\GeneralSettings\Services\InstanceFormatter;
use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Middleware;

/**
 * Geteilte Daten des öffentlichen Shops. Bewusst schmal: keine Nutzer-, Rechte- oder
 * Einstellungsdaten der internen Anwendung.
 */
class HandleShopInertiaRequests extends Middleware
{
    public function __construct(
        private readonly GeneralSettings $generalSettings,
        private readonly InventoryLendingSettings $lendingSettings,
        private readonly InstanceFormatter $formatter,
        private readonly InventoryShopCatalogService $catalogService,
    ) {
    }

    public function rootView(Request $request): string
    {
        return 'app-shop';
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $storage = Storage::disk('public');
        $logoUrl = static fn (?string $path): ?string => $path ? $storage->url($path) : null;

        return array_merge(parent::share($request), [
            'shop' => [
                'title' => $this->catalogService->shopTitle(),
                'intro_text' => $this->lendingSettings->shop_intro_text,
                'request_note' => $this->lendingSettings->shop_request_note,
                // eingeschaltete Kennungsverfahren: nur dann zeigt der Shop den Scan-Knopf
                'scan_types' => array_map(
                    static fn ($type): string => $type->value,
                    $this->lendingSettings->enabledIdentifierTypes()
                ),
                'primary_color' => $this->lendingSettings->shop_primary_color,
                'secondary_color' => $this->lendingSettings->shop_secondary_color,
                'font_family' => $this->lendingSettings->shopFontFamily(),
                'small_logo' => $logoUrl($this->generalSettings->small_logo_path),
                'big_logo' => $logoUrl($this->generalSettings->big_logo_path),
                'banner' => $logoUrl($this->generalSettings->banner_path),
                'impressum_link' => $this->generalSettings->impressum_link ?? null,
                'privacy_link' => $this->generalSettings->privacy_link ?? null,
                // Shop als Startseite: Mitarbeitende finden von hier zur Anmeldung
                'staff_login_url' => $this->lendingSettings->shop_as_start_page ? route('login') : null,
            ],
            'instanceFormat' => $this->formatter->toFrontend(),
            // erst beim Rendern auswerten: die Sprache wird nach dieser Middleware bestimmt
            'locale' => static fn (): string => app()->getLocale(),
            'supportedLocales' => static fn (): array => SupportedLocales::toFrontend(),
        ]);
    }
}
