<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Project\Models\Project;
use Illuminate\Support\Carbon;

/**
 * Stichtag aus Terminen: Termintypen mit „Standardmäßig als Stichtag verwenden“ bestimmen den
 * Stichtag (`projects.budget_deadline`) ihres Projekts. Es zählt der früheste feste Termin eines
 * markierten Typs; geplante Termine bleiben außen vor. Gibt es keinen solchen Termin (mehr),
 * bleibt der zuletzt eingetragene Stichtag stehen und ist wieder von Hand änderbar.
 */
class ProjectBudgetDeadlineService
{
    /**
     * Datum (Y-m-d) des frühesten Stichtag-Termins im Projekt oder null.
     */
    public function deadlineFromEvents(int $projectId): ?string
    {
        $typeIds = $this->deadlineEventTypeIds();
        if ($typeIds === []) {
            return null;
        }

        $earliestStart = Event::query()
            ->where('project_id', $projectId)
            ->whereIn('event_type_id', $typeIds)
            ->where('is_planning', false)
            ->min('start_time');

        return $earliestStart ? Carbon::parse($earliestStart)->toDateString() : null;
    }

    /**
     * Der Stichtag ist gesperrt, solange ein Termin ihn vorgibt.
     */
    public function isDeterminedByEvents(Project $project): bool
    {
        return $this->deadlineFromEvents($project->id) !== null;
    }

    public function syncProject(int|string|null $projectId): void
    {
        if (!$projectId) {
            return;
        }

        $deadline = $this->deadlineFromEvents((int) $projectId);
        if ($deadline === null) {
            return;
        }

        $this->writeDeadline((int) $projectId, $deadline);
    }

    /**
     * Zieht alle Projekte nach, etwa nachdem ein Termintyp als Stichtag-Typ markiert wurde.
     */
    public function syncAllProjects(): void
    {
        $typeIds = $this->deadlineEventTypeIds();
        if ($typeIds === []) {
            return;
        }

        Event::query()
            ->whereNotNull('project_id')
            ->whereIn('event_type_id', $typeIds)
            ->where('is_planning', false)
            ->groupBy('project_id')
            ->selectRaw('project_id, MIN(start_time) as earliest_start')
            ->toBase()
            ->orderBy('project_id')
            ->each(function (object $row): void {
                $this->writeDeadline((int) $row->project_id, Carbon::parse($row->earliest_start)->toDateString());
            });
    }

    /**
     * Direkt in die Tabelle: Die Automatik soll weder Benachrichtigungen noch Modell-Ereignisse auslösen.
     */
    private function writeDeadline(int $projectId, string $deadline): void
    {
        Project::query()
            ->whereKey($projectId)
            ->where(static function ($query) use ($deadline): void {
                $query->whereNull('budget_deadline')->orWhere('budget_deadline', '!=', $deadline);
            })
            ->toBase()
            ->update(['budget_deadline' => $deadline]);
    }

    /**
     * @return array<int, int>
     */
    private function deadlineEventTypeIds(): array
    {
        return EventType::query()
            ->where('use_as_budget_deadline', true)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
