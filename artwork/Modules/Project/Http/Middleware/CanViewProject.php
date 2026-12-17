<?php

namespace Artwork\Modules\Project\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class CanViewProject
{
    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure(Request): (Response|RedirectResponse) $next
     * @return Response|RedirectResponse
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $project = $request->route('project');

        // Zutrittsregel zentral in ProjectPolicy::view (Projektteam inkl. Abteilungen,
        // globales view/write/management; Admins via Gate::before).
        if ($project !== null && Auth::user()?->can('view', $project)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'You do not have permission to access this project.');
        }

        // Zurück zur vorherigen Seite. Ausnahme: sie ist die gesperrte Seite selbst (Zugriff inzwischen
        // entzogen, Seite neu geladen). Das wäre eine Endlos-Weiterleitung, deshalb dann die Fehlerseite.
        if ($this->previousUrlIsCurrentUrl($request)) {
            abort(403, 'You do not have permission to access this project.');
        }

        return redirect()->back();
    }

    private function previousUrlIsCurrentUrl(Request $request): bool
    {
        $previousPath = parse_url(url()->previous(), PHP_URL_PATH) ?: '/';

        return rtrim($previousPath, '/') === rtrim('/' . ltrim($request->path(), '/'), '/');
    }
}
