<?php

namespace Artwork\Modules\Project\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Modules\ArtistResidency\Models\ArtistResidency;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\BusinessIntelligence\Models\BiAudienceCategoryValue;
use Artwork\Modules\BusinessIntelligence\Models\BiEventData;
use Artwork\Modules\BusinessIntelligence\Models\BiProjectData;
use Artwork\Modules\BusinessIntelligence\Models\BiProjectRoomCapacity;
use Artwork\Modules\BusinessIntelligence\Models\BiSnapshot;
use Artwork\Modules\BusinessIntelligence\Models\BiTimeEffort;
use Artwork\Modules\Category\Models\Category;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Contract\Models\Contract;
use Artwork\Modules\CostCenter\Models\CostCenter;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Genre\Models\Genre;
use Artwork\Modules\InternalIssue\Models\InternalIssue;
use Artwork\Modules\MoneySource\Models\MoneySource;
use Artwork\Modules\Project\Policies\ProjectPolicy;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\Project\Services\ProjectArtistService;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Sector\Models\Sector;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Models\UserCalendarSettings;
use Artwork\Modules\User\Models\UserDailyViewCalendarSettings;
use Artwork\Modules\User\Models\UserShiftPlanDailySettings;
use Artwork\Modules\User\Models\UserShiftPlanSettings;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Laravel\Scout\Searchable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $name
 * @property bool $gema
 * @property string $cost_center_description
 * @property string $artists
 * @property string $description
 * @property string $shift_description
 * @property int $number_of_participants
 * @property string $key_visual_path
 * @property string $created_at
 * @property string $updated_at
 * @property string $deleted_at
 * @property int $is_group
 * @property ProjectState $state
 * @property string $budget_deadline
 * @property Table|null $table
 * @property Collection<User> $managerUsers
 * @property Collection<ProjectFile> $project_files
 * @property Collection<MoneySource> $moneySources
 * @property Collection<User> $access_budget
 * @property Collection<Contract> $contracts
 * @property Collection<EventType> $shiftRelevantEventTypes
 * @property Collection<Event> $events
 * @property Collection<Department> $departments
 * @property Collection<Checklist> $checklists
 * @property Collection<User> $shift_contact
 * @property Collection<User> $users
 * @property Collection<User> $writeUsers
 * @property Collection<User> $delete_permission_users
 * @property Collection<Sector> $sectors
 * @property Collection<Category> $categories
 * @property Collection<Genre> $genres
 * @property Collection<Room> $rooms
 * @property CostCenter $costCenter
 * @property Collection<Project> $groups
 * @property Collection<Project> $projectsOfGroup
 * @property Collection<Comment> $comments
 * @property Collection<ArtistResidency> $artistResidencies
 * @property Collection<ProjectState> $status
 * @property Collection<CrmContact> $crmContacts
 */
class Project extends Model
{
    use HasFactory;
    use SoftDeletes;
    use Prunable;
    use Searchable;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('project')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected $fillable = [
        'name',
        'artists',
        'shift_description',
        'number_of_participants',
        'cost_center_id',
        'key_visual_path',
        'state',
        'budget_deadline',
        'pinned_by_users',
        'gema',
        'cost_center_description',
        'is_group',
        'user_id',
        'color',
        'icon',
        'marked_as_done'
    ];

    protected $casts = [
        'pinned_by_users' => 'array',
        'gema' => 'boolean',
        'is_group' => 'boolean',
        'marked_as_done' => 'boolean',
        // verknüpfte CRM-Künstler*innen [{id, name}] – gepflegt von ProjectArtistService (nicht fillable)
        'linked_artists' => 'array',
    ];

    protected $appends = [
    ];

    protected $with = [
        //'shiftRelevantEventTypes',
        //'status'
    ];

