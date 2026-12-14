<?php

namespace Artwork\Modules\AppApi\Http\Middleware;

use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\User\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modul-Schalter für die App-API: das Web prüft sie über ModuleSettingsMiddleware (Pfad-Präfixe),
 * der api.app-Stack hat diese Middleware nicht. Die App-Routen nennen ihr Modul ausdrücklich
 * (z. B. `EnsureAppModuleEnabled::class . ':shift_plan'`). Admins dürfen wie im Web auch
 * abgeschaltete Module nutzen.
 */
class EnsureAppModuleEnabled
{
    public function __construct(private readonly ModuleSettingsService $moduleSettingsService)
    {
    }

    public function handle(Request $request, Closure $next, string $moduleSetting): Response
    {
        $user = $request->user();
        abort_unless(
            $user instanceof User && $this->moduleSettingsService->isModuleOpenFor($user, $moduleSetting),
            403,
            'This module is disabled.',
        );

        return $next($request);
    }
}
