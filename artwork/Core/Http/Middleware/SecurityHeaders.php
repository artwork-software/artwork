<?php

namespace Artwork\Core\Http\Middleware;

use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Grundschutz-Header fuer alle Browser-Antworten (Gruppen web, external, external.guest; nicht api).
 * Erzeugt pro Request einen CSP-Nonce, den @vite, @routes und die Inline-Scripts der Blade-Layouts tragen.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Muss vor dem Rendern laufen: @vite/@routes lesen den Nonce beim Ausgeben der Tags.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $scanningEnabled = $this->inventoryScanningEnabled();
        $headers->set(
            'Permissions-Policy',
            'camera=(' . ($scanningEnabled ? 'self' : '') . '), microphone=(), geolocation=()'
        );

        // HSTS nur auf https — sonst wuerde ein reiner http-Intranetbetrieb dauerhaft ausgesperrt.
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $headers->set(
            config('security.csp_enforce') ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only',
            $this->buildContentSecurityPolicy($nonce, $scanningEnabled)
        );

        return $response;
    }

    private function buildContentSecurityPolicy(string $nonce, bool $scanningEnabled): string
    {
        $devOrigin = $this->viteDevOrigin();
        $dev = $devOrigin === null ? '' : ' ' . $devOrigin;
        // HMR-WebSocket des Vite-Dev-Servers (https://host:5173 -> wss://host:5173).
        $devWs = $devOrigin === null ? '' : ' ' . preg_replace('#^http#', 'ws', $devOrigin);

        // Stripe Connect embedded components (Auszahlungskonto unter Einstellungen → Artwork-Tickets).
        $stripe = ' https://connect-js.stripe.com https://js.stripe.com';

        // Der Kamerascan erkennt Codes mit einem lokal ausgelieferten WebAssembly-Modul.
        $wasm = $scanningEnabled ? " 'wasm-unsafe-eval'" : '';

        $directives = [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$wasm}{$stripe}{$dev}",
            "frame-src 'self'{$stripe}",
            "style-src 'self' 'unsafe-inline'{$dev}",
            "img-src 'self' data: blob: https://*.stripe.com{$dev}",
            "font-src 'self' data:{$dev}",
            "connect-src 'self' ws: wss: https://api.stripe.com{$dev}{$devWs}",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ];

        return implode('; ', $directives);
    }

    /**
     * Kamera und WebAssembly werden nur freigegeben, wenn in den Inventar-Einstellungen ein
     * Kennungsverfahren eingeschaltet ist. Ein Fehler beim Lesen der Einstellungen darf keine Antwort kosten.
     */
    private function inventoryScanningEnabled(): bool
    {
        return (bool) rescue(
            static fn (): bool => app(InventoryLendingSettings::class)->enabledIdentifierTypes() !== [],
            false,
            false
        );
    }

    /**
     * Im local-Environment laeuft Vite auf eigener Origin (public/hot); Scripts, Styles, Assets und
     * HMR-WebSocket muessen in der Policy erlaubt sein.
     */
    private function viteDevOrigin(): ?string
    {
        if (!app()->environment('local') || !Vite::isRunningHot()) {
            return null;
        }

        $origin = rtrim(trim((string) file_get_contents(Vite::hotFile())), '/');

        return preg_match('#^https?://#', $origin) === 1 ? $origin : null;
    }
}
