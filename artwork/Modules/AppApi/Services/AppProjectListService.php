<?php

namespace Artwork\Modules\AppApi\Services;

use Artwork\Modules\AppApi\Enums\ProjectListColumnKind;
use Artwork\Modules\BusinessIntelligence\Services\BiProjectMetricsService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectComponentCrmContact;
use Artwork\Modules\Project\Models\ProjectComponentValue;
use Artwork\Modules\Project\Models\ProjectManagementBuilder;
use Artwork\Modules\Project\Repositories\ProjectRepository;
use Artwork\Modules\Project\Services\ProjectComponentVisibilityService;
use Artwork\Modules\Project\Support\ComponentSelection;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection as SupportCollection;

/**
 * The project list: the projects the user may view, each with the columns an admin chose for core's
 * project list (project_management_builders, global for everyone), filled like the web list
 * (ProjectController::mapProjectsToComponents).
 *
 * @phpstan-type ListColumn array{
 *     builder: ProjectManagementBuilder,
 *     type: ProjectTabComponentEnum,
 *     kind: ProjectListColumnKind,
 * }
 */
class AppProjectListService
{
    // Maximum picker entries per response; the app narrows with `q`.
    private const PICKER_LIMIT = 30;

    public function __construct(
        private readonly AppProjectService $projectService,
        private readonly ProjectComponentVisibilityService $visibility,
        private readonly BiProjectMetricsService $biMetrics,
        private readonly ProjectRepository $projectRepository,
    ) {
    }

    /**
     * One page, searched like the web's project search (name, artists, linked CRM artists). `$mine` is the
     * web's "only projects where you are in the project team" (ProjectService::getProjects, showOnlyMyProjects):
     * a project_user row; creator and departments do not count.
     *
     * @return array{
     *     projects: list<array<string, mixed>>,
     *     columns: list<array{id: int, label: string, kind: string}>,
     *     meta: array{current_page: int, last_page: int, total: int},
     * }
     */
    public function projectPage(User $user, bool $mine, string $search, int $perPage): array
    {
        $page = $this->projectRepository
            ->applyOverviewSearch(Project::query()->enterableBy($user), $search)
            ->with('status')
            ->withCount('users')
            ->when($mine, static fn (Builder $query) => $query
                ->whereHas('users', static fn (Builder $users) => $users->where('users.id', $user->id)))
            ->orderBy('name')
            ->paginate($perPage);
        $projects = Collection::make($page->items());

        $columns = $this->columns();
        $fields = $this->fields($user, $projects, $columns);

        return [
            'projects' => $projects
                ->map(fn (Project $project): array => [
                    'id' => $project->id,
                    'name' => $project->name,
                    'is_group' => (bool) $project->is_group,
                    'state' => $this->projectService->serializeState($project->status),
                    'team_count' => $project->users_count,
                    'fields' => $fields[$project->id] ?? [],
                ])
                ->values()
                ->all(),
            'columns' => $columns
                ->map(static fn (array $column): array => [
                    'id' => $column['builder']->id,
                    'label' => __($column['builder']->name),
                    'kind' => $column['kind']->value,
                ])
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ];
    }

    /**
     * Projects to pick for a date or shift, searched like the web's project search
     * (name, artists, linked CRM artists) but only among those the user may view.
     *
     * @return array{projects: list<array{id: int, name: string, is_group: bool}>, has_more: bool}
     */
    public function picker(User $user, string $search): array
    {
        $projects = $this->projectRepository
            ->applyOverviewSearch(Project::query()->enterableBy($user), $search)
            ->orderBy('name')
            ->limit(self::PICKER_LIMIT + 1)
            ->get(['id', 'name', 'is_group']);

        return [
            'projects' => $projects
                ->take(self::PICKER_LIMIT)
                ->map(static fn (Project $project): array => [
                    'id' => $project->id,
                    'name' => $project->name,
                    'is_group' => (bool) $project->is_group,
                ])
                ->values()
                ->all(),
            'has_more' => $projects->count() > self::PICKER_LIMIT,
        ];
    }

    /**
     * @return SupportCollection<int, ListColumn>
     */
    private function columns(): SupportCollection
    {
        return ProjectManagementBuilder::query()
            ->with('component')
            ->orderBy('order')
            ->get()
            ->map(static function (ProjectManagementBuilder $builder): ?array {
                $type = ProjectTabComponentEnum::tryFrom((string) $builder->type);
                $kind = $type === null ? null : ProjectListColumnKind::forType($type);

                return $kind === null ? null : ['builder' => $builder, 'type' => $type, 'kind' => $kind];
            })
            ->filter()
            ->values();
    }