    public static function booting(): void
    {
        static::deleting(function ($project): void {
            // Delete all artist residencies before deleting the project
            $project->artistResidencies()->delete();
        });

        // feuert auch beim Soft-Delete; alle vier Projektmodus-Einstellungen (Kalender,
        // Kalender-Tagesansicht, Dienstplan, Dienstplan-Tagesansicht) zurücksetzen
        static::deleted(function ($project): void {
            foreach (
                [
                    UserCalendarSettings::class,
                    UserDailyViewCalendarSettings::class,
                    UserShiftPlanSettings::class,
                    UserShiftPlanDailySettings::class,
                ] as $settingsClass
            ) {
                $settingsClass::query()->where('time_period_project_id', $project->id)->update(
                    ['time_period_project_id' => 0, 'use_project_time_period' => 0]
                );
            }
        });
    }

    /**
     * @return HasMany<ArtistResidency, $this>
     */
    public function artistResidencies(): HasMany
    {
        return $this->hasMany(ArtistResidency::class, 'project_id', 'id');
    }

    /**
     * Vertragspartner*innen der Künstler*innenaufenthalte (je eine Tabelle im Reiter, je eine Seite im
     * Per-Diem-Export), in der Reihenfolge des Hinzufügens.
     *
     * @return BelongsToMany<CrmContact, $this>
     */
    public function artistResidencyContractPartners(): BelongsToMany
    {
        return $this->belongsToMany(
            CrmContact::class,
            'artist_residency_contract_partners',
            'project_id',
            'crm_contact_id'
        )->withTimestamps()->orderBy('artist_residency_contract_partners.id');
    }

    /**
     * Künstler*innen für die Anzeige: Freitext plus verknüpfte CRM-Künstler*innen (ProjectArtistService).
     */
    public function artistDisplayText(): string
    {
        return ProjectArtistService::displayText($this->artists, $this->linked_artists);
    }

    /**
     * @return BelongsToMany<CrmContact, $this>
     */
    public function crmContacts(): BelongsToMany
    {
        return $this->belongsToMany(CrmContact::class, 'crm_contact_project')->withTimestamps();
    }

    /**
     * @return BelongsToMany<CrmContact, $this>
     */
    public function teamCrmContacts(): BelongsToMany
    {
        return $this->belongsToMany(CrmContact::class, 'crm_contact_project_team')
            ->using(ProjectCrmContactTeamPivot::class)
            ->withPivot('roles')
            ->withTimestamps();
    }

