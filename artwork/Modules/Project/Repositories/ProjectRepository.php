<?php

namespace Artwork\Modules\Project\Repositories;

use Artwork\Core\Database\Models\CanSubstituteBaseModel;
use Artwork\Core\Database\Models\Model;
use Artwork\Core\Database\Models\Pivot;
use Artwork\Core\Database\Repository\BaseRepository;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Notifications\DatabaseNotification;
use Laravel\Scout\Builder;

class ProjectRepository extends BaseRepository
{
    public function __construct(private readonly Project $project)
    {
    }

    public function getNewModelInstance(): Model|Pivot|DatabaseNotification|CanSubstituteBaseModel
    {
        return $this->project->newInstance();
    }

    public function getNewModelQuery(): BaseBuilder|EloquentBuilder
    {
        return $this->project->newModelQuery();
    }

    public function findManagers(Project $project): Collection
    {
        return $project->users()->wherePivot('is_manager', '=', 1)->get();
    }

    public function findUsers(Project $project): Collection
    {
        return $project->users()->get();
    }

    public function getProjectByCostCenter(string $costCenter): Project|null
    {
        return Project::byCostCenter($costCenter)
            ->with(['table', 'table.columns', 'table.mainPositions.subPositions.subPositionRows.cells'])
            ->without(['shiftRelevantEventTypes', 'state'])
            ->first();
    }

    public function getAll(array $with = []): Collection
    {
        return Project::query()->with($with)->get();
    }

    public function getByName(string $query): Collection
    {
        return Project::byName($query)->get();
    }

    /**
     * Mit $viewer nur die Planungstermine, die diese Person sehen darf (Event::scopeVisiblePlanningFor).
     *
     * @throws ModelNotFoundException
     */
    public function getFirstEvent(int|Project $project, ?User $viewer = null): Event|null
    {
        if (!$project instanceof Project) {
            $project = $this->findOrFail($project);
        }

        return $project->events()
                ->select('events.*')
                ->join('event_types', 'events.event_type_id', '=', 'event_types.id')
                ->where('event_types.relevant_for_project_period', true)
                ->visiblePlanningFor($viewer)
                ->orderBy('start_time', 'asc')
                ->first()
            ?? $project->events()
                ->visiblePlanningFor($viewer)
                ->orderBy('start_time', 'asc')
                ->first();
    }

    /**
     * @throws ModelNotFoundException
     */
    public function getLastEvent(int|Project $project, ?User $viewer = null): Event|null
    {
        if (!$project instanceof Project) {
            $project = $this->findOrFail($project);
        }

        return $project->events()
                ->select('events.*')
                ->join('event_types', 'events.event_type_id', '=', 'event_types.id')
                ->where('event_types.relevant_for_project_period', true)
                ->visiblePlanningFor($viewer)
                ->orderBy('start_time', 'DESC')
                ->first()
            ?? $project->events()
                ->visiblePlanningFor($viewer)
                ->orderBy('start_time', 'DESC')
                ->first();
    }

    public function getLatestEndingEvent(int|Project $project, ?User $viewer = null): Event|null
    {
        if (!$project instanceof Project) {
            $project = $this->findOrFail($project);
        }

        return $project->events()
                ->select('events.*')
                ->join('event_types', 'events.event_type_id', '=', 'event_types.id')
                ->where('event_types.relevant_for_project_period', true)
                ->visiblePlanningFor($viewer)
                ->orderBy('end_time', 'DESC')
                ->first()
            ?? $project->events()
                ->visiblePlanningFor($viewer)
                ->orderBy('end_time', 'DESC')
                ->first();
    }

    public function getProjects(array $with = []): Collection
    {
        $query = Project::query();

        if (count($with) > 0) {
            $query->with($with);
        }

        return $query->get();
    }

