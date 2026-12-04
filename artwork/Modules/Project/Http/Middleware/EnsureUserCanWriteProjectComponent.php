<?php

namespace Artwork\Modules\Project\Http\Middleware;

use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Project;
use Closure;
use Illuminate\Http\Request;

/**
 * Schreib-Endpunkte einer Tab-Komponente, deren Inhalte nicht als Komponentenwert gespeichert werden
 * (z. B. BI-Kennzahlen): dieselbe Regel wie canEditComponent im Frontend (ProjectPolicy::writeComponentType).
 * Schreibrecht im Projekt ist Grundvoraussetzung, die Bearbeiten-Einstellung der Komponente schränkt ein.
 */
class EnsureUserCanWriteProjectComponent
{
    public static function for(ProjectTabComponentEnum $type): string
    {
        return self::class . ':' . $type->value;
    }

    public function handle(Request $request, Closure $next, string $type): mixed
    {
        $user = $request->user();
        abort_unless((bool) $user, 401);

        $project = $request->route('project');
        abort_unless(
            $project instanceof Project
                && $user->can('writeComponentType', [$project, ProjectTabComponentEnum::from($type)]),
            403,
            'You do not have permission to edit this project component.'
        );

        return $next($request);
    }
}