    /**
     * Values per project and column. Like the web list, project content (custom fields, budget
     * information) stays out where the user may not see the component; such a field is left out.
     *
     * @param Collection<int, Project> $projects
     * @param SupportCollection<int, ListColumn> $columns
     * @return array<int, list<array<string, mixed>>>
     */
    private function fields(User $user, Collection $projects, SupportCollection $columns): array
    {
        if ($columns->isEmpty() || $projects->isEmpty()) {
            return [];
        }

        $types = $columns->pluck('type');
        $this->loadFor($projects, $types);
        $components = $columns->map(static fn (array $column) => $column['builder']->component)->filter();
        $visibleComponentIds = $this->visibility->visibleInProjectComponentIds($user, $components)->flip();
        $canSeeBudget = $this->visibility->canSeeComponentTypeInProject(
            $user,
            [ProjectTabComponentEnum::BUDGET_INFORMATIONS->value],
        );
        $canWriteAll = $user->can(PermissionEnum::WRITE_PROJECTS->value);
        $periods = $types->contains(ProjectTabComponentEnum::PROJECT_PERIOD)
            ? Project::eventPeriodsFor($projects->modelKeys())
            : [];
        $values = ProjectComponentValue::query()
            ->whereIn('project_id', $projects->modelKeys())
            ->whereIn('component_id', $visibleComponentIds->keys())
            ->get()
            ->keyBy(static fn (ProjectComponentValue $value): string =>
                $value->component_id . ':' . $value->project_id);
        $crmNames = $this->crmListNames($projects, $columns, $visibleComponentIds);

        $fields = [];
        foreach ($projects as $project) {
            foreach ($columns as $column) {
                $component = $column['builder']->component;
                $isProjectContent = $component !== null
                    && (!$component->special || $column['type'] === ProjectTabComponentEnum::BUDGET_INFORMATIONS);
                if ($isProjectContent && !isset($visibleComponentIds[$component->id])) {
                    continue;
                }
                if (
                    $column['type'] === ProjectTabComponentEnum::BUDGET_INFORMATIONS
                    && !$canSeeBudget
                    && !$this->mayEdit($user, $project, $canWriteAll)
                ) {
                    continue;
                }

                $fields[$project->id][] = [
                    'column_id' => $column['builder']->id,
                    'kind' => $column['kind']->value,
                    ...$this->value(
                        $project,
                        $column['type'],
                        $component === null ? null : $values->get($component->id . ':' . $project->id),
                        $periods[$project->id] ?? null,
                        $component === null ? [] : $crmNames->get($project->id . ':' . $component->id, []),
                    ),
                ];
            }
        }

        return $fields;
    }

    /**
     * @param array{0: Carbon, 1: Carbon}|null $period
     * @param list<string> $crmNames
     * @return array<string, mixed>
     */
    private function value(
        Project $project,
        ProjectTabComponentEnum $type,
        ?ProjectComponentValue $value,
        ?array $period,
        array $crmNames,
    ): array {
        $data = $value?->data ?? [];

        return match ($type) {
            ProjectTabComponentEnum::PROJECT_STATUS => [
                'state' => $this->projectService->serializeState($project->status),
            ],
            ProjectTabComponentEnum::PROJECT_GROUP => ['names' => $this->names($project->groups, 'name')],
            ProjectTabComponentEnum::PROJECT_TEAM => ['names' => $this->names($project->users, 'full_name')],
            ProjectTabComponentEnum::PROJECT_ATTRIBUTES => [
                // Main attributes first, like the web cell
                'names' => $project->categories
                    ->concat($project->genres)
                    ->concat($project->sectors)
                    ->sortByDesc(static function (Model $attribute): bool {
                        $pivot = $attribute->getRelation('pivot');

                        return $pivot instanceof Pivot && (bool) $pivot->getAttribute('is_main');
                    })
                    ->pluck('name')
                    ->values()
                    ->all(),
            ],
            ProjectTabComponentEnum::RELEVANT_DATES_FOR_SHIFT_PLANNING => [
                'names' => $this->names($project->shiftRelevantEventTypes, 'name'),
            ],
            ProjectTabComponentEnum::SHIFT_CONTACT_PERSONS => [
                'names' => $this->names($project->shift_contact, 'full_name'),
            ],
            ProjectTabComponentEnum::CRM_CONTACT_LIST => ['names' => $crmNames],
            ProjectTabComponentEnum::DROPDOWN,
            ProjectTabComponentEnum::CHECKBOX_LIST => [
                'names' => ComponentSelection::values($data['selected'] ?? null),
            ],
            ProjectTabComponentEnum::ARTIST_NAME_DISPLAY => [
                'text' => $this->textOrNull($project->artistDisplayText()),
            ],
            ProjectTabComponentEnum::GENERAL_SHIFT_INFORMATION => [
                'text' => $this->textOrNull($project->shift_description),
            ],
            ProjectTabComponentEnum::TEXT_FIELD,
            ProjectTabComponentEnum::TEXT_AREA => ['text' => $this->textOrNull($data['text'] ?? null)],
            ProjectTabComponentEnum::LINK => ['url' => $this->textOrNull($data['text'] ?? null)],
            ProjectTabComponentEnum::CHECKBOX => ['checked' => (bool) ($data['checked'] ?? false)],
            ProjectTabComponentEnum::PROJECT_BUDGET_DEADLINE => [
                'date' => $project->budget_deadline === null
                    ? null
                    : Carbon::parse($project->budget_deadline)->toDateString(),
            ],
            ProjectTabComponentEnum::PROJECT_PERIOD => [
                'start' => $period === null ? null : $period[0]->toDateString(),
                'end' => $period === null ? null : $period[1]->toDateString(),
            ],
            ProjectTabComponentEnum::BUDGET_INFORMATIONS => [
                'cost_center' => $project->costCenter?->name,
                'gema' => (bool) $project->gema,
                'description' => $this->textOrNull($project->cost_center_description),
            ],
            ProjectTabComponentEnum::BI_KEY_FIGURES => [
                'visitors' => $this->biMetrics->visitors($project),
                'revenue' => $this->biMetrics->revenue($project),
                'occupancy' => $this->biMetrics->occupancyRate(
                    $this->biMetrics->soldTickets($project),
                    $this->biMetrics->seatsCapacity($project),
                ),
            ],
            default => [],
        };
    }

