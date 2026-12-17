<?php

namespace Artwork\Modules\DocumentRequest\Services;

use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectCreateSettings;
use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\User\Models\User;

/**
 * Automatische Zuweisung neuer Dokumentenanfragen: Ist in den Projekt-Einstellungen eine Projektrolle
 * hinterlegt und trägt im Projektteam genau eine aktive Person diese Rolle, erhält sie die Anfrage.
 * CRM-Kontakte im Team zählen nicht, bei keiner oder mehreren Personen bleibt die Anfrage unzugewiesen.
 * Das Fenster „Dokumentenanfrage anlegen“ trägt die Person als Vorschlag ins Feld „Person zuweisen“ ein;
 * wer den Vorschlag bewusst entfernt, legt die Anfrage ohne Zuweisung an (skip_auto_assign).
 */
class DocumentRequestAutoAssignService
{
    public function __construct(private readonly ProjectCreateSettings $projectCreateSettings)
    {
    }

    public function resolveAssigneeId(int|string|null $projectId): ?int
    {
        return $this->resolveAssignee($projectId)?->id;
    }

    /**
     * Vorschlag für das Feld „Person zuweisen“ beim Anlegen einer Dokumentenanfrage im Projekt.
     *
     * @return array{id: int, first_name: ?string, last_name: ?string, profile_photo_url: ?string,
     *     role_name: ?string}|null
     */
    public function suggestionFor(Project $project): ?array
    {
        $assignee = $this->resolveAssignee($project->id);
        if ($assignee === null) {
            return null;
        }

        return [
            'id' => (int) $assignee->id,
            'first_name' => $assignee->first_name,
            'last_name' => $assignee->last_name,
            'profile_photo_url' => $assignee->profile_photo_url,
            'role_name' => ProjectRole::query()
                ->whereKey($this->projectCreateSettings->document_request_auto_assign_role_id)
                ->value('name'),
        ];
    }

    public function resolveAssignee(int|string|null $projectId): ?User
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

        return $holders->count() === 1 ? $holders->first() : null;
    }
}
