<?php

namespace Artwork\Modules\DocumentRequest\Services;

use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectCreateSettings;
use Artwork\Modules\User\Models\User;

/**
 * Automatische Zuweisung neuer Dokumentenanfragen: Ist in den Projekt-Einstellungen eine Projektrolle
 * hinterlegt und trägt im Projektteam genau eine aktive Person diese Rolle, erhält sie die Anfrage.
 * CRM-Kontakte im Team zählen nicht, bei keiner oder mehreren Personen bleibt die Anfrage unzugewiesen.
 */
class DocumentRequestAutoAssignService
{
    public function __construct(private readonly ProjectCreateSettings $projectCreateSettings)
    {
    }

    public function resolveAssigneeId(int|string|null $projectId): ?int
    {
        $roleId = $this->projectCreateSettings->document_request_auto_assign_role_id;
        if ($roleId === null || $projectId === null || $projectId === '') {
            return null;
        }

        $project = Project::query()->find((int) $projectId);
        if ($project === null) {
            return null;
        }

        $holders = $project->users()
            ->get()
            ->filter(static function (User $user) use ($roleId): bool {
                $roles = $user->pivot->roles ?? [];
                if (is_string($roles)) {
                    $roles = json_decode($roles, true);
                }

                return $user->deactivated_at === null
                    && is_array($roles)
                    && in_array((int) $roleId, array_map(intval(...), $roles), true);
            });

        return $holders->count() === 1 ? (int) $holders->first()->id : null;
    }
}