    //@todo für Jason: ignore entfernen
    //phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClass
    public function getProjectQuery(string $search): EloquentBuilder|Builder
    {
            /** @todo für Jason:
             * Scout search wieder einbauen
             */
//        if (strlen($search) > 0) {
//            return Project::search($search);
//        }
        return Project::query();
    }

    public function scoutSearch(string $query): Builder
    {
        return Project::search($query);
    }

    public function searchByNameOrArtists(string $search, int $limit = 20): Collection
    {
        // LIKE-Wildcards im Suchbegriff escapen — sonst matcht "%" alles
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';

        return Project::query()
            ->where(function (EloquentBuilder $query) use ($like): void {
                $query
                    ->where('name', 'like', $like)
                    ->orWhere('artists', 'like', $like)
                    ->tap(fn (EloquentBuilder $artistQuery) => $this->orWhereLinkedArtistMatches($artistQuery, $like));
            })
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Freitextsuche der Projektübersicht (Name, Künstler*innen, verknüpfte CRM-Kontakte).
     * Eine Quelle für Liste und Pinned-Sektion, damit beide dieselben Treffer liefern.
     */
    public function applyOverviewSearch(EloquentBuilder $builder, string $search): EloquentBuilder
    {
        if (trim($search) === '') {
            return $builder;
        }

        return $builder->where(function (EloquentBuilder $query) use ($search): void {
            $like = '%' . $search . '%';

            $query
                ->where('name', 'like', $like)
                ->orWhere('artists', 'like', $like)
                ->tap(fn (EloquentBuilder $artistQuery) => $this->orWhereLinkedArtistMatches($artistQuery, $like));
        });
    }

    /**
     * Verknüpfte CRM-Künstler*innen: Komponente „Projektkünstler*in“ und Sonderrolle in CRM-Kontaktlisten.
     */
    private function orWhereLinkedArtistMatches(EloquentBuilder $query, string $like): void
    {
        $query
            ->orWhereHas(
                'crmContacts',
                fn(EloquentBuilder $crmQuery) => $crmQuery->where('display_name', 'like', $like)
            )
            ->orWhereExists(fn ($exists) => $exists
                ->selectRaw('1')
                ->from('project_component_crm_contacts')
                ->join('crm_contacts', 'crm_contacts.id', '=', 'project_component_crm_contacts.crm_contact_id')
                ->whereColumn('project_component_crm_contacts.project_id', 'projects.id')
                ->where('project_component_crm_contacts.is_artist', true)
                ->whereNull('crm_contacts.deleted_at')
                ->where('crm_contacts.display_name', 'like', $like));
    }

    /**
     * IDs der angepinnten Projekte in der Reihenfolge der Pinned-Sektion der Projektübersicht.
     *
     * @return \Illuminate\Support\Collection<int, int>
     */
    public function pinnedProjectIds(int $userId): \Illuminate\Support\Collection
    {
        return Project::query()
            ->whereNotNull('pinned_by_users')
            ->whereJsonContains('pinned_by_users', [$userId])
            ->orderBy('id')
            ->pluck('id');
    }

    public function pinnedProjects(int $userId, string $search = ''): Collection
    {
        return $this->applyOverviewSearch(Project::query(), $search)
            ->whereNotNull('pinned_by_users')
            ->whereJsonContains('pinned_by_users', [$userId])
            ->orderBy('id')
            ->without(['shiftRelevantEventTypes'])
            ->with([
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
                }
            ])
            ->get();
    }

    public function getProjectGroups(): Collection
    {
        return Project::where('is_group', '=', 1)->with('groups')->get();
    }

    public function getMyLastProject(int $userId): ?Project
    {
        return Project::where('user_id', $userId)->orderBy('updated_at', 'DESC')->first();
    }

    public function getProjectsByIds(array $ids, array $with = []): Collection
    {
        $query = Project::query();

        if (count($with) > 0) {
            $query->with($with);
        }

        return $query->whereIn('id', $ids)->get();
    }
}
