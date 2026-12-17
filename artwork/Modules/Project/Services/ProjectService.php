<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Budget\Services\BudgetCacheService;
use Artwork\Modules\Budget\Services\TableService;
use Artwork\Core\Carbon\Service\CarbonService;
use Artwork\Modules\Budget\Services\ColumnRelevanceService;
use Artwork\Modules\Change\Services\ChangeService;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Checklist\Services\ChecklistService;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Services\EventService;
use Artwork\Modules\Event\Services\EventCommentService;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Project\Enum\ProjectSortEnum;
use Artwork\Modules\Project\Models\Comment;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Policies\ProjectPolicy;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Repositories\ProjectRepository;
use Artwork\Modules\Project\Services\ProjectTabService;
use Artwork\Modules\Shift\Services\ShiftFreelancerService;
use Artwork\Modules\Shift\Services\ShiftService;
use Artwork\Modules\Shift\Services\ShiftServiceProviderService;
use Artwork\Modules\Shift\Services\ShiftsQualificationsService;
use Artwork\Modules\Shift\Services\ShiftUserService;
use Artwork\Modules\Event\Services\SubEventService;
use Artwork\Modules\Task\Services\TaskService;
use Artwork\Modules\Ticketing\Services\TicketingProductionService;
use Artwork\Modules\Timeline\Services\TimelineService;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Models\UserCalendarSettings;
use Artwork\Modules\User\Models\UserDailyViewCalendarSettings;
use Artwork\Modules\User\Models\UserShiftPlanDailySettings;
use Artwork\Modules\User\Models\UserShiftPlanSettings;
use Artwork\Modules\User\Services\UserService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProjectService
{
    public function __construct(
        private readonly ProjectRepository $projectRepository,
        private readonly EventService $eventService,
        private readonly UserService $userService,
        private readonly CarbonService $carbonService,
        private readonly ProjectTeamNotificationService $projectTeamNotificationService,
        private readonly TicketingProductionService $ticketingProductionService,
        private readonly BudgetCacheService $budgetCacheService,
    ) {
    }

    public function isManagerForProject(User $user, Project $project): bool
    {
        return $this->projectRepository->findManagers($project)->contains($user);
    }

    public function getProjectByCostCenter(string $costCenter): Project|null
    {
        return $this->projectRepository->getProjectByCostCenter($costCenter);
    }

    //phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh, Generic.Metrics.NestingLevel.TooHigh
    public function getProjects(
        string $search = '',
        ?ProjectSortEnum $sortEnum = null,
        ?IlluminateCollection $projectStateIds = null,
        ?IlluminateCollection $projectFilters = null,
        array $classificationFilters = [],
    ): \Laravel\Scout\Builder|Builder {
        $useSort = !is_null($sortEnum);

        $builder = $this->projectRepository->getProjectQuery($search);

        $builderCallback = function (
            Builder $builder
        ) use (
            $search,
            $useSort,
            $sortEnum,
            $projectFilters,
            $projectStateIds,
            $classificationFilters
        ): Builder {
            return $builder->with([
                'access_budget' => function ($query): void {
                    $query->without(['calendar_settings', 'calendarAbo', 'shiftCalendarAbo', 'vacations']);
                },
                'categories',
                'genres',
                'sectors',
                'costCenter',
                'groups',
                'managerUsers' => function ($query): void {
                    $query->without(['calendar_settings', 'calendarAbo', 'shiftCalendarAbo', 'vacations']);
                },
                'users' => function ($query): void {
                    $query->without(['calendar_settings', 'calendarAbo', 'shiftCalendarAbo', 'vacations']);
                },
                'writeUsers' => function ($query): void {
                    $query->without(['calendar_settings', 'calendarAbo', 'shiftCalendarAbo', 'vacations']);
                },
                'status',
                'delete_permission_users' => function ($query): void {
                    $query->without(['calendar_settings', 'calendarAbo', 'shiftCalendarAbo', 'vacations']);
                },
                // Keine events-/BI-Relationen hier eager laden: dieser Query paginiert die
                // Projektübersicht, und alles Geladene landet im Inertia-Payload. Bei Projekten
                // mit vielen Terminen sprengt das memory_limit und das Firefox-history.state-Limit.
                // Der BI-Baustein lädt sich seine Relationen selbst (ProjectController::mapProjectsToComponents)
                // und entfernt sie vor der Serialisierung wieder.
            ])
                /** @todo für Jason:
                 * search muss raus wenn das mit Meilisearch klappt
                 */
                ->tap(fn(Builder $builder) => $this->projectRepository->applyOverviewSearch($builder, $search))
                ->when(
                    $useSort,
                    function (Builder $builder) use ($sortEnum): void {
                        switch ($sortEnum) {
                            case ProjectSortEnum::ALPHABETICALLY_ASCENDING:
                            case ProjectSortEnum::ALPHABETICALLY_DESCENDING:
                                $builder->orderBy($sortEnum->mapToColumn(), $sortEnum->mapToDirection());
                                break;
                            case ProjectSortEnum::CHRONOLOGICALLY_ASCENDING:
                            case ProjectSortEnum::CHRONOLOGICALLY_DESCENDING:
                                $columns = $sortEnum->mapToColumn();
                                $dir = $sortEnum->mapToDirection();

                                // Projekte ohne Termine (Zeitraum "Keine Einträge") liefern in der
                                // Sortier-Subquery NULL und würden bei ASC vor allen datierten
                                // Projekten landen — unabhängig von der Richtung ans Ende sortieren.
                                $nullsLastSubQuery = $this->eventService
                                    ->getOrderBySubQueryBuilder($columns[0], 'asc');
                                $builder->orderByRaw(
                                    '(' . $nullsLastSubQuery->toSql() . ') IS NULL',
                                    $nullsLastSubQuery->getBindings()
                                );

                                $builder->orderBy(
                                    //order by no. 1: start time (get always first event)
                                    $this->eventService->getOrderBySubQueryBuilder($columns[0], 'asc'),
                                    $dir
                                );
                                $builder->orderBy(
                                    //order by no. 2: end time (get always latest event)
                                    $this->eventService->getOrderBySubQueryBuilder($columns[1], 'desc'),
                                    $dir
                                );
                                break;
                        }
                    }
                )
                ->when(
                    !$useSort,
                    function (Builder $builder): void {
                        $builder->orderBy('id', 'DESC');
                    }
                )
                ->when(
                    $projectStateIds?->isNotEmpty(),
                    function (Builder $builder) use ($projectStateIds): void {
                        $builder->whereIn('state', $projectStateIds);
                    }
                )
                ->tap(fn (Builder $builder) => $this->applyClassificationFilters($builder, $classificationFilters))
                // Apply "Show only my projects" filter separately with AND logic
                ->when(
                    $projectFilters?->contains('showOnlyMyProjects'),
                    function (Builder $builder): void {
                        $userId = $this->userService->getAuthUserId();
                        // Only show projects where the auth user is part of the project team.
                        // The creator (user_id) must be ignored completely for this filter.
                        $builder->whereHas('users', function ($query) use ($userId): void {
                            $query->where('user_id', $userId);
                        });
                    }
                )
                // Only show productions that actually carry BI key figures
                ->when(
                    $projectFilters?->contains('showOnlyWithBiData'),
                    function (Builder $builder): void {
                        $builder->where(function (Builder $query): void {
                            $query->whereHas('biData', function (Builder $biQuery): void {
                                $biQuery->whereNotNull('visitors_total')
                                    ->orWhereNotNull('sold_tickets_total')
                                    ->orWhereNotNull('revenue_total');
                            })->orWhereHas('biEventData');
                        });
                    }
                )
                // Apply project type filters (groups/non-groups)
                ->when(
                    $projectFilters?->isNotEmpty(),
                    function (Builder $builder) use ($projectFilters): void {
                        // Handle project type filters (groups/non-groups) with OR logic
                        $builder->where(function (Builder $builder) use ($projectFilters): void {
                            $hasProjectTypeFilter = false;

                            if ($projectFilters->contains('showProjectGroups')) {
                                $builder->orWhere('is_group', 1);
                                $hasProjectTypeFilter = true;
                            }

                            if ($projectFilters->contains('showProjects')) {
                                $builder->orWhere('is_group', 0);
                                $hasProjectTypeFilter = true;
                            }

                            // If neither project type filter is active, show both projects and project groups
                            if (!$hasProjectTypeFilter) {
                                $builder->whereRaw('1 = 1');
                            }
                        });

                        // Handle time filters with same logic as type filters:
                        // Only filter when at least one time filter is active
                        $hasExpiredFilter = $projectFilters->contains('showExpiredProjects');
                        $hasFutureFilter = $projectFilters->contains('showFutureProjects');

                        if ($hasExpiredFilter || $hasFutureFilter) {
                            $todayMidnight = $this->carbonService->getTodayMidnight();

                            $builder->where(function (Builder $builder) use (
                                $hasExpiredFilter,
                                $hasFutureFilter,
                                $todayMidnight,
                                $projectFilters
                            ): void {
                                if ($hasExpiredFilter && $hasFutureFilter) {
                                    // Both active: show all projects (no time restriction)
                                    $builder->whereRaw('1 = 1');
                                } elseif ($hasExpiredFilter) {
                                    // Only expired: show projects with past events
                                    $builder->whereHas('events', function (Builder $query) use ($todayMidnight): void {
                                        $query->where('start_time', '<', $todayMidnight);
                                    });
                                    if (!$projectFilters->contains('hideProjectsWithoutEvents')) {
                                        $builder->orWhereDoesntHave('events');
                                    }
                                } elseif ($hasFutureFilter) {
                                    // Only future: show projects with future events
                                    $builder->whereHas('events', function (Builder $query) use ($todayMidnight): void {
                                        $query->where(function (Builder $q) use ($todayMidnight): void {
                                            $q->where('start_time', '>=', $todayMidnight)
                                              ->orWhere('end_time', '>=', $todayMidnight);
                                        });
                                    });
                                    if (!$projectFilters->contains('hideProjectsWithoutEvents')) {
                                        $builder->orWhereDoesntHave('events');
                                    }
                                }
                            });
                        }

                        // Handle hideProjectsWithoutEvents filter - when checked, exclude projects without events
                        if ($projectFilters->contains('hideProjectsWithoutEvents')) {
                            // Only show projects that have at least one event
                            if (!$hasExpiredFilter && !$hasFutureFilter) {
                                $builder->whereHas('events');
                            }
                        }

                        // Handle showOnlyProjectsWithoutGroup filter - when true,
                        // exclude project groups and projects with assigned groups
                        if ($projectFilters->contains('showOnlyProjectsWithoutGroup')) {
                            $builder->where('is_group', 0) // Exclude project groups
                                   ->whereDoesntHave('groups'); // Exclude projects that have a group assigned
                        }
                    }
                )
                // Gepinnte Projekte stehen immer in der eigenen Pinned-Sektion (bei aktiver Suche
                // auf die Treffer gefiltert) und werden deshalb aus der Liste ausgeschlossen. So
                // greifen Übersichtsfilter und Paginierung nicht auf Pins — ein gepinntes Projekt,
                // das zur Suche passt, ist immer zu sehen.
                ->where(function (Builder $builder): void {
                    $builder->whereJsonDoesntContain('pinned_by_users', Auth::id())
                        ->orWhereNull('pinned_by_users');
                })
                ->without(['shiftRelevantEventTypes']);
        };

        /** @todo für Jason:
         * Das interne Scout Eloquent query wird hier richtig durch den Callback gejagt aber
         * die Models die am Ende von Meilisearch rauspurzeln ignorieren das order by
         * Meilisearch wird ausschließlich für die volltextsuche verwendet
         * diese wurde erstmal auf die inperformante like suche umgebaut
         *
         * Ergebnis ist, dass die Models einfach nicht sortiert sind, die Filterungen funktionieren aber
         */
//        if ($builder instanceof \Laravel\Scout\Builder) {
//            $builder = $builder->query(function ($query) use ($builderCallback) {
//                return $builderCallback($query);
//            });
//        } else {
//            $builder = $builderCallback($builder);
//        }

        return $builderCallback($builder);
    }

    /**
     * Filter der Projektübersicht nach Kategorie, Genre und Bereich. Jeder Filter steht für sich:
     * innerhalb eines Filters genügt einer der gewählten Werte, mehrere Filter müssen alle zutreffen.
     *
     * @param array{category_ids?: array<int, int>, genre_ids?: array<int, int>, sector_ids?: array<int, int>} $filters
     */
    private function applyClassificationFilters(Builder $builder, array $filters): void
    {
        $relations = ['category_ids' => 'categories', 'genre_ids' => 'genres', 'sector_ids' => 'sectors'];

        foreach ($relations as $key => $relation) {
            $ids = array_values(array_filter(array_map('intval', $filters[$key] ?? [])));
            if ($ids === []) {
                continue;
            }

            $builder->whereHas($relation, fn (Builder $query) => $query->whereKey($ids));
        }
    }

    public function paginateProjects(
        string $search = '',
        int $perPage = 10,
        ?ProjectSortEnum $sortEnum = null,
        ?IlluminateCollection $projectStateIds = null,
        ?IlluminateCollection $projectFilters = null,
        array $classificationFilters = [],
    ): LengthAwarePaginator {
        $projectQuery = $this->getProjects(
            $search,
            $sortEnum,
            $projectStateIds,
            // Collection::filter liefert (Wert, Schlüssel): nur aktivierte Filter (true) durchlassen.
            // Vorher wurde auf den Schlüssel geprüft, dadurch griff auch ein gespeichertes
            // `showOnlyWithBiData => false` (Standardwerte beim ersten Aufruf) als aktiver Filter.
            $projectFilters->filter(fn ($enabled) => (bool) $enabled)->keys(),
            $classificationFilters
        );
        return $projectQuery->paginate($perPage);
    }

    /**
     * Vorheriges und nächstes Projekt in der Reihenfolge der Projektübersicht der Person:
     * erst die angepinnten Projekte, dann die Liste mit gespeicherter Sortierung und Filtern.
     * Projekte, die die Person nicht öffnen darf, werden übersprungen. Steht das Projekt selbst
     * nicht in der Übersicht (weggefiltert), gibt es keine Nachbarn.
     *
     * @param IlluminateCollection<int, int>|null $projectStateIds
     * @param IlluminateCollection<string, bool>|null $projectFilters
     * @param array{category_ids?: array<int, int>, genre_ids?: array<int, int>, sector_ids?: array<int, int>} $classificationFilters
     * @return array{previous: int|null, next: int|null}
     */
    public function getNeighborProjectIds(
        Project $project,
        User $user,
        ?ProjectSortEnum $sortEnum = null,
        ?IlluminateCollection $projectStateIds = null,
        ?IlluminateCollection $projectFilters = null,
        array $classificationFilters = [],
    ): array {
        $listQuery = $this->getProjects(
            '',
            $sortEnum,
            $projectStateIds,
            ($projectFilters ?? new IlluminateCollection())->filter(fn ($enabled) => (bool) $enabled)->keys(),
            $classificationFilters
        );

        $orderedIds = $this->projectRepository->pinnedProjectIds($user->id)
            ->concat($listQuery->setEagerLoads([])->pluck('projects.id'))
            ->map(fn ($id) => (int) $id)
            ->values();

        $position = $orderedIds->search($project->id);
        if ($position === false) {
            return ['previous' => null, 'next' => null];
        }

        $canEnterAllProjects = collect(ProjectPolicy::GLOBAL_ENTER_PERMISSIONS)
            ->contains(fn (string $permission) => $user->can($permission));

        if (!$canEnterAllProjects) {
            $enterableIds = Project::query()
                ->whereIn('id', $orderedIds)
                ->where(function (Builder $query) use ($user): void {
                    $query
                        ->whereHas('users', fn ($userQuery) => $userQuery->whereKey($user->id))
                        ->orWhereHas('departments.users', fn ($userQuery) => $userQuery->whereKey($user->id));
                })
                ->pluck('id')
                ->push($project->id)
                ->flip();

            $orderedIds = $orderedIds->filter(fn (int $id) => $enterableIds->has($id))->values();
            $position = $orderedIds->search($project->id);
        }

        return [
            'previous' => $orderedIds->get($position - 1),
            'next' => $orderedIds->get($position + 1),
        ];
    }

    public function getProjectGroups(): Collection
    {
        return $this->projectRepository->getProjectGroups();
    }

    public function pin(Project $project): bool
    {
        $user = Auth::user();
        $pinnedByUsers = $project->pinned_by_users;

        if (is_null($pinnedByUsers)) {
            $pinnedByUsers = [];
        }
        if (in_array($user->id, $pinnedByUsers)) {
            $userIndex = array_search($user->id, $pinnedByUsers);
            array_splice($pinnedByUsers, $userIndex, 1);
        } else {
            $pinnedByUsers[] = $user->id;
        }
        return $project->update(['pinned_by_users' => $pinnedByUsers]);
    }

    public function getUsersForProject($project): Collection
    {
        return $this->projectRepository->findUsers($project);
    }

    public function findById(int $id): Project
    {
        return $this->projectRepository->findOrFail($id);
    }

    /**
     * Projekt des Projektmodus (Zeitraum) einer Kalender-/Dienstplan-Einstellung.
     * Verweist die Einstellung auf ein gelöschtes Projekt (Papierkorb oder endgültig), wird der Projektmodus
     * zurückgesetzt statt einen 404 zu werfen — sonst sperrt ein gelöschtes Projekt
     * den User dauerhaft aus Kalender/Planungskalender aus.
     */
    public function resolveTimePeriodProject(
        // phpcs:ignore Generic.Files.LineLength.TooLong -- Union-Typ ohne Alias nicht umbrechbar
        UserCalendarSettings|UserDailyViewCalendarSettings|UserShiftPlanSettings|UserShiftPlanDailySettings $settings
    ): ?Project {
        $projectId = (int) $settings->getAttribute('time_period_project_id');

        /** @var Project|null $project */
        $project = $projectId > 0 ? $this->projectRepository->find($projectId) : null;
        // Repository-Query umgeht Global Scopes → Papierkorb-Projekte explizit ausschließen
        if ($project?->trashed()) {
            $project = null;
        }

        if ($project === null && ($projectId > 0 || $settings->getAttribute('use_project_time_period'))) {
            $settings->forceFill(['use_project_time_period' => false, 'time_period_project_id' => 0])->save();
        }

        return $project;
    }

    public function save(Project $project): Project
    {
        /** @var Project $project */
        $project = $this->projectRepository->save($project);

        return $project;
    }

    /**
     * Legt das Projekt samt Inhalten in den Papierkorb. Das Projekt geht zuerst in den Papierkorb (im Normalfall
     * schon durch den Controller) und behält diesen Zeitpunkt: Er markiert den Beginn der Kaskade, alles danach
     * Gelöschte gehört dazu und kommt beim Wiederherstellen zurück.
     */
    public function softDelete(
        Project $project,
        ShiftsQualificationsService $shiftsQualificationsService,
        ShiftUserService $shiftUserService,
        ShiftFreelancerService $shiftFreelancerService,
        ShiftServiceProviderService $shiftServiceProviderService,
        ChangeService $changeService,
        CommentService $commentService,
        ChecklistService $checklistService,
        ProjectFileService $projectFileService,
        EventService $eventService,
        EventCommentService $eventCommentService,
        TimelineService $timelineService,
        ShiftService $shiftService,
        SubEventService $subEventService,
        NotificationService $notificationService,
        ProjectTabService $projectTabService,
        TaskService $taskService
    ): bool {
        if (!$project->trashed()) {
            $project->delete();
        }

        $projectFileService->deleteAll($project->project_files);
        $eventService->deleteAll(
            $project->events,
            $shiftsQualificationsService,
            $shiftUserService,
            $shiftFreelancerService,
            $shiftServiceProviderService,
            $changeService,
            $eventCommentService,
            $timelineService,
            $shiftService,
            $subEventService,
            $notificationService,
            $projectTabService,
            // Project deletion sends one consolidated notification instead of per-event ones.
            sendPerEventNotifications: false
        );
        $checklistService->deleteAll($project->checklists, $taskService);
        $projectFileService->deleteAll($project->project_files);
        $commentService->deleteAll($project->comments, $changeService);

        $table = $project->table;
        if ($table) {
            $mainPositions = $table->mainPositions()->get();
            foreach ($mainPositions as $mainPosition) {
                $subPositions = $mainPosition->subPositions()->get();
                foreach ($subPositions as $subPosition) {
                    $subPositionRows = $subPosition->subPositionRows()->get();
                    foreach ($subPositionRows as $subPositionRow) {
                        $cells = $subPositionRow->cells()->get();
                        $comments = $subPositionRow->comments()->get();
                        foreach ($comments as $comment) {
                            $comment->delete();
                        }
                        foreach ($cells as $cell) {
                            $cell->comments()->delete();
                            $cell->calculations()->delete();
                            $cell->delete();
                        }
                        $subPositionRow->delete();
                    }
                    $subPosition->verified()->delete();
                    $subPosition->subPositionSumDetails()->delete();
                    $subPosition->delete();
                }
                $mainPosition->verified()->delete();
                $mainPosition->mainPositionSumDetails()->delete();
                $mainPosition->delete();
            }
            $columns = $table->columns()->get();
            foreach ($columns as $column) {
                $budgetSumDetails = $column->budgetSumDetails()->get();
                foreach ($budgetSumDetails as $budgetSumDetail) {
                    $budgetSumDetail->comments()->delete();
                    $budgetSumDetail->delete();
                }
                $column->delete();
            }
            $table->delete();
        }

        $project->contracts()->delete();

        $this->updateShiftRelevanteEventTypesForSoftDelete($project, now());

        $this->updateShiftContact($project, now());

        $this->updateMoneySources($project, now());

        return $project->trashed();
    }

    public function forceDelete(
        Project $project,
        CommentService $commentService,
        ChecklistService $checklistService,
        EventService $eventService,
        ProjectFileService $projectFileService,
        EventCommentService $eventCommentService,
        TimelineService $timelineService,
        ShiftService $shiftService,
        SubEventService $subEventService,
        NotificationService $notificationService,
        TaskService $taskService
    ): bool {
        // detach the shift relevant event types from the pivot table
        $this->deleteShiftRelevanteEventTypes($project);

        // detach the shift contact users from the pivot table
        $this->deleteShiftContact($project);

        // detach the money sources from the pivot table
        $this->deleteMoneySources($project);

        $checkLists = Checklist::onlyTrashed()->where('project_id', $project->id)->get();

        // force delete the checklists and their tasks
        $checklistService->forceDeleteAll($checkLists, $taskService);

        // force delete the events and their shifts — inkl. der Termine, die beim Löschen des Projekts
        // in den Papierkorb gelegt wurden (sonst blieben sie mit project_id = NULL verwaist zurück)
        $eventService->forceDeleteAll(
            $project->events()->withTrashed()->get(),
            $eventCommentService,
            $timelineService,
            $shiftService,
            $subEventService,
            $notificationService
        );

        // force delete the project files (auch Dateien im Papierkorb)
        $projectFileService->forceDeleteAll($project->project_files()->withTrashed()->get());

        // force delete the comments
        $comments = Comment::onlyTrashed()->where('project_id', $project->id)->get();
        $commentService->forceDeleteAll($comments);

        // Budgettabelle endgültig löschen — auch eine bereits weich gelöschte (die frühere Kaskade lief nur
        // über nicht gelöschte Kinder und ließ Positionen/Zellen als Datenleichen zurück)
        $table = $project->table()->withTrashed()->first();
        if ($table) {
            app()->call([app(TableService::class), 'forceDelete'], ['table' => $table]);
        }

        $this->ticketingProductionService->deleteFilesOf($project);

        // force delete the project
        return $project->forceDelete();
    }

    public function restore(
        Project $project,
        ShiftsQualificationsService $shiftsQualificationsService,
        CommentService $commentService,
        ChecklistService $checklistService,
        ProjectFileService $projectFileService,
        EventService $eventService,
        ChangeService $changeService,
        EventCommentService $eventCommentService,
        TimelineService $timelineService,
        ShiftService $shiftService,
        SubEventService $subEventService,
        TaskService $taskService
    ): bool {
        // Nur zurückholen, was ZUSAMMEN mit dem Projekt in den Papierkorb ging: vorher einzeln gelöschte Dateien,
        // Kommentare, Checklisten und Aufgaben bleiben gelöscht. Die Kaskade beginnt mit dem Löschzeitpunkt des
        // Projekts und läuft danach (siehe softDelete und SoftDeleteProjectJob).
        $deletedAt = $project->getAttribute($project->getDeletedAtColumn());
        $cascadeStartedAt = $deletedAt instanceof CarbonInterface ? $deletedAt->copy() : null;
        $trashedWithProject = static fn (Builder $query): Builder => $query
            ->where('project_id', $project->id)
            ->when(
                $cascadeStartedAt !== null,
                static fn (Builder $query): Builder => $query->where('deleted_at', '>=', $cascadeStartedAt)
            );

        // restore
        $project->restore();

        // restore events
        $eventService->restoreAll(
            $project->events()->with(['shifts'])->onlyTrashed()->get(),
            $shiftsQualificationsService,
            $changeService,
            $eventCommentService,
            $timelineService,
            $shiftService,
            $subEventService
        );

        // restore checklists and their tasks
        $checklistService->restoreAll(
            $trashedWithProject(Checklist::onlyTrashed())->get(),
            $taskService,
            $cascadeStartedAt
        );

        $table = $project->table()->onlyTrashed()->first();
        if ($table) {
            $table->restore();
            $columns = $table->columns()->onlyTrashed()->get();
            foreach ($columns as $column) {
                $column->restore();
                $budgetSumDetails = $column->budgetSumDetails()->onlyTrashed()->get();
                foreach ($budgetSumDetails as $budgetSumDetail) {
                    $budgetSumDetail->comments()->restore();
                    $budgetSumDetail->restore();
                }
            }
            // Wiederhergestellte Spalten können noch ein veraltetes Flag tragen —
            // Invariante "genau eine budgetrelevante Spalte" reparieren.
            app(ColumnRelevanceService::class)->ensureSingleRelevantColumn($table);
            // Soft delete the budget
            $mainPositions = $table->mainPositions()->onlyTrashed()->get();
            foreach ($mainPositions as $mainPosition) {
                $mainPosition->restore();
                $subPositions = $mainPosition->subPositions()->onlyTrashed()->get();
                foreach ($subPositions as $subPosition) {
                    $subPosition->restore();
                    $subPositionRows = $subPosition->subPositionRows()->onlyTrashed()->get();
                    foreach ($subPositionRows as $subPositionRow) {
                        $subPositionRow->restore();
                        $cells = $subPositionRow->cells()->onlyTrashed()->get();
                        $comments = $subPositionRow->comments()->onlyTrashed()->get();
                        foreach ($comments as $comment) {
                            $comment->restore();
                        }
                        foreach ($cells as $cell) {
                            $cell->restore();
                            $cell->comments()->restore();
                            $cell->calculations()->restore();
                        }
                    }
                    $subPosition->verified()->restore();
                    $subPosition->subPositionSumDetails()->restore();
                }
                $mainPosition->verified()->restore();
                $mainPosition->mainPositionSumDetails()->restore();
            }
        }

        // restore the comments
        $commentService->restoreAll($trashedWithProject(Comment::onlyTrashed())->get());

        // restore the project files
        $projectFileService->restoreAll($trashedWithProject(ProjectFile::onlyTrashed())->get());

        // restore the contracts
        $project->contracts()->restore();

        // restore the shift relevant event types form the pivot table
        // (project_shift_relevant_event_types) use the deleted_at column without
        // detaching because we need it to restore the project

        $this->updateShiftRelevanteEventTypesForSoftDelete($project, null);

        $this->updateShiftContact($project, null);

        $this->updateMoneySources($project, null);


        return true;
    }

    public function getAll(array $with = []): Collection
    {
        return $this->projectRepository->getAll($with);
    }

    public function getByName(string $query): Collection
    {
        return $this->projectRepository->getByName($query);
    }

    public function getNonProjectGroupByName(string $query): ?Project
    {
        return $this->projectRepository->getByName($query)->where('is_group', '=', false)->first();
    }

    public function getProjectGroupByName(string $name): ?Project
    {
        return $this->projectRepository
            ->getByName($name)
            ->where('is_group', '=', true)
            ->first();
    }

    public function updateShiftContact(Project $project, $time): void
    {
        $project->shift_contact()
            ->updateExistingPivot(
                $project->shift_contact()
                    ->get()
                    ->pluck('id')
                    ->toArray(),
                ['deleted_at' => $time]
            );
    }

    private function updateShiftRelevanteEventTypesForSoftDelete(Project $project, $time): void
    {
        $project->shiftRelevantEventTypes()
            ->updateExistingPivot(
                $project->shiftRelevantEventTypes()
                    ->get()
                    ->pluck('id')
                    ->toArray(),
                ['deleted_at' => $time]
            );
    }

    private function deleteShiftRelevanteEventTypes(Project $project): void
    {
        $project->shiftRelevantEventTypes()->detach();
    }

    private function deleteShiftContact(Project $project): void
    {
        $project->shift_contact()->detach();
    }

    private function updateMoneySources(Project $project, $time): void
    {
        $project->moneySources()
            ->updateExistingPivot(
                $project->moneySources()
                    ->get()
                    ->pluck('id')
                    ->toArray(),
                ['deleted_at' => $time]
            );
    }

    private function deleteMoneySources(Project $project): void
    {
        $project->moneySources()->detach();
    }

    /**
     * @throws ModelNotFoundException
     */
    public function getFirstEventInProject(int|Project $project, ?User $viewer = null): Event|null
    {
        return $this->projectRepository->getFirstEvent($project, $viewer);
    }

    /**
     * @throws ModelNotFoundException
     */
    public function getLastEventInProject(int|Project $project, ?User $viewer = null): Event|null
    {
        return $this->projectRepository->getLastEvent($project, $viewer);
    }

    /**
     * @throws ModelNotFoundException
     */
    public function getLatestEndingEventInProject(int|Project $project, ?User $viewer = null): Event|null
    {
        return $this->projectRepository->getLatestEndingEvent($project, $viewer);
    }

    public function associateProjectWithGroup(Project $project, Project $projectGroup): void
    {
        $project->groups()->attach($projectGroup->id);
        $project->save();
        $this->budgetCacheService->forgetAfterGroupMembershipChange([$projectGroup->id], [$project->id]);

        // Update is_group flag of the project group to true
        if (!$projectGroup->is_group) {
            $projectGroup->is_group = true;
            $projectGroup->save();
        }

        // Ensure the project has exactly one budget-relevant column
        $table = $project->table()->first();
        if ($table) {
            app(ColumnRelevanceService::class)->ensureSingleRelevantColumn($table);
        }
    }

    public function scoutSearch(string $query): \Laravel\Scout\Builder
    {
        return $this->projectRepository->scoutSearch($query);
    }

    public function searchProjectsByNameOrArtists(string $search): Collection
    {
        return $this->projectRepository->searchByNameOrArtists($search);
    }

    /**
     * Verknüpft CRM-Kontakte vom Typ Künstler*in mit dem Projekt.
     * IDs anderer Kontakttypen werden verworfen.
     *
     * @param array<int|string> $crmContactIds
     */
    public function syncCrmArtistContacts(Project $project, array $crmContactIds): void
    {
        $project->crmContacts()->sync($this->filterArtistCrmContactIds($crmContactIds));
        app(ProjectArtistService::class)->refresh($project->id);
    }

    /**
     * @param array<int|string> $crmContactIds
     * @return array<int>
     */
    private function filterArtistCrmContactIds(array $crmContactIds): array
    {
        if ($crmContactIds === []) {
            return [];
        }

        return CrmContact::query()
            ->whereIn('id', $crmContactIds)
            ->whereHas(
                'contactType',
                fn($query) => $query->where('slug', CrmSystemContactTypeEnum::ARTIST->value)
            )
            ->pluck('id')
            ->all();
    }

    public function pinnedProjects(int $userId, string $search = ''): Collection
    {
        return $this->projectRepository->pinnedProjects($userId, $search);
    }

    public function attachManagementUsersWithoutSelf(Project $project, IlluminateCollection $userIds, int $authId): void
    {
        $usersToAttach = $userIds->filter(fn($user) => $user !== $authId)
            ->mapWithKeys(fn($user) => [$user => [
                'access_budget' => false,
                'is_manager' => true,
                'can_write' => true,
                'delete_permission' => false
            ]]);

        $project->users()->attach($usersToAttach);

        $this->projectTeamNotificationService->notifyAddedToTeam($project, $usersToAttach->keys(), true);
    }

    public function attachManagementUsers(Project $project, array $userIds): void
    {
        $usersToAttach = collect($userIds)
            ->mapWithKeys(fn($user) => [$user => [
                'access_budget' => false,
                'is_manager' => true,
                'can_write' => true,
                'delete_permission' => false
            ]]);

        $project->users()->attach($usersToAttach);
    }

    public function attachUserToProject(Project $project, int $userId, bool $isManager): void
    {
        $project->users()->attach($userId, [
            'access_budget' => false,
            'is_manager' => $isManager,
            'can_write' => true,
            'delete_permission' => false
        ]);
    }

    public function syncCategories(
        Project $project,
        IlluminateCollection $categories,
        ?int $mainCategoryId = null
    ): void {
        $syncData = $this->buildSyncDataWithMain($categories, $mainCategoryId, 'category_project');
        $project->categories()->sync($syncData);
    }

    public function syncGenres(Project $project, IlluminateCollection $genres, ?int $mainGenreId = null): void
    {
        $syncData = $this->buildSyncDataWithMain($genres, $mainGenreId, 'genre_project');
        $project->genres()->sync($syncData);
    }

    public function syncSectors(Project $project, IlluminateCollection $sectors, ?int $mainSectorId = null): void
    {
        $syncData = $this->buildSyncDataWithMain($sectors, $mainSectorId, 'project_sector');
        $project->sectors()->sync($syncData);
    }

    private function buildSyncDataWithMain(
        IlluminateCollection $ids,
        ?int $mainId,
        string $pivotTable = 'category_project'
    ): array {
        $syncData = [];
        $hasIsMain = Schema::hasColumn($pivotTable, 'is_main');
        foreach ($ids as $id) {
            $syncData[$id] = $hasIsMain
                ? ['is_main' => $mainId !== null && (int) $id === $mainId]
                : [];
        }
        return $syncData;
    }

    public function detachManagementUsers(Project $project, bool $detachingAll = false, array $userIds = []): void
    {
        if ($detachingAll) {
            $project->managerUsers()->detach();
        } else {
            $project->managerUsers()->detach($userIds);
        }
    }

    /**
     * Replace the manager list without wiping other pivot flags: continuing
     * managers keep access_budget/can_write/roles (the previous detach-all +
     * re-attach reset them on every project update). Who may change the list
     * and who may become manager is decided by the caller
     * (ProjectTeamService::mayChangeManagers / allowedManagerIds).
     */
    public function syncManagementUsers(Project $project, array $userIds): void
    {
        $newManagerIds = collect($userIds)->map(fn ($id) => (int) $id)->unique();
        $currentManagerIds = $project->managerUsers()->pluck('users.id');

        // Removed managers stay in the team and only lose the manager flag; this path
        // must never evict people from the project.
        foreach ($currentManagerIds->diff($newManagerIds) as $removedId) {
            $project->users()->updateExistingPivot($removedId, ['is_manager' => false]);
        }

        $existingUserIds = $project->users()->pluck('users.id');

        // neu ernannte Projektleitungen (auch bisherige Teammitglieder) erfahren davon
        $this->projectTeamNotificationService->notifyAddedToTeam(
            $project,
            $newManagerIds->diff($currentManagerIds),
            true
        );

        foreach ($newManagerIds as $userId) {
            if ($existingUserIds->contains($userId)) {
                $project->users()->updateExistingPivot($userId, ['is_manager' => true, 'can_write' => true]);
            } else {
                $project->users()->attach($userId, [
                    'access_budget' => false,
                    'is_manager' => true,
                    'can_write' => true,
                    'delete_permission' => false,
                ]);
            }
        }
    }

    public function updateProject(Project $project, array $data): Project
    {
        $this->projectRepository->update($project, $data);
        return $project;
    }

    /**
     * Wandelt ein Projekt in eine Projektgruppe um oder umgekehrt.
     *
     * Projekt → Gruppe: bisherige Gruppenzugehörigkeiten werden gelöst (Gruppen lassen sich
     * nicht verschachteln). Gruppe → Projekt: die Verbindung zu den Unterprojekten wird gelöst,
     * die Unterprojekte selbst bleiben als eigenständige Projekte erhalten.
     *
     * Die Budget-Payloads aller beteiligten Projekte (eigenes, bisherige Gruppen, bisherige Unterprojekte)
     * enthalten Gruppensummen bzw. die Spalte "Unterprojekte" und werden deshalb verworfen. Die IDs werden
     * vor dem Lösen gesammelt, danach wären die alten Verbindungen nicht mehr auffindbar.
     */
    public function changeProjectType(Project $project, bool $isGroup): Project
    {
        $affectedProjectIds = array_values(array_unique([
            $project->id,
            ...$project->groups()->pluck('projects.id')->all(),
            ...$project->projectsOfGroup()->pluck('projects.id')->all(),
        ]));

        DB::transaction(function () use ($project, $isGroup): void {
            if ($isGroup) {
                $project->groups()->detach();
            } else {
                $project->projectsOfGroup()->detach();
            }

            $this->projectRepository->update($project, ['is_group' => $isGroup]);
        });

        $this->budgetCacheService->forgetAfterGroupMembershipChange($affectedProjectIds);

        return $project;
    }

    public function getMyLastProject(int $userId): ?Project
    {
        return $this->projectRepository->getMyLastProject($userId);
    }
}
