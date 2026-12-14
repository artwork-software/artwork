<?php

namespace Artwork\Modules\AiAssistant\Services;

use Artwork\Modules\AiAssistant\Contracts\ActionGuard;
use Artwork\Modules\AiAssistant\Contracts\BatchRecorder;
use Artwork\Modules\AiAssistant\DTOs\AiWriteConflictData;
use Artwork\Modules\AiAssistant\DTOs\AiWriteItemData;
use Artwork\Modules\AiAssistant\DTOs\AiWriteLinkData;
use Artwork\Modules\AiAssistant\DTOs\AiWritePreviewData;
use Artwork\Modules\AiAssistant\DTOs\AiWriteResultData;
use Artwork\Modules\AiAssistant\DTOs\AiWriteSummaryData;
use Artwork\Modules\AiAssistant\Support\AiText;
use Artwork\Modules\AiAssistant\Support\AiWriteIntent;
use Artwork\Modules\AiAssistant\Support\WebGuardScope;
use Artwork\Modules\Budget\Services\BudgetService;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectState;
use Artwork\Modules\Project\Services\ProjectService;
use Artwork\Modules\Project\Services\ProjectTeamService;
use Artwork\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * `POST /api/v1/ai/projects` — Werkzeug `create_project` (ai-project-create).
 *
 * Legt ein Projekt an wie `ProjectController::store()` in der Oberflaeche, beschraenkt auf das, was eine
 * Anfrage im Chat hergibt: Name, optional Projektstatus, Budget-Deadline und weitere Projektleitungen.
 * Recht wie dort: „Eigene Projekte anlegen und bearbeiten", „Projekte schreiben" oder „Projekte verwalten"
 * (sonst `missing_permission`, Ausfuehrung 403). Die anlegende Person kommt ohne „Projekte sehen" als
 * Projektleitung ins Team; weitere Leitungen nur, wenn sie Projektleitung werden duerfen
 * (`ProjectTeamService::allowedManagerIds`, sonst Hinweis `manager_skipped`). Danach Basis-Budget und die
 * schichtrelevanten Terminarten wie in der Oberflaeche. Ein sichtbares gleichnamiges Projekt ist ein Hinweis
 * (`project_name_exists`), kein Blocker. Undo legt das Projekt in den Papierkorb, solange es leer ist.
 */
class AiProjectCreateService
{
    public const TOOL_CREATE = 'create_project';

    public function __construct(
        private readonly ProjectService $projectService,
        private readonly ProjectTeamService $projectTeamService,
        private readonly BudgetService $budgetService,
        private readonly ActionGuard $actionGuard,
        private readonly BatchRecorder $batchRecorder,
    ) {
    }

    /**
     * @param list<int> $managerIds
     */
    public function create(
        User $user,
        string $name,
        ?int $stateId,
        ?string $budgetDeadline,
        array $managerIds,
        AiWriteIntent $intent
    ): AiWritePreviewData|AiWriteResultData {
        $allowed = self::mayCreate($user);
        $managers = array_values(array_diff($managerIds, [(int) $user->id]));
        $eligible = array_values(array_filter(
            $managers,
            fn (int $id): bool => $this->projectTeamService->mayBecomeManager($id)
        ));
        $item = $this->item($user, $name, $stateId, $budgetDeadline, $allowed, $eligible, $managers);
        $summary = new AiWriteSummaryData(self::TOOL_CREATE, 1, $item->conflicts === [] ? 0 : 1, $allowed ? 0 : 1);

        if ($intent->dryRun) {
            return new AiWritePreviewData(true, self::TOOL_CREATE, [$item], $summary);
        }

        abort_unless($allowed, Response::HTTP_FORBIDDEN);
        $this->actionGuard->assertExecutable($user, (string) $intent->actionId, self::TOOL_CREATE, $intent->args);

        DB::beginTransaction();

        try {
            $project = $this->createProject($user, $name, $stateId, $budgetDeadline, $eligible);

            $batch = $this->batchRecorder->record($user, self::TOOL_CREATE, [[
                'model_type' => Project::class,
                'model_id' => (int) $project->id,
                'action' => 'create',
                'before_state' => null,
            ]]);
            $this->actionGuard->complete($user, (string) $intent->actionId, $batch?->id);

            DB::commit();
        } catch (\Throwable $throwable) {
            DB::rollBack();

            throw $throwable;
        }

        $result = new AiWriteItemData('create', (int) $project->id, $item->label, null, $item->end, null, []);

        return new AiWriteResultData(
            dry_run: false,
            tool: self::TOOL_CREATE,
            batch_id: $batch?->id,
            undo_until: $batch?->undoUntil,
            ids: [(int) $project->id],
            items: [$result],
            links: [new AiWriteLinkData(id: (int) $project->id, url: route('projects.show.basic', $project->id))],
            summary: new AiWriteSummaryData(self::TOOL_CREATE, 1, 0, 0),
        );
    }

