<?php

namespace Artwork\Modules\Inventory\Http\Middleware;

use Artwork\Core\Localization\SupportedLocales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprache des öffentlichen Shops. Ohne eigene Wahl gilt, was die allgemeine Sprach-Middleware ermittelt
 * (Browsersprache). Wer im Shop eine Sprache wählt, behält sie dort, auch als angemeldete Person mit
 * anderer Sprache im Konto: die Wahl gilt nur für den Shop und ändert das Konto nicht.
 */
class SetShopLocale
{
    public const KEY = 'shop_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get(self::KEY) ?? $request->cookie(self::KEY);

        if (SupportedLocales::isSupported($locale)) {
            App::setLocale($locale);
        }

        return $next($request);
    }
}
