<?php

namespace Artwork\Modules\Permission\Denial;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Letzte Middleware der Web-Gruppe: vergisst die bis hierher abgelehnten Gate-Prüfungen. Die geteilten
 * Seitendaten prüfen bei jeder Anfrage viele Rechte (Menü, Sichtbarkeiten); in einer 403-Meldung sollen
 * nur die Prüfungen der Route und des Controllers stehen.
 */
class ForgetDeniedAbilities
{
    public function __construct(private readonly DeniedAbilityRecorder $recorder)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->recorder->reset();

        return $next($request);
    }
}