    /**
     * Relations only for the columns the list shows.
     *
     * @param Collection<int, Project> $projects
     * @param SupportCollection<int, ProjectTabComponentEnum> $types
     */
    private function loadFor(Collection $projects, SupportCollection $types): void
    {
        $relations = [
            ProjectTabComponentEnum::PROJECT_GROUP->value => ['groups:id,name'],
            ProjectTabComponentEnum::PROJECT_TEAM->value => ['users'],
            ProjectTabComponentEnum::PROJECT_ATTRIBUTES->value => ['categories', 'genres', 'sectors'],
            ProjectTabComponentEnum::RELEVANT_DATES_FOR_SHIFT_PLANNING->value => ['shiftRelevantEventTypes'],
            ProjectTabComponentEnum::SHIFT_CONTACT_PERSONS->value => ['shift_contact'],
            ProjectTabComponentEnum::BUDGET_INFORMATIONS->value => ['costCenter', 'writeUsers', 'managerUsers'],
            // The metrics read these per date (ProjectController::prepareProjectsForComponentMapping)
            ProjectTabComponentEnum::BI_KEY_FIGURES->value => [
                'biData',
                'biEventData.event',
                'biRoomCapacities',
                'events.room' => static fn ($query) => $query->without(['admins', 'creator']),
                'events.event_type.biTags',
            ],
        ];

        $projects->loadMissing(
            $types
                ->flatMap(static fn (ProjectTabComponentEnum $type): array => $relations[$type->value] ?? [])
                ->all(),
        );
    }

    /**
     * Write access like ProjectController::mayEditProjectInOverview, from the loaded relations.
     */
    private function mayEdit(User $user, Project $project, bool $canWriteAll): bool
    {
        return $canWriteAll
            || $project->user_id === $user->id
            || $project->writeUsers->contains('id', $user->id)
            || $project->managerUsers->contains('id', $user->id);
    }

    /**
     * Names of the CRM contact list entries per project and list component (only visible lists).
     *
     * @param Collection<int, Project> $projects
     * @param SupportCollection<int, ListColumn> $columns
     * @param SupportCollection<int, int> $visibleComponentIds
     * @return SupportCollection<string, list<string>>
     */
    private function crmListNames(
        Collection $projects,
        SupportCollection $columns,
        SupportCollection $visibleComponentIds,
    ): SupportCollection {
        $listComponentIds = $columns
            ->filter(static fn (array $column): bool => $column['type'] === ProjectTabComponentEnum::CRM_CONTACT_LIST)
            ->map(static fn (array $column): ?int => $column['builder']->component_id)
            ->filter(static fn (?int $id): bool => $id !== null && isset($visibleComponentIds[$id]))
            ->values();
        if ($listComponentIds->isEmpty()) {
            return collect();
        }

        return ProjectComponentCrmContact::query()
            ->whereIn('project_id', $projects->modelKeys())
            ->whereIn('component_id', $listComponentIds)
            ->whereHas('crmContact')
            ->with('crmContact:id,display_name')
            ->orderBy('id')
            ->get()
            ->groupBy(static fn (ProjectComponentCrmContact $entry): string =>
                $entry->project_id . ':' . $entry->component_id)
            ->map(static fn (Collection $entries): array => $entries
                ->map(static fn (ProjectComponentCrmContact $entry): string =>
                    (string) $entry->crmContact->display_name)
                ->values()
                ->all());
    }

    /**
     * @param iterable<int, Model> $models
     * @return list<string>
     */
    private function names(iterable $models, string $attribute): array
    {
        return collect($models)
            ->map(static fn (Model $model): string => (string) $model->{$attribute})
            ->values()
            ->all();
    }

    private function textOrNull(mixed $text): ?string
    {
        return is_string($text) && trim($text) !== '' ? $text : null;
    }
}
