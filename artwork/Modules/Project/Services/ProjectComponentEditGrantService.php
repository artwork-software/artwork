<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Project\Enum\ProjectTabComponentPermissionEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\DisclosureComponents;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\Models\ProjectTabSidebarTab;
use Artwork\Modules\Project\Models\SidebarTabComponent;
use Artwork\Modules\User\Models\User;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Schreibrechte an Projektkomponenten, die nicht vom Schreibrecht im einzelnen Projekt abhängen:
 * - Bearbeiten-Recht am Reiter: wer dort als Person oder über ein Team eingetragen ist, darf alle Komponenten
 *   des Reiters bearbeiten (Hauptbereich, Ordnerinhalte, Seitenleiste), auch wenn die Komponente das
 *   Bearbeiten sonst einschränkt.
 * - Option an der Komponente ("edit_without_project_write"): die dort genannten Bearbeiter:innen dürfen sie in
 *   jedem Projekt bearbeiten, das sie sehen dürfen.
 * Beides setzt voraus, dass die Person Reiter und Komponente sehen darf; den Projektzugriff prüft die
 * ProjectPolicy. Projektwerte hängen an Projekt und Komponente, nicht am Reiter: liegt eine Komponente in
 * mehreren Reitern, gilt das Reiter-Recht für die Komponente überall.
 *
 * Scoped (je Request/Job eine Instanz), damit die Listen je Person nur einmal geladen werden.
 */
#[Scoped]
class ProjectComponentEditGrantService
{
    /** @var array<int, Collection<int, int>> */
    private array $editableTabIdsByUser = [];

    /** @var array<int, Collection<int, int>> */
    private array $tabEditableComponentIdsByUser = [];

    public function __construct(private readonly ProjectComponentVisibilityService $visibilityService)
    {
    }

    /**
     * Reiter, an denen die Person das Bearbeiten-Recht hat und die sie sehen darf.
     *
     * @return Collection<int, int>
     */
    public function editableTabIds(User $user): Collection
    {
        return $this->editableTabIdsByUser[$user->id] ??= ProjectTab::query()
            ->without(['components', 'sidebarTabs'])
            ->where(function (Builder $query) use ($user): void {
                $query
                    ->whereHas('editingUsers', fn (Builder $users) => $users->where('users.id', $user->id))
                    ->orWhereHas(
                        'editingDepartments.users',
                        fn (Builder $users) => $users->where('users.id', $user->id)
                    );
            })
            ->pluck('id')
            ->intersect($this->visibilityService->visibleTabIds($user))
            ->values();
    }

    public function canEditTab(User $user, int $tabId): bool
    {
        return $this->editableTabIds($user)->contains($tabId);
    }

    /**
     * Komponenten, die in einem für die Person bearbeitbaren Reiter liegen.
     *
     * @return Collection<int, int>
     */
    public function tabEditableComponentIds(User $user): Collection
    {
        if (isset($this->tabEditableComponentIdsByUser[$user->id])) {
            return $this->tabEditableComponentIdsByUser[$user->id];
        }

        $tabIds = $this->editableTabIds($user);
        if ($tabIds->isEmpty()) {
            return $this->tabEditableComponentIdsByUser[$user->id] = collect();
        }

        $placed = ComponentInTab::query()
            ->without(['component', 'disclosureComponents'])
            ->whereIn('project_tab_id', $tabIds)
            ->pluck('component_id');
        // Ordnerinhalte hängen am Ordner (Komponente), nicht an der Platzierung
        $inFolders = $placed->isEmpty()
            ? collect()
            : DisclosureComponents::query()
                ->without(['component'])
                ->whereIn('disclosure_id', $placed)
                ->pluck('component_id');
        $inSidebars = SidebarTabComponent::query()
            ->without(['component'])
            ->whereIn(
                'project_tab_sidebar_id',
                ProjectTabSidebarTab::query()
                    ->without(['componentsInSidebar'])
                    ->whereIn('project_tab_id', $tabIds)
                    ->select('id')
            )
            ->pluck('component_id');

        return $this->tabEditableComponentIdsByUser[$user->id] = $placed
            ->merge($inFolders)
            ->merge($inSidebars)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * Darf die Person die Komponente unabhängig vom Schreibrecht im Projekt bearbeiten?
     */
    public function grantsEdit(User $user, Component $component): bool
    {
        if (!$this->visibilityService->canSeeComponent($user, $component)) {
            return false;
        }

        if ($this->tabEditableComponentIds($user)->contains((int) $component->id)) {
            return true;
        }

        return $this->namesAsEditorInAllProjects($user, $component);
    }

    /**
     * Komponenten, die die Person ohne Schreibrecht im Projekt bearbeiten darf: für die Projektseite, die
     * canEditComponent() im Frontend damit deckungsgleich zur ProjectPolicy hält.
     *
     * @return list<int>
     */
    public function directlyEditableComponentIds(User $user): array
    {
        $tabComponentIds = $this->tabEditableComponentIds($user);

        return Component::query()
            ->where(function (Builder $query) use ($tabComponentIds): void {
                $query->whereIn('id', $tabComponentIds)->orWhere('edit_without_project_write', true);
            })
            ->with(['users', 'departments.users:id'])
            ->get()
            ->filter(fn (Component $component): bool => $this->grantsEdit($user, $component))
            ->map(fn (Component $component): int => (int) $component->id)
            ->values()
            ->all();
    }

    /**
     * Die Option wirkt nur, wenn die Komponente ihre Bearbeiter:innen ausdrücklich nennt; bei "alle dürfen
     * bearbeiten" gäbe sie sonst jeder Person mit Projektzugriff Schreibrecht.
     */
    private function namesAsEditorInAllProjects(User $user, Component $component): bool
    {
        if (!$component->edit_without_project_write) {
            return false;
        }

        $namesEditors = in_array($component->permission_type, [
            ProjectTabComponentPermissionEnum::PERMISSION_TYPE_ALL_SEE_SOME_EDIT->value,
            ProjectTabComponentPermissionEnum::PERMISSION_TYPE_SOME_SEE_SOME_EDIT->value,
        ], true);

        return $namesEditors && $component->isEditableBy($user);
    }
}
