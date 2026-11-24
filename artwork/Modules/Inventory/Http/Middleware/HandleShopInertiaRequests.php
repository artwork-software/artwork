<?php

namespace Artwork\Modules\Inventory\Http\Middleware;

use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\GeneralSettings\Services\InstanceFormatter;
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
        $name = $this->generalSettings->business_name ?: ($this->generalSettings->page_title ?: config('app.name'));

        return array_merge(parent::share($request), [
            'shop' => [
                'title' => $this->lendingSettings->shop_title ?: $name,
                'intro_text' => $this->lendingSettings->shop_intro_text,
                'primary_color' => $this->lendingSettings->shop_primary_color,
                'secondary_color' => $this->lendingSettings->shop_secondary_color,
                'font_family' => $this->lendingSettings->shopFontFamily(),
                'small_logo' => $logoUrl($this->generalSettings->small_logo_path),
                'big_logo' => $logoUrl($this->generalSettings->big_logo_path),
                'banner' => $logoUrl($this->generalSettings->banner_path),
                'impressum_link' => $this->generalSettings->impressum_link ?? null,
                'privacy_link' => $this->generalSettings->privacy_link ?? null,
            ],
            'instanceFormat' => $this->formatter->toFrontend(),
            'locale' => app()->getLocale(),
        ]);
    }
}
