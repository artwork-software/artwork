<?php

namespace Artwork\Modules\Project\Policies;

use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Services\ProjectComponentVisibilityService;
use Artwork\Modules\Project\Services\ProjectDocumentPlacementService;
use Artwork\Modules\Project\Services\ProjectTabDocumentService;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProjectFilePolicy
{
    use HandlesAuthorization;

    public function __construct(
        private readonly ProjectComponentVisibilityService $projectComponentVisibilityService,
        private readonly ProjectTabDocumentService $projectTabDocumentService,
        private readonly ProjectDocumentPlacementService $placementService,
    ) {
    }

    public function view(User $user, ProjectFile $projectFile): bool
    {
        $project = $projectFile->project;

        // Check if user has access to the file
        $hasFileAccess = $projectFile->accessingUsers->contains($user->id);

        // Dateien gehören zu dem Tab, in dem sie hochgeladen wurden, und zu den Tabs der Upload-Bereiche, in denen
        // sie ausdrücklich angezeigt werden (visible_in): ohne Sicht auf einen dieser Tabs kein Zugriff, außer die
        // Datei wurde der Person ausdrücklich freigegeben (Admins via Gate::before).
        if ($projectFile->tab_id !== null && !$hasFileAccess && !$this->canSeeAnyTabOf($user, $projectFile)) {
            return false;
        }

        // Budget-Dokumente nur für Freigegebene mit Sicht auf die Budget-Informationen und Admins – sonst
        // wäre die Freigabe-Auswahl über "Alle Dokumente" und den Download wirkungslos.
        if (!$this->projectTabDocumentService->canSeeBudgetDocument($user, $projectFile)) {
            return false;
        }

        // Basis ist die Projektsicht (ProjectPolicy::view: "view/write projects", Team, Abteilungen) –
        // dieselbe Regel wie für die Dokumentlisten (CanViewProject); ausdrückliche Freigabe genügt auch.
        return $hasFileAccess || ($project !== null && $user->can('view', $project));
    }

    private function canSeeAnyTabOf(User $user, ProjectFile $projectFile): bool
    {
        foreach ($this->placementService->tabIdsOf($projectFile) as $tabId) {
            if ($this->projectComponentVisibilityService->canSeeTab($user, $tabId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Hochladen setzt Schreibrecht im Projekt voraus (ProjectPolicy::update, wie die Upload-Bereiche der
     * Dokumente-Komponenten im Frontend). Das globale Leserecht "view projects" reicht nicht. Budget-Dokumente
     * laden zusätzlich die Personen mit Budget-Rolle hoch (dieselbe Regel wie canManage). Team-Mitglieder behalten
     * das Hochladen wie bisher.
     */
    public function create(User $user, Project $project, ?int $tabId = null, bool $budgetDocument = false): bool
    {
        // Hochladen in einen Tab setzt Sicht auf diesen Tab voraus
        if ($tabId !== null && !$this->projectComponentVisibilityService->canSeeTab($user, $tabId)) {
            return false;
        }

        if ($user->can('update', $project)) {
            return true;
        }

        if (
            $budgetDocument && $tabId === null && (
                $user->can(PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value) ||
                $project->access_budget->contains('id', $user->id)
            )
        ) {
            return true;
        }

        // Team-Mitglieder ohne Schreibrecht wie bisher (zugewiesene Abteilungen deckt ProjectPolicy::update ab)
        return $project->users()->where('user_id', $user->id)->exists();
    }

    public function update(User $user, ProjectFile $projectFile): bool
    {
        return $this->view($user, $projectFile) && $this->canManage($user, $projectFile);
    }

    public function delete(User $user, ProjectFile $projectFile): bool
    {
        return $this->view($user, $projectFile) && $this->canManage($user, $projectFile);
    }

    public function forceDelete(User $user, ProjectFile $projectFile): bool
    {
        return $this->view($user, $projectFile) && $this->canManage($user, $projectFile);
    }

    /**
     * Ersetzen, Löschen und Freigabeliste ändern setzt Schreibrecht im Projekt voraus (ProjectPolicy::update –
     * dieselbe Basis wie die Löschen-Buttons der Dokumente-Komponenten). Leserecht oder eine Freigabe allein
     * reichen nicht. Budget-Dokumente pflegen zusätzlich die Personen mit Budget-Rolle (globale Budget-
     * Verwaltung, Budgetzugriff im Projekt): die Budget-Informationen bieten ihnen Bearbeiten/Löschen an.
     * Die Sicht auf das Budget-Dokument selbst (canSeeBudgetDocument) prüft view().
     */
    private function canManage(User $user, ProjectFile $projectFile): bool
    {
        $project = $projectFile->project;
        if ($project === null) {
            return false;
        }

        if ($user->can('update', $project)) {
            return true;
        }

        return $projectFile->is_budget_document && (
            $user->can(PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value) ||
            $project->access_budget->contains('id', $user->id)
        );
    }
}