    /**
     * Dieselben Rechte wie `ProjectController::store()`.
     */
    public static function mayCreate(User $user): bool
    {
        return (bool) WebGuardScope::run(static fn (): bool => $user->canAny([
            PermissionEnum::ADD_EDIT_OWN_PROJECT->value,
            PermissionEnum::WRITE_PROJECTS->value,
            PermissionEnum::PROJECT_MANAGEMENT->value,
        ]));
    }

    /**
     * Wie `ProjectController::store()` ohne die Formularfelder, die der Chat nicht kennt.
     *
     * @param list<int> $managerIds bereits auf zulaessige Leitungen gefiltert, ohne die anlegende Person
     */
    private function createProject(
        User $user,
        string $name,
        ?int $stateId,
        ?string $budgetDeadline,
        array $managerIds
    ): Project {
        /** @var Project $project */
        $project = Project::query()->create([
            'name' => $name,
            'user_id' => $user->id,
            'marked_as_done' => false,
        ]);

        // Ohne „Projekte sehen" sähe die Person ihr eigenes Projekt sonst nicht (wie in der Oberflaeche).
        $seesAll = (bool) WebGuardScope::run(static fn (): bool => $user->can(PermissionEnum::PROJECT_VIEW->value));
        if (!$seesAll) {
            $this->projectService->attachUserToProject($project, (int) $user->id, true);
        }

        if ($managerIds !== []) {
            $this->projectService->attachManagementUsersWithoutSelf(
                $project,
                collect($this->projectTeamService->allowedManagerIds($project, $managerIds)),
                (int) $user->id
            );
        }

        $this->projectService->updateProject($project, [
            'name' => $name,
            'budget_deadline' => $budgetDeadline,
            'state' => $stateId,
            'marked_as_done' => false,
        ]);

        $this->budgetService->generateBasicBudgetValues($project);
        $project->shiftRelevantEventTypes()->sync(EventType::query()->where('relevant_for_shift', true)->pluck('id'));

        return $project;
    }

    /**
     * @param list<int> $eligible zulaessige weitere Leitungen
     * @param list<int> $managers gewuenschte weitere Leitungen
     */
    private function item(
        User $user,
        string $name,
        ?int $stateId,
        ?string $budgetDeadline,
        bool $allowed,
        array $eligible,
        array $managers
    ): AiWriteItemData {
        $conflicts = [];

        if (!$allowed) {
            $conflicts[] = new AiWriteConflictData(
                AiWriteConflictData::MISSING_PERMISSION,
                'Diese Person darf keine Projekte anlegen.',
                null
            );
        }

        $existing = Project::query()->visibleFor($user)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($existing !== null) {
            $conflicts[] = new AiWriteConflictData(
                AiWriteConflictData::PROJECT_NAME_EXISTS,
                AiText::truncate(
                    'Es gibt schon ein Projekt „' . $existing->name . '" — es wird ein weiteres angelegt.'
                ),
                null
            );
        }

        $skipped = array_diff($managers, $eligible);
        if ($skipped !== []) {
            $names = User::query()->whereIn('id', $skipped)->get()
                ->map(static fn (User $person): string => $person->getFullNameAttribute())->implode(', ');
            $conflicts[] = new AiWriteConflictData(
                AiWriteConflictData::MANAGER_SKIPPED,
                AiText::truncate('Kann keine Projektleitung werden und wird nicht eingetragen: ' . $names),
                null
            );
        }

        $managerNames = User::query()->whereIn('id', $eligible)->get()
            ->map(static fn (User $person): string => $person->getFullNameAttribute())->implode(', ');
        $state = $stateId === null ? null : ProjectState::query()->find($stateId)?->name;
        $timezone = (string) config('app.timezone');

        return new AiWriteItemData(
            action: 'create',
            id: null,
            label: AiText::truncate(
                'Projekt „' . $name . '"'
                . ($state === null ? '' : ', Status ' . $state)
                . ($budgetDeadline === null
                    ? ''
                    : ', Budget-Deadline ' . CarbonImmutable::parse($budgetDeadline)->format('d.m.Y'))
                . ($managerNames === '' ? '' : ', Leitung zusätzlich: ' . $managerNames)
            ),
            start: null,
            end: $budgetDeadline === null
                ? null
                : CarbonImmutable::parse($budgetDeadline, $timezone)->endOfDay()->toIso8601String(),
            room: null,
            conflicts: $conflicts,
        );
    }
}