    /**
     * @return BelongsTo<CostCenter, $this>
     */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id', 'id', 'cost_center');
    }


    /**
     * @return BelongsToMany<EventType, $this>
     */
    public function shiftRelevantEventTypes(): BelongsToMany
    {
        return $this->belongsToMany(EventType::class, 'project_shift_relevant_event_types');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    //@todo: fix phpcs error - refactor function name to shiftContact
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function shift_contact(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_shift_contacts');
    }

    /**
     * @return BelongsToMany<User, $this, ProjectUserPivot>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user', 'project_id')
            ->using(ProjectUserPivot::class)
            ->withPivot('access_budget', 'is_manager', 'can_write', 'delete_permission', 'roles')
            ->without(['vacation', 'calender_settings']);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    //@todo: fix phpcs error - refactor function name to accessBudget
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function access_budget(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user', 'project_id')
            ->wherePivot('access_budget', true)->withCasts(['access_budget' => 'boolean'])
            ->without(['vacation', 'calender_settings']);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function writeUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user', 'project_id')
            ->wherePivot('can_write', true)
            ->without(['vacation', 'calender_settings']);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    //@todo: fix phpcs error - refactor function name to deletePermissionUsers
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function delete_permission_users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user', 'project_id')
            ->wherePivot('delete_permission', true)
            ->without(['vacation', 'calender_settings']);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function managerUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user', 'project_id')
            ->wherePivot('is_manager', true)
            ->without(['vacation', 'calender_settings']);
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class)->with(['tasks', 'company_type', 'contract_type', 'currency']);
    }

    /**
     * @return BelongsToMany<Department, $this>
     */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class);
    }

    /**
     * @return HasMany<Checklist, $this>
     */
    public function checklists(): HasMany
    {
        return $this->hasMany(Checklist::class);
    }

    /**
     * @return HasMany<ProjectFile, $this>
     */
    //@todo: fix phpcs error - refactor function name to projectFiles
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function project_files(): HasMany
    {
        return $this->hasMany(ProjectFile::class);
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'project_id', 'id');
    }

    /** @var array<string, bool> Pivot-Tabelle => hat Spalte is_main (einmal je Prozess ermittelt) */
    private static array $pivotHasIsMain = [];

    /**
     * Die is_main-Guards stammen aus der Migrations-Reparatur nach dem Squash; Schema::hasColumn
     * fragt aber bei JEDEM Aufruf information_schema ab, und die Relation wird je Projekt neu
     * instanziiert (Planungskalender: 30 Schema-Queries je Seitenaufruf). Deshalb einmal merken.
     */
    private static function pivotHasIsMain(string $table): bool
    {
        return self::$pivotHasIsMain[$table] ??= Schema::hasColumn($table, 'is_main');
    }

    public function sectors(): BelongsToMany
    {
        $relation = $this->belongsToMany(Sector::class);
        if (self::pivotHasIsMain('project_sector')) {
            $relation->withPivot('is_main');
        }
        return $relation;
    }

    public function categories(): BelongsToMany
    {
        $relation = $this->belongsToMany(Category::class);
        if (self::pivotHasIsMain('category_project')) {
            $relation->withPivot('is_main');
        }
        return $relation;
    }

    public function genres(): BelongsToMany
    {
        $relation = $this->belongsToMany(Genre::class);
        if (self::pivotHasIsMain('genre_project')) {
            $relation->withPivot('is_main');
        }
        return $relation;
    }

    /**
     * @return BelongsToMany<Room, $this>
     */
    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'events');
    }

    /**
     * @return HasMany<Shift, $this>
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'project_id', 'id');
    }

    /**
     * @return HasMany<InternalIssue, $this>
     */
    public function internalIssues(): HasMany
    {
        return $this->hasMany(InternalIssue::class);
    }

    /**
     * @return HasMany<ExternalIssue, $this>
     */
    public function externalIssues(): HasMany
    {
        return $this->hasMany(ExternalIssue::class);
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(__CLASS__, 'project_groups', 'project_id', 'group_id', 'id')->with(['users']);
    }

    public function projectsOfGroup(): BelongsToMany
    {
        return $this->belongsToMany(__CLASS__, 'project_groups', 'group_id', 'project_id', 'id')->with(['users']);
    }

    /**
     * @return HasOne<Table, $this>
     */
    public function table(): HasOne
    {
        return $this->hasOne(Table::class);
    }

    /**
     * @return BelongsToMany<MoneySource, $this>
     */
    public function moneySources(): BelongsToMany
    {
        return $this->belongsToMany(MoneySource::class, 'money_source_project');
    }

    /**
     * @return HasOne<ProjectState, $this>
     */
    public function status(): HasOne
    {
        return $this->hasOne(
            ProjectState::class,
            'id',
            'state',
        );
    }

    public function prunable(): Builder
    {
        return static::where('deleted_at', '<=', now()->subMonth())->withTrashed();
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
        ];
    }

    /**
     * @var array{first_event_date: string, last_event_date: string}|null|false
     *      false = noch nicht ermittelt; je Modellinstanz gemerkt, weil die Projektseite das
     *      Attribut mehrfach serialisiert (vorher 4 Event-Queries je Serialisierung)
     */
    private array|null|false $firstAndLastEventDateCache = false;

    public function getFirstAndLastEventDateAttribute(): ?array
    {
        if ($this->firstAndLastEventDateCache === false) {
            $this->firstAndLastEventDateCache = self::firstAndLastEventDatesFor([$this->id])[$this->id] ?? null;
        }

        return $this->firstAndLastEventDateCache;
    }

    /**
     * Zeitraum für viele Projekte mit zwei Aggregat-Queries vorberechnen (Gruppen /
     * Projekte einer Gruppe auf der Projektseite), statt je Projekt beim Serialisieren.
     *
     * @param iterable<int, Project> $projects
     */
    public static function loadFirstAndLastEventDates(iterable $projects): void
    {
        $projects = collect($projects);
        $periods = self::firstAndLastEventDatesFor($projects->pluck('id')->all());

        foreach ($projects as $project) {
            $project->firstAndLastEventDateCache = $periods[$project->id] ?? null;
        }
    }

    /**
     * @param array<int, int> $projectIds
     * @return array<int, array{first_event_date: string, last_event_date: string}|null>
     */
    private static function firstAndLastEventDatesFor(array $projectIds): array
    {
        return array_map(
            static fn (?array $period): ?array => $period === null ? null : [
                'first_event_date' => $period[0]->translatedFormat('d.m.Y H:i'),
                'last_event_date' => $period[1]->translatedFormat('d.m.Y H:i'),
            ],
            self::eventPeriodsFor($projectIds),
        );
    }

    /**
     * Gleiche Semantik wie der frühere Accessor: frühester Beginn / spätestes Ende der
     * Termine mit event_types.relevant_for_project_period, sonst aller Termine; Soft-Deletes
     * über den Event-Global-Scope ausgeschlossen. Zwei Aggregat-Queries für beliebig viele
     * Projekte statt bis zu vier Einzel-Queries je Projekt.
     *
     * @param array<int, int> $projectIds
     * @return array<int, array{0: Carbon, 1: Carbon}|null>
     */
    public static function eventPeriodsFor(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        // toBase(): die Aggregat-Zeilen sind keine vollständigen Events (kein id, keine Appends)
        $aggregate = static fn (bool $relevantOnly, array $ids) => Event::query()
            ->when($relevantOnly, static fn ($query) => $query
                ->join('event_types', 'events.event_type_id', '=', 'event_types.id')
                ->where('event_types.relevant_for_project_period', true))
            ->whereIn('events.project_id', $ids)
            ->groupBy('events.project_id')
            ->selectRaw('events.project_id, MIN(events.start_time) as first_start, MAX(events.end_time) as last_end')
            ->get()
            ->toBase()
            ->keyBy('project_id');

        $relevant = $aggregate(true, $projectIds);
        $missing = array_values(array_diff($projectIds, $relevant->keys()->all()));
        $fallback = $missing === [] ? collect() : $aggregate(false, $missing);

        $periods = [];
        foreach ($projectIds as $projectId) {
            $period = $relevant->get($projectId) ?? $fallback->get($projectId);
            $periods[$projectId] = $period && $period->first_start && $period->last_end
                ? [Carbon::parse($period->first_start), Carbon::parse($period->last_end)]
                : null;
        }

        return $periods;
    }

    public function refresh(): static
    {
        $this->firstAndLastEventDateCache = false;

        return parent::refresh();
    }

    /**
     * @return HasOne<BiProjectData, $this>
     */
    // biData/biEventData sind bewusst auf den Ist-Scope gefiltert: sämtliche
    // Bestandsaufrufer (Dashboard, Export, Projektliste) meinen Ist-Zahlen.
    // Plan-Zahlen laufen über die plan*-Relationen (BI-Ausbau Phase 3).
    public function biData(): HasOne
    {
        return $this->hasOne(BiProjectData::class, 'project_id', 'id')->where('scope', 'actual');
    }

    /**
     * @return HasOne<BiProjectData, $this>
     */
    public function planBiData(): HasOne
    {
        return $this->hasOne(BiProjectData::class, 'project_id', 'id')->where('scope', 'plan');
    }

    /**
     * @return HasMany<BiEventData, $this>
     */
    public function biEventData(): HasMany
    {
        return $this->hasMany(BiEventData::class, 'project_id', 'id')->where('scope', 'actual');
    }

    /**
     * @return HasMany<BiEventData, $this>
     */
    public function planBiEventData(): HasMany
    {
        return $this->hasMany(BiEventData::class, 'project_id', 'id')->where('scope', 'plan');
    }

    /**
     * @return HasMany<BiProjectRoomCapacity, $this>
     */
    public function biRoomCapacities(): HasMany
    {
        return $this->hasMany(BiProjectRoomCapacity::class, 'project_id', 'id');
    }

    /**
     * @return HasMany<BiAudienceCategoryValue, $this>
     */
    public function biAudienceCategoryValues(): HasMany
    {
        return $this->hasMany(BiAudienceCategoryValue::class, 'project_id', 'id');
    }

    /**
     * @return HasMany<BiSnapshot, $this>
     */
    public function biSnapshots(): HasMany
    {
        return $this->hasMany(BiSnapshot::class, 'project_id', 'id');
    }

    /**
     * @return HasMany<BiTimeEffort, $this>
     */
    public function biTimeEfforts(): HasMany
    {
        return $this->hasMany(BiTimeEffort::class, 'project_id', 'id');
    }

    public function scopeWhereNotDeleted(Builder $builder): Builder
    {
        return $builder->whereNull('deleted_at');
    }

    public function scopeByCostCenter(Builder $builder, string $costCenter): Builder
    {
        return $builder->whereRelation('costCenter', 'name', $costCenter);
    }

    public function scopeByName(Builder $builder, string $query): Builder
    {
        return $builder->where('name', 'like', "%" . $query . "%");
    }

    /**
     * Projekte, die diese Person betreten darf (core-visibility-scopes, Konzept B1 §2).
     *
     * Die Regel ist aus der Oberflaeche extrahiert, nicht neu erfunden: sie entspricht
     * ProjectPolicy::view und exakt der Abfrage, mit der ProjectController die canEnter-Flags der
     * Projektuebersicht bildet — globales Recht (`view projects` / `write projects`), Mitglied im
     * Projektteam oder Mitglied einer zugeordneten Abteilung.
     *
     * Artwork-Admins passieren ueber `canAny()` (Gate::before) genau wie in der Uebersicht. Ohne
     * Benutzer ist die Menge leer — der Scope ist kein Ersatz fuer die Authentifizierung.
     *
     * Achtung: Die Projektuebersicht selbst filtert **nicht** damit; sie zeigt bewusst alle
     * Projekte und gated nur den Einstieg. Der Scope ist die Regel fuer Aggregationen (B1).
     */
    public function scopeVisibleFor(Builder $builder, ?User $user): Builder
    {
        if (!$user instanceof User) {
            return $builder->whereRaw('1 = 0');
        }

        if (self::mayEnterEveryProject($user)) {
            return $builder;
        }

        return $builder->where(function (Builder $query) use ($user): void {
            $query
                ->whereHas('users', fn (Builder $userQuery) => $userQuery->where('users.id', $user->id))
                ->orWhereHas(
                    'departments.users',
                    fn (Builder $departmentQuery) => $departmentQuery->where('users.id', $user->id)
                );
        });
    }

    /**
     * Globales Zutrittsrecht — bewusst **nicht** ueber `can()`.
     *
     * Der Rechtekatalog dieser Anwendung existiert nur fuer den Guard `web`. Laeuft die Abfrage
     * unter `auth:api` (Maschinen-API, KI-Endpunkte), leitet spatie den Guard aus dem aktiven
     * Guard ab, findet dort kein Recht `view projects` und liefert stillschweigend false — der
     * Scope wuerde in der API also weniger zeigen als in der Oberflaeche. Deshalb wird der Guard
     * hier ausdruecklich genannt; `checkPermissionTo()` wirft nicht, wenn es das Recht nicht gibt.
     *
     * Die Admin-Abkuerzung entspricht `Gate::before` in App\Providers\AuthServiceProvider und
     * damit dem Verhalten der Projektuebersicht.
     */
    private static function mayEnterEveryProject(User $user): bool
    {
        if ($user->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return true;
        }

        foreach (ProjectPolicy::GLOBAL_ENTER_PERMISSIONS as $permission) {
            if ($user->checkPermissionTo($permission, 'web')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Projekte, die die Person öffnen darf: Query-Gegenstück zu ProjectPolicy::view (globales Projektrecht,
     * Mitglied im Projektteam oder in einer Abteilung des Projekts). Beide Regeln müssen gleich bleiben.
     */
    public function scopeEnterableBy(Builder $builder, User $user): Builder
    {
        foreach (ProjectPolicy::GLOBAL_ENTER_PERMISSIONS as $permission) {
            if ($user->can($permission)) {
                return $builder;
            }
        }

        return $builder->where(function (Builder $query) use ($user): void {
            $query->whereHas('users', fn (Builder $users) => $users->whereKey($user->id))
                ->orWhereHas(
                    'departments.users',
                    fn (Builder $users) => $users->whereKey($user->id)
                );
        });
    }
}
