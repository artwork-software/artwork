<?php

namespace Artwork\Modules\User\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Core\Localization\SupportedLocales;
use Artwork\Modules\Permission\Services\TeamPermissionResolver;
use Spatie\Permission\Contracts\Permission as SpatiePermissionContract;
use Artwork\Modules\Availability\Models\Available;
use Artwork\Modules\Availability\Models\HasAvailability;
use Artwork\Modules\Chat\Models\Chat;
use Artwork\Modules\Chat\Models\ChatUser;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\DayService\Models\DayServiceable;
use Artwork\Modules\DayService\Models\Traits\CanHasDayServices;
use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventVerification;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\GlobalNotification\Models\GlobalNotification;
use Artwork\Modules\IndividualTimes\Models\Traits\HasIndividualTimes;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Inventory\Models\ProductBasket;
use Artwork\Modules\MoneySource\Models\MoneySource;
use Artwork\Modules\MoneySource\Models\MoneySourceTask;
use Artwork\Modules\MoneySource\Models\MoneySourceUserPivot;
use Artwork\Modules\Notification\Models\NotificationSetting;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Permission\Models\Permission;
use Artwork\Modules\Project\Models\Comment;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Shift\Models\CompensationDayOff;
use Artwork\Modules\Shift\Models\GlobalQualification;
use Artwork\Modules\Shift\Contracts\Employable;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Shift\Models\ShiftUser;
use Artwork\Modules\Shift\Models\Traits\HasShiftPlanComments;
use Artwork\Modules\Shift\Models\Traits\HasShifts;
use Artwork\Modules\Shift\Models\ShiftQualification;
use Artwork\Modules\Shift\Models\UserShiftQualification;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\User\Models\Traits\HasProfilePhotoCustom;
use Artwork\Modules\User\Services\WorkingHourService;
use Artwork\Modules\Vacation\Models\GoesOnVacation;
use Artwork\Modules\Vacation\Models\Vacationer;
use Artwork\Modules\WorkTime\Models\WorkTimeBooking;
use Artwork\Modules\Crm\Contracts\CrmEntity;
use Artwork\Modules\Crm\Traits\HasCrmContact;
use Artwork\Modules\Crm\Traits\DeletesMirroredCrmContact;
use Artwork\Modules\Crm\Traits\HasCrmFields;
use Artwork\Modules\Workflow\Traits\HasWorkflows;
use Artwork\Modules\Workflow\Contracts\WorkflowSubject;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Laravel\Scout\Searchable;
use LaravelAndVueJS\Traits\LaravelPermissionToVueJS;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasPermissions;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string|null $pending_email
 * @property Carbon $email_verified_at
 * @property Carbon|null $deactivated_at
 * @property int|null $deactivated_by
 * @property string $phone_number
 * @property string $password
 * @property string $two_factor_secret
 * @property string $two_factor_recovery_codes
 * @property string $position
 * @property string $business
 * @property string $description
 * @property string $toggle_hints
 * @property string $remember_token
 * @property int $current_team_id
 * @property int $work_time_balance
 * @property string $profile_photo_path
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property boolean $project_management
 * @property boolean $can_work_shifts
 * @property string $language
 * @property string $profile_photo_url
 * @property float $zoom_factor
 * @property boolean $is_sidebar_opened
 * @property boolean $show_modal_backdrop
 * @property boolean $compact_mode
 * @property boolean $ad_managed
 * @property string|null $ad_identifier
 * @property string $auth_provider
 * @property string|null $auth_provider_id
 * @property string|null $auth_provider_issuer
 * @property array $show_crafts
 * @property bool $at_a_glance
 * @property Collection<Department> $departments
 * @property Collection<Project> $projects
 * @property Collection<Comment> $comments
 * @property Collection<Checklist> $private_checklists
 * @property Collection<Room> $created_rooms
 * @property Collection<Room> $admin_rooms
 * @property Collection<Task> $done_tasks
 * @property Collection<Task> $privateTasks
 * @property Collection<Event> $events
 * @property Collection<Craft> $crafts
 * @property UserShiftCalendarFilter $shift_calendar_filter
 * @property UserCalendarFilter $calendar_filter
 * @property UserCalendarSettings $calendar_settings
 * @property UserDailyViewCalendarSettings $daily_view_calendar_settings
 * @property UserShiftListViewSettings $shift_list_view_settings
 * @property UserShiftPlanSettings $shift_plan_settings
 * @property UserShiftPlanDailySettings $shift_plan_daily_settings
 * @property Collection<Shift> $shifts
 * @property Collection<Permission> $permission
 * @property Collection<Role> $allRoles
 * @property Collection<MoneySource> $money_sources
 * @property Collection<MoneySourceTask> $moneySourceTasks
 * @property Collection<Task> $tasks
 * @property Collection<MoneySource> $accessMoneySources
 * @property Collection<ShiftQualification> $shiftQualifications
 * @property Collection<Craft> $assignedCrafts
 * @property Collection<Shift> $shiftIdsBetweenStartDateAndEndDate
 * @property Collection<UserCalendarAbo> $calendarAbo
 * @property Collection<UserShiftCalendarAbo> $shiftCalendarAbo
 * @property Collection<UserWorkTime> $workTime
 * @property Collection<UserContractAssign> $contract
 * @property Collection<string> $allPermissions
 * @property array $notification_enums_last_sent_dates
 * @property int $bulk_sort_id
 * @property boolean $show_notification_indicator
 * @property int $shift_plan_user_sort_by_id
 * @property boolean $sort_workers_by_qualification
 * @property array $closed_qualification_groups
 * @property boolean $show_qualification_duplicates
 * @property boolean $is_freelancer
 * @property string $sort_type_shift_tab
 * @property int $drawer_height
 * @property boolean $inventory_grid_layout
 * @property boolean $inventory_hide_images
 * @property boolean $checklist_has_projects
 * @property boolean $checklist_no_projects
 * @property boolean $checklist_private_checklists
 * @property boolean $checklist_no_private_checklists
 * @property boolean $checklist_completed_tasks
 * @property boolean $checklist_show_without_tasks
 * @property boolean $is_developer
 * @property array $show_qualifications
 * @property boolean $email_private
 * @property boolean $phone_private
 * @property boolean $daily_view
 * @property boolean $calendar_daily_view
 * @property boolean $shift_plan_daily_view
 * @property int $last_project_id
 * @property array $bulk_column_size
 * @property boolean $show_description_in_bulk
 * @property boolean $group_event_chains_in_bulk
 * @property boolean $shift_period_on_start_date_change
 * @property boolean $use_chat
 * @property string $work_name
 * @property string $work_description
 * @property int $weekly_working_hours
 * @property float $salary_per_hour
 * @property string $salary_description
 * @property Collection<GlobalQualification> $globalQualifications
 */
class User extends Model implements
    AuthenticatableContract,
    AuthorizableContract,
    CanResetPasswordContract,
    HasLocalePreference,
    Vacationer,
    Available,
    DayServiceable,
    WorkflowSubject,
    Employable,
    CrmEntity
{
    use Authenticatable;
    use Authorizable;
    use CanResetPassword;
    use HasApiTokens;
    use HasFactory;
    use HasRoles;
    use HasPermissions {
        HasPermissions::hasPermissionTo as protected hasOwnPermissionTo;
        HasPermissions::getAllPermissions as protected getOwnPermissions;
        HasPermissions::scopePermission as protected scopeOwnPermission;
    }
    //use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;
    use Searchable;
    use GoesOnVacation;
    use HasAvailability;
    use CanHasDayServices;
    use HasIndividualTimes;
    use HasShiftPlanComments;
    use HasShifts;
    use LaravelPermissionToVueJS;
    use HasWorkflows;
    use HasProfilePhotoCustom;
    use HasCrmContact;
    use HasCrmFields;
    use DeletesMirroredCrmContact;

    /**
     * Felder einer Person, die nur als Avatar mit Namens-Tooltip erscheint
     * (Kontaktdaten lädt der Tooltip bei Bedarf nach). deactivated_at färbt den Avatar grau.
     *
     * @var list<string>
     */
    public const AVATAR_FIELDS = ['id', 'first_name', 'last_name', 'full_name', 'profile_photo_url', 'deactivated_at'];

    // All permissions/roles live on the web guard. Without this pin, spatie
    // resolves the guard from auth.defaults.guard, which Authenticate/shouldUse
    // switches to 'api' for Passport requests (app API) — every permission
    // check would then silently fail there.
    protected string $guard_name = 'web';

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone_number',
        'password',
        'position',
        'business',
        'pronouns',
        'description',
        'toggle_hints',
        'opened_checklists',
        'opened_areas',
        'temporary',
        'employStart',
        'employEnd',
        'can_work_shifts',
        'work_name',
        'work_description',
        'weekly_working_hours',
        'salary_per_hour',
        'salary_description',
        'language',
        'zoom_factor',
        'is_sidebar_opened',
        'show_modal_backdrop',
        'compact_mode',
        'show_crafts',
        'opened_crafts',
        'goto_mode',
        'checklist_style',
        'at_a_glance',
        'notification_enums_last_sent_dates',
        'bulk_sort_id',
        'show_notification_indicator',
        'shift_plan_user_sort_by_id',
        'sort_workers_by_qualification',
        'closed_qualification_groups',
        'show_qualification_duplicates',
        'is_freelancer',
        'sort_type_shift_tab',
        'drawer_height',
        'inventory_grid_layout',
        'inventory_hide_images',
        'checklist_has_projects',
        'checklist_no_projects',
        'checklist_private_checklists',
        'checklist_no_private_checklists',
        'checklist_completed_tasks',
        'checklist_show_without_tasks',
        'is_developer',
        'show_qualifications',
        'email_private',
        'phone_private',
        'daily_view',
        'calendar_daily_view',
        'shift_plan_daily_view',
        'share_calendar_date',
        'entities_per_page',
        'last_project_id',
        'bulk_column_size',
        'show_description_in_bulk',
        'group_event_chains_in_bulk',
        'shift_period_on_start_date_change',
        'budget_account_display',
        'show_project_team_names',
        'use_chat',
        'work_time_balance',
        'chat_popup_position',
        'chat_push_notification',
        'ad_managed',
        'ad_identifier',
        'auth_provider',
        'auth_provider_id',
        'auth_provider_issuer',
        'is_time_preset_open'
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'ai_access_granted_at' => 'datetime',
        'deactivated_at' => 'datetime',
        'opened_checklists' => 'array',
        'opened_areas' => 'array',
        'toggle_hints' => 'boolean',
        'temporary' => 'boolean',
        'can_work_shifts' => 'boolean',
        'zoom_factor' => 'float',
        'is_sidebar_opened' => 'boolean',
        'show_modal_backdrop' => 'boolean',
        'compact_mode' => 'boolean',
        'show_crafts' => 'array',
        'opened_crafts' => 'array',
        'at_a_glance' => 'boolean',
        'notification_enums_last_sent_dates' => 'array',
        'show_notification_indicator' => 'boolean',
        'is_freelancer' => 'boolean',
        'inventory_grid_layout' => 'boolean',
        'inventory_hide_images' => 'boolean',
        'checklist_has_projects' => 'boolean',
        'checklist_no_projects' => 'boolean',
        'checklist_private_checklists' => 'boolean',
        'checklist_no_private_checklists' => 'boolean',
        'checklist_completed_tasks' => 'boolean',
        'checklist_show_without_tasks' => 'boolean',
        'is_developer' => 'boolean',
        'is_deleted_placeholder' => 'boolean',
        'show_qualifications' => 'array',
        'sort_workers_by_qualification' => 'boolean',
        'closed_qualification_groups' => 'array',
        'show_qualification_duplicates' => 'boolean',
        'email_private' => 'boolean',
        'phone_private' => 'boolean',
        'daily_view' => 'boolean',
        'calendar_daily_view' => 'boolean',
        'shift_plan_daily_view' => 'boolean',
        'share_calendar_date' => 'boolean',
        'bulk_column_size' => 'array',
        // zuletzt im Künstlerplan gewählte Terminarten (Vorauswahl beim nächsten Export)
        'artist_plan_event_type_ids' => 'array',
        'show_description_in_bulk' => 'boolean',
        'group_event_chains_in_bulk' => 'boolean',
        'shift_period_on_start_date_change' => 'boolean',
        'show_project_team_names' => 'boolean',
        'use_chat' => 'boolean',
        'chat_push_notification' => 'boolean',
        'is_time_preset_open' => 'boolean',
        'ad_managed' => 'boolean',
    ];

    /**
     * Gehalts-, Vertrags- und Zeitkontofelder sowie IdP-Kennungen sind versteckt: rohe User-Models
     * landen in Suchen, Chats, Broadcasts und Verläufen. Legitime Ausgabe nur über Resources (z. B.
     * UserShowResource, greift direkt auf das Attribut zu) hinter der jeweiligen Sichtprüfung.
     */
    protected $hidden = [
        'password',
        // KI-Freischaltung (nur per Konsole): taucht in keinem Payload auf, auch nicht für Admins
        'ai_access_granted_at',
        // reine Vorauswahl des Künstlerplans, gehört in keinen Payload
        'artist_plan_event_type_ids',
        'pending_email',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
        'salary_per_hour',
        'salary_description',
        'weekly_working_hours',
        'is_deleted_placeholder',
        'work_time_balance',
        'employStart',
        'employEnd',
        'temporary',
        'auth_provider_id',
        'ad_identifier',
        'is_developer',
        'deactivated_by',
    ];

    protected $appends = [
        'profile_photo_url',
        'full_name',
        'type',
    ];

    /**
     * Beziehung zum InventoryUserFilter
     *
     * @return HasOne<\Artwork\Modules\Inventory\Models\InventoryUserFilter, $this>
     */
    public function inventoryUserFilter(): HasOne
    {
        return $this->hasOne(\Artwork\Modules\Inventory\Models\InventoryUserFilter::class, 'user_id');
    }

    /**
     * Als privat markierte Kontaktdaten sieht nur die Person selbst oder wer "can view private user info"
     * hat (Admins via Gate::before). Ohne Betrachter*in (Jobs, Konsole) gibt es keine Freigabe.
     */
    public function privateContactDataVisibleTo(?self $viewer): bool
    {
        if ($viewer === null) {
            return false;
        }

        return $viewer->is($this) || $viewer->can(PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO->value);
    }

    public function visibleEmailFor(?self $viewer): ?string
    {
        return !$this->getAttribute('email_private') || $this->privateContactDataVisibleTo($viewer)
            ? $this->getAttribute('email')
            : null;
    }

    public function visiblePhoneNumberFor(?self $viewer): ?string
    {
        return !$this->getAttribute('phone_private') || $this->privateContactDataVisibleTo($viewer)
            ? $this->getAttribute('phone_number')
            : null;
    }

    /**
     * Rohe Serialisierung (Inertia-Props, JSON, Broadcasts) blendet private Kontaktdaten für die
     * angemeldete Person aus. Ohne Web-Login (Jobs, Konsole) bleibt die Ausgabe unverändert.
     * FALLE: Das greift nur, wenn email_private/phone_private mitgeladen sind – bei select()-Listen mit
     * email/phone_number die Flags mit selektieren.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $attributes = parent::toArray();
        $viewer = Auth::guard('web')->user();

        if (!$viewer instanceof self) {
            return $attributes;
        }

        if (array_key_exists('email', $attributes)) {
            $attributes['email'] = $this->visibleEmailFor($viewer);
        }
        if (array_key_exists('phone_number', $attributes)) {
            $attributes['phone_number'] = $this->visiblePhoneNumberFor($viewer);
        }

        return $attributes;
    }

    public function getTypeAttribute(): string
    {
        return 'user';
    }

    /**
     * Ist der Account an einen externen Identity Provider (OIDC/LDAP) gebunden?
     * Dann übernimmt der IdP die Credential-Prüfung; lokaler Passwort-Login
     * und -Reset sind für diesen Account deaktiviert.
     */
    public function isIdpBound(): bool
    {
        return $this->auth_provider !== null && $this->auth_provider !== 'local';
    }

    public function isProvider(string $provider): bool
    {
        return $this->auth_provider === $provider;
    }

    /**
     * IdP-gebundene Accounts haben keinen lokalen Passwort-Reset. Der Versand
     * wird still unterdrückt (kein User-Enumeration-Leak), Break-Glass setzt den
     * Account zuvor auf 'local' zurück und aktiviert den Reset damit wieder.
     */
    /**
     * Mails und Benachrichtigungen in der Sprache der Empfänger:in rendern, nicht in der des
     * Auslösers (Laravel nutzt das beim Versand automatisch).
     */
    public function preferredLocale(): ?string
    {
        $language = $this->getAttribute('language');

        return SupportedLocales::isSupported($language) ? $language : null;
    }

    public function sendPasswordResetNotification($token): void
    {
        if ($this->isIdpBound()) {
            return;
        }

        // Entspricht dem Standard-Verhalten des CanResetPassword-Traits; die
        // konkrete Mail wird in FortifyServiceProvider via ResetPassword::toMailUsing
        // angepasst. parent:: ist hier nicht nutzbar, da das Trait auf dieser
        // Klasse selbst liegt.
        $this->notify(new \Illuminate\Auth\Notifications\ResetPassword($token));
    }

    /**
     * @return HasMany<ProductBasket, $this>
     */
    public function productBasket(): HasMany
    {
        return $this->hasMany(ProductBasket::class, 'user_id', 'id');
    }

    public function shiftCalendarAbo(): hasOne
    {
        return $this->hasOne(UserShiftCalendarAbo::class);
    }

    public function calendarAbo(): hasOne
    {
        return $this->hasOne(UserCalendarAbo::class);
    }

    public function getFullNameAttribute(): string
    {
        return $this->first_name . ' ' . $this->last_name;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->last_name . ', ' . $this->first_name;
    }

    /**
     * @return HasOne<UserCalendarSettings, $this>
     */
    //@todo: fix phpcs error - refactor function name to calendarSettings
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function calendar_settings(): HasOne
    {
        return $this->hasOne(UserCalendarSettings::class)
            ->withAttributes(['calendar_scope' => UserCalendarSettings::SCOPE_CALENDAR]);
    }

    /**
     * Anzeigeeinstellungen des Planungskalenders (eigene Zeile, unabhängig vom Kalender).
     * @return HasOne<UserCalendarSettings, $this>
     */
    public function planningCalendarSettings(): HasOne
    {
        return $this->hasOne(UserCalendarSettings::class)
            ->withAttributes(['calendar_scope' => UserCalendarSettings::SCOPE_PLANNING]);
    }

    /**
     * @return HasOne<UserDailyViewCalendarSettings, $this>
     */
    //@todo: fix phpcs error - refactor function name to dailyViewCalendarSettings
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function daily_view_calendar_settings(): HasOne
    {
        return $this->hasOne(UserDailyViewCalendarSettings::class)
            ->withAttributes(['calendar_scope' => UserDailyViewCalendarSettings::SCOPE_CALENDAR]);
    }

    /**
     * Tagesansicht-Einstellungen des Planungskalenders.
     * @return HasOne<UserDailyViewCalendarSettings, $this>
     */
    public function planningDailyViewCalendarSettings(): HasOne
    {
        return $this->hasOne(UserDailyViewCalendarSettings::class)
            ->withAttributes(['calendar_scope' => UserDailyViewCalendarSettings::SCOPE_PLANNING]);
    }

    /**
     * Einstellungszeile der jeweiligen Kalenderansicht; fehlt sie (neues Konto), wird sie angelegt.
     */
    public function calendarSettingsFor(
        bool $isPlanning,
        bool $isDailyView
    ): UserCalendarSettings|UserDailyViewCalendarSettings {
        $relation = match (true) {
            $isPlanning && $isDailyView => 'planningDailyViewCalendarSettings',
            $isPlanning => 'planningCalendarSettings',
            $isDailyView => 'daily_view_calendar_settings',
            default => 'calendar_settings',
        };

        // Planungszeilen nicht als Relation cachen: auth.user würde sie sonst zusätzlich serialisieren
        $settings = $isPlanning && !$this->relationLoaded($relation)
            ? $this->{$relation}()->first()
            : $this->getAttribute($relation);
        if ($settings === null) {
            $settings = $this->{$relation}()->create();
            if (!$isPlanning) {
                $this->setRelation($relation, $settings);
            }
        }

        return $settings;
    }

    /**
     * @return HasOne<UserShiftListViewSettings, $this>
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- wird als Attribut shift_list_view_settings gelesen
    public function shift_list_view_settings(): HasOne
    {
        return $this->hasOne(UserShiftListViewSettings::class);
    }

    /**
     * @return HasOne<UserShiftPlanSettings, $this>
     */
    //@todo: fix phpcs error - refactor function name to shiftPlanSettings
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function shift_plan_settings(): HasOne
    {
        return $this->hasOne(UserShiftPlanSettings::class);
    }

    /**
     * @return HasOne<UserShiftPlanDailySettings, $this>
     */
    //@todo: fix phpcs error - refactor function name to shiftPlanDailySettings
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function shift_plan_daily_settings(): HasOne
    {
        return $this->hasOne(UserShiftPlanDailySettings::class);
    }

    /**
     * @return array<string>
     */
    public function getFormattedVacationDays(): array
    {
        $vacations = $this->vacations;
        $returnInterval = [];
        foreach ($vacations as $vacation) {
            $start = Carbon::parse($vacation->from);
            $end = Carbon::parse($vacation->until);

            $interval = CarbonPeriod::create($start, $end);

            foreach ($interval as $date) {
                $returnInterval[] = $date->format('Y-m-d');
            }
        }
        return $returnInterval;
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
     * @return HasMany<NotificationSetting, $this>
     */
    public function notificationSettings(): HasMany
    {
        return $this->hasMany(NotificationSetting::class);
    }

    /**
     * @return BelongsToMany<Department, $this>
     */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class);
    }

    /**
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)
            ->withPivot('access_budget', 'is_manager', 'can_write');
    }

    /**
     * @return BelongsToMany<ProjectRole, $this>
     */
    public function defaultProjectRoles(): BelongsToMany
    {
        return $this->belongsToMany(ProjectRole::class, 'default_project_role_user');
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * @return HasMany<Checklist, $this>
     */
    //@todo: fix phpcs error - refactor function name to privateChecklists
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function private_checklists(): HasMany
    {
        return $this->hasMany(Checklist::class);
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function createdRooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * @return BelongsToMany<Room, $this>
     */
    public function adminRooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'room_user');
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function doneTasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * @return HasManyThrough<Task, Checklist, $this>
     */
    public function privateTasks(): HasManyThrough
    {
        return $this->hasManyThrough(Task::class, Checklist::class);
    }

    /**
     * @return HasOne<GlobalNotification, $this>
     */
    public function globalNotification(): HasOne
    {
        return $this->hasOne(GlobalNotification::class, 'created_by');
    }

    /**
     * @return HasMany<MoneySource, $this>
     */
    //@todo: fix phpcs error - refactor function name to moneySources
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function money_sources(): HasMany
    {
        return $this->hasMany(MoneySource::class, 'creator_id');
    }

    /**
     * @return HasMany<MoneySourceTask, $this>
     */
    public function moneySourceTasks(): HasMany
    {
        return $this->hasMany(MoneySourceTask::class, 'user_id');
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'user_id');
    }

    /**
     * @return BelongsToMany<MoneySource, $this>
     */
    public function accessMoneySources(): BelongsToMany
    {
        return $this->belongsToMany(MoneySource::class, 'money_source_users')
            ->withPivot(['competent', 'write_access'])
            ->using(MoneySourceUserPivot::class);
    }

    /**
     * @return HasOne<UserCalendarFilter, $this>
     */
    //@todo: fix phpcs error - refactor function name to calendarFilter
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function calendar_filter(): HasOne
    {
        return $this->hasOne(UserCalendarFilter::class);
    }

    /**
     * @return HasOne<UserShiftCalendarFilter, $this>
     */
    //@todo: fix phpcs error - refactor function name to shiftCalendarFilter
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function shift_calendar_filter(): HasOne
    {
        return $this->hasOne(UserShiftCalendarFilter::class);
    }

    /**
     * New Filter for Calendar
     * @return HasMany<UserFilter, $this>
     */
    public function userFilters(): HasMany
    {
        return $this->hasMany(UserFilter::class, 'user_id', 'id');
    }

    /**
     * @return HasMany<UserFilterTemplate, $this>
     */
    public function userFilterTemplates(): HasMany
    {
        return $this->hasMany(UserFilterTemplate::class, 'user_id', 'id');
    }

    /**
     * @return HasOne<UserCommentedBudgetItemsSetting, $this>
     */
    public function commentedBudgetItemsSetting(): HasOne
    {
        return $this->hasOne(UserCommentedBudgetItemsSetting::class);
    }

    /**
     * @return BelongsToMany<Craft, $this>
     */
    public function crafts(): BelongsToMany
    {
        return $this->belongsToMany(Craft::class, 'craft_users');
    }

    /**
     * @return MorphToMany<Craft, $this>
     */
    public function assignedCrafts(): MorphToMany
    {
        return $this->morphToMany(Craft::class, 'craftable');
    }


    /**
     * @return HasOne<UserWorkerShiftPlanFilter, $this>
     */
    public function workerShiftPlanFilter(): HasOne
    {
        return $this->hasOne(UserWorkerShiftPlanFilter::class);
    }

    /**
     * @return HasOne<UserInventoryArticlePlanFilter, $this>
     */
    public function inventoryArticlePlanFilter(): HasOne
    {
        return $this->hasOne(UserInventoryArticlePlanFilter::class);
    }

    /**
     * @return HasOne<UserContractFilter, $this>
     */
    public function contractFilter(): HasOne
    {
        return $this->hasOne(UserContractFilter::class);
    }

    /**
     * Berechtigungs-Gruppen: zusätzlich zu den eigenen Rechten (direkt und über Rollen) zählt, was die Teams der
     * Person vergeben. Damit greifen geerbte Rechte an jeder Stelle, die can() oder hasPermissionTo() fragt.
     */
    public function hasPermissionTo(
        string|int|SpatiePermissionContract|\BackedEnum $permission,
        ?string $guardName = null
    ): bool {
        if ($this->hasOwnPermissionTo($permission, $guardName)) {
            return true;
        }

        $inherited = app(TeamPermissionResolver::class)->permissionNamesFor($this);
        if ($inherited === []) {
            return false;
        }

        return in_array($this->filterPermission($permission, $guardName)->name, $inherited, true);
    }

    /**
     * Eigene Rechte (direkt und über Rollen) plus die über Teams geerbten.
     *
     * @return \Illuminate\Support\Collection<int, \Spatie\Permission\Contracts\Permission>
     */
    public function getAllPermissions(): \Illuminate\Support\Collection
    {
        $permissions = $this->getOwnPermissions();
        $inherited = app(TeamPermissionResolver::class)->permissionNamesFor($this);
        if ($inherited === []) {
            return $permissions;
        }

        return $permissions
            ->merge(\Artwork\Modules\Permission\Models\Permission::query()->whereIn('name', $inherited)->get())
            ->unique('id')
            ->sort()
            ->values();
    }

    /**
     * Personen mit einem Recht finden (User::permission(...)): auch die, die es nur über ein Team haben.
     *
     * @param Builder<User> $query
     * @param array<int, mixed>|\Illuminate\Support\Collection<int, mixed>|mixed $permissions
     * @return Builder<User>
     */
    public function scopePermission(
        Builder $query,
        string|int|array|SpatiePermissionContract|\Illuminate\Support\Collection|\BackedEnum $permissions,
        bool $without = false
    ): Builder {
        $permissionIds = array_map(
            static fn ($permission): int => (int) $permission->getKey(),
            $this->convertToPermissionModels($permissions)
        );
        $viaTeam = static fn ($sub) => $sub
            ->select('department_user.user_id')
            ->from('department_user')
            ->join('department_permission', 'department_permission.department_id', '=', 'department_user.department_id')
            ->whereIn('department_permission.permission_id', $permissionIds);
        $userKey = $this->qualifyColumn($this->getKeyName());

        if ($without) {
            return $this->scopeOwnPermission($query, $permissions, true)->whereNotIn($userKey, $viaTeam);
        }

        return $query->where(function (Builder $either) use ($permissions, $viaTeam, $userKey): void {
            $this->scopeOwnPermission($either, $permissions)->orWhereIn($userKey, $viaTeam);
        });
    }

    /**
     * Eigene Rechte der Person (direkt und über Rollen), ohne die über Teams geerbten: die Liste, die auf der
     * Rechteseite der Person gesetzt und gespeichert wird.
     *
     * @return list<string>
     */
    public function ownPermissionNames(): array
    {
        return $this->getOwnPermissions()->pluck('name')->values()->all();
    }

    /**
     * @return string[]
     */
    public function allPermissions(): array
    {
        if (!$this->exists) {
            return [];
        }
        return $this->getAllPermissions()->pluck('name')->toArray();
    }

    /**
     * @return string[]
     */
    public function allRoles(): array
    {
        if (!$this->exists) {
            return [];
        }

        return $this->roles()->pluck('name')->toArray();
    }

    /**
     * Per-User gecachte Inertia-Share-Daten (HandleInertiaRequests) invalidieren.
     * Nach Rollen-/Rechteänderungen aufrufen, damit der User nicht bis zum
     * Cache-TTL (5 Min.) mit veralteter Navigation/Berechtigung arbeitet.
     */
    public function forgetCachedShareData(): void
    {
        static::forgetCachedShareDataForIds([$this->id]);
    }

    /**
     * Wie forgetCachedShareData(), aber für mehrere User-IDs ohne Model-Load —
     * für Stellen, die Rechte über Pivots ändern (Raum-Admins, Event-Verifier,
     * Workflow-User, Craft-Planer).
     *
     * @param iterable<int|string> $userIds
     */
    public static function forgetCachedShareDataForIds(iterable $userIds): void
    {
        // Über Teams geerbte Rechte gelten ab sofort neu (Mitgliedschaft oder Team-Rechte geändert)
        app(TeamPermissionResolver::class)->flush();
        foreach ($userIds as $userId) {
            \Illuminate\Support\Facades\Cache::forget("user:{$userId}:roles_permissions");
            \Illuminate\Support\Facades\Cache::forget("user:{$userId}:can_see_incoming_requests");
            \Illuminate\Support\Facades\Cache::forget("user:{$userId}:event_verifications_menu");
            \Illuminate\Support\Facades\Cache::forget("user:{$userId}:shift_workflow_flags");
        }
    }


    /**
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->first_name . ' ' . $this->last_name,
            'profile_photo_url' => $this->profile_photo_url,
            'profile_photo_path' => $this->profile_photo_path,
            'position' => $this->position,
            'business' => $this->business,
            // Als privat markierte Kontaktdaten nicht in den Suchindex: sonst ließe sich über die Suche
            // prüfen, wem eine Adresse/Nummer gehört.
            'phone_number' => $this->phone_private ? null : $this->phone_number,
            'email' => $this->email_private ? null : $this->email,
            'use_chat' => $this->use_chat,
        ];
    }


    /**
     * Jedes Wort der Eingabe (getrennt durch Leerzeichen oder Komma) muss den Anfang eines
     * Namensteils im Vor- oder Nachnamen treffen, so finden „Max Muster“, „Muster, Max“ und
     * „Lüd“ (bei „Müller-Lüdenscheidt“) dieselbe Person.
     */
    public function scopeNameOrLastNameLike(Builder $builder, string $name): Builder
    {
        $terms = preg_split('/[\s,]+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $builder->where(function (Builder $query) use ($terms): void {
            foreach ($terms as $term) {
                $escapedTerm = addcslashes($term, '%_\\');
                $query->where(function (Builder $termQuery) use ($escapedTerm): void {
                    foreach (['first_name', 'last_name'] as $column) {
                        $termQuery
                            ->orWhere($column, 'like', $escapedTerm . '%')
                            ->orWhere($column, 'like', '% ' . $escapedTerm . '%')
                            ->orWhere($column, 'like', '%-' . $escapedTerm . '%');
                    }
                });
            }
        });
    }


    /**
     * KI-Freischaltung (ARTWORK-352): Voraussetzung für alles, was mit KI zu tun hat — KI-Bar,
     * KI-Einstellungen, KI-Keys, Maschinen-API. Bewusst kein Spatie-Recht und nicht fillable:
     * weder Rollen noch der Admin-Bypass aus Gate::before noch irgendeine Oberfläche erreichen sie.
     * Vergabe nur per Konsole: `User::find($id)->grantAiAccess();`
     */
    public function hasAiAccess(): bool
    {
        return $this->ai_access_granted_at !== null;
    }

    public function grantAiAccess(): void
    {
        $this->forceFill(['ai_access_granted_at' => now()])->save();
        $this->forgetCachedShareData();
    }

    public function revokeAiAccess(): void
    {
        $this->forceFill(['ai_access_granted_at' => null])->save();
        $this->forgetCachedShareData();
    }

    public function getHasProjectManagerPermission(): bool
    {
        return $this->hasPermissionTo(PermissionEnum::PROJECT_MANAGEMENT->value)
            || $this->hasRole(RoleEnum::ARTWORK_ADMIN->value);
    }

    /**
     * @return HasOne<UserUserManagementSetting, $this>
     */
    public function projectFilterAndSortSetting(): HasOne
    {
        return $this->hasOne(
            UserUserManagementSetting::class,
            'user_id',
            'id'
        );
    }

    /**
     * @return HasOne<UserUserManagementSetting, $this>
     */
    public function userFilterAndSortSetting(): HasOne
    {
        return $this->hasOne(
            UserUserManagementSetting::class,
            'user_id',
            'id'
        );
    }


    /**
     * @return HasOne<Project, $this>
     */
    public function lastProject(): HasOne
    {
        return $this->hasOne(Project::class, 'id', 'last_project_id');
    }

    /**
     * @return BelongsToMany<Chat, $this>
     */
    public function chats(): BelongsToMany
    {
        return $this->belongsToMany(Chat::class, 'chat_users')
            ->using(ChatUser::class);
    }

    /**
     * @return BelongsToMany<EventType, $this>
     */
    public function verifiableEventTypes(): BelongsToMany
    {
        return $this->belongsToMany(EventType::class, 'event_type_user');
    }

    /**
     * @return MorphMany<EventVerification, $this>
     */
    public function eventVerifications(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(EventVerification::class, 'verifier');
    }

    /**
     * @return HasMany<UserWorkTime, $this>
     */
    public function workTimes(): HasMany
    {
        return $this->hasMany(UserWorkTime::class, 'user_id', 'id');
    }

    public function getNextWorkTime(): ?UserWorkTime
    {
        return $this->workTimes()
            ->whereDate('valid_from', '>', now())
            ->orderBy('valid_from')
            ->first();
    }

    public function getCurrentWorkTime(): ?UserWorkTime
    {
        // DATE-Spalten gegen das Datum vergleichen: gegen now() fiele der letzte Gültigkeitstag ab 00:00:01 raus
        $today = now()->toDateString();
        return $this->workTimes()
            ->where(function ($q) use ($today): void {
                $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today);
            })
            ->where(function ($q) use ($today): void {
                $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today);
            })
            ->orderByDesc('valid_from')
            ->first();
    }

    /**
     * Alle Vertragszeiträume der Person (Historie), ältester zuerst; valid_from null = offen ab Beginn.
     * @return HasMany<UserContractAssign, $this>
     */
    public function contractAssigns(): HasMany
    {
        return $this->hasMany(UserContractAssign::class, 'user_id', 'id')
            ->orderByRaw('valid_from IS NULL DESC')
            ->orderBy('valid_from')
            ->orderBy('id');
    }

    /**
     * Am Stichtag gültiger Vertragszeitraum (Default heute). Bei Überlappung gewinnt der jüngste
     * valid_from. Nutzt die geladene Historie (contractAssigns), sonst eine Abfrage.
     */
    public function contractAssignFor(?Carbon $date = null): ?UserContractAssign
    {
        $day = ($date ?? Carbon::today())->copy()->startOfDay();

        if ($this->relationLoaded('contractAssigns')) {
            return $this->contractAssigns
                ->filter(fn (UserContractAssign $assign): bool => $assign->coversDate($day))
                ->sortByDesc(fn (UserContractAssign $assign): string => $assign->valid_from?->toDateString() ?? '')
                ->first();
        }

        return $this->newContractAssignQuery()
            ->validOn($day)
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Vertragsabschnitte in [$from, $to]: aufeinanderfolgende Tage mit demselben gültigen Vertragszeitraum
     * (contractAssignFor), assign null = an diesen Tagen kein Vertrag. Berechnet aus den Grenzen valid_from und
     * valid_until der Historie statt Tag für Tag: Nur an diesen Grenzen kann sich der gültige Zeitraum ändern,
     * aufgelöst wird je Grenze einmal. Lädt die Historie einmal mit (contractAssigns.userContract).
     *
     * @return list<array{assign: UserContractAssign|null, from: Carbon, until: Carbon, days: int}>
     */
    public function contractSegmentsBetween(Carbon $from, Carbon $to): array
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();
        if ($end->lt($start)) {
            return [];
        }

        $this->loadMissing('contractAssigns.userContract');

        $boundaries = [$start->toDateString() => $start];
        foreach ($this->contractAssigns as $assign) {
            $candidates = [
                $assign->valid_from?->copy()->startOfDay(),
                $assign->valid_until?->copy()->startOfDay()->addDay(),
            ];
            foreach ($candidates as $boundary) {
                if ($boundary !== null && $boundary->gt($start) && $boundary->lte($end)) {
                    $boundaries[$boundary->toDateString()] = $boundary;
                }
            }
        }
        ksort($boundaries);
        $boundaries = array_values($boundaries);

        $segments = [];
        foreach ($boundaries as $index => $boundary) {
            $until = isset($boundaries[$index + 1]) ? $boundaries[$index + 1]->copy()->subDay() : $end->copy();
            $assign = $this->contractAssignFor($boundary);
            $days = (int) round($boundary->diffInDays($until)) + 1;
            $last = array_key_last($segments);
            if ($last !== null && $segments[$last]['assign']?->id === $assign?->id) {
                $segments[$last]['until'] = $until;
                $segments[$last]['days'] += $days;
                continue;
            }
            $segments[] = ['assign' => $assign, 'from' => $boundary->copy(), 'until' => $until, 'days' => $days];
        }

        return $segments;
    }

    /**
     * Abwärtskompatibel: der HEUTE gültige Vertragszeitraum als HasOne (auch für with('contract'),
     * whereHas('contract'), $user->contract). Eager-Load: die Sortierung gilt für die gesamte Abfrage,
     * Eloquent nimmt je Person den ersten Treffer = jüngster valid_from (NULL sortiert bei DESC zuletzt).
     * @return HasOne<UserContractAssign, $this>
     */
    public function contract(): HasOne
    {
        return $this->hasOne(UserContractAssign::class, 'user_id', 'id')
            ->validOn(Carbon::today())
            ->orderByDesc('valid_from')
            ->orderByDesc('id');
    }

    private function newContractAssignQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return UserContractAssign::query()->with('userContract')->where('user_id', $this->id);
    }

    /**
     * @return HasMany<WorkTimeBooking, $this>
     */
    public function workTimeBookings(): HasMany
    {
        return $this->hasMany(WorkTimeBooking::class, 'user_id', 'id');
    }

    /**
     * @return HasMany<CompensationDayOff, $this>
     */
    public function compensationDayOffs(): HasMany
    {
        return $this->hasMany(CompensationDayOff::class, 'user_id', 'id');
    }

    public function getFormatedWorkTimeBalanceAttribute(): string
    {
        // "HH:MM" mit Vorzeichen; Betrag zuerst, sonst wird aus -30 "-1:-30"
        $balance = (int) $this->work_time_balance;
        $absolute = abs($balance);

        return sprintf('%s%02d:%02d', $balance < 0 ? '-' : '', intdiv($absolute, 60), $absolute % 60);
    }

    public function canHaveWorkflow(string $workflowType): bool
    {
        return in_array($workflowType, [
            'shift_rule_validation',
            'work_time_approval'
        ]);
    }

    public function getWorkflowSubjectInfo(): array
    {
        return [
            'type' => 'user',
            'name' => $this->full_name,
            'email' => $this->email
        ];
    }

    public function activeWorkContract(?Carbon $date = null)
    {
        $contractAssign = $this->contractAssignFor($date);
        return $contractAssign?->userContract;
    }

    public function getActiveShiftRules()
    {
        $activeContract = $this->activeWorkContract();
        if (!$activeContract) {
            return collect();
        }

        return $activeContract->shiftRules()
            ->where('is_active', true)
            ->get();
    }

    /**
     * Exclude the placeholder "Deleted user" from Scout indexing. Deaktivierte Accounts fallen ebenfalls
     * heraus – damit tauchen sie in keiner Personensuche (Team, Schicht, Aufgaben, Chat …) mehr auf.
     */
    public function shouldBeSearchable(): bool
    {
        return !$this->is_deleted_placeholder && !$this->isDeactivated();
    }

    /**
     * Payload-Feld deactivated_at (ISO-8601) für Avatare und Tooltips: null für aktive Accounts und für
     * Nicht-User (Freelancer, Dienstleister, CRM-Kontakte) – so auch in gemischten Personenlisten nutzbar.
     */
    public static function deactivatedAtFor(mixed $subject): ?string
    {
        if (!$subject instanceof self) {
            return null;
        }
        $deactivatedAt = $subject->getAttribute('deactivated_at');

        return $deactivatedAt instanceof \DateTimeInterface ? $deactivatedAt->format(DATE_ATOM) : null;
    }

    /**
     * Deaktiviert: Login gesperrt, Account samt Zuordnungen bleibt erhalten und sichtbar.
     */
    public function isDeactivated(): bool
    {
        return $this->getAttribute('deactivated_at') !== null;
    }

    /**
     * Ist der Account an diesem Tag (oder später) deaktiviert? Ab dem Deaktivierungstag gilt kein Soll mehr.
     */
    public function isDeactivatedOn(Carbon $day): bool
    {
        $deactivatedAt = $this->getAttribute('deactivated_at');

        return $deactivatedAt !== null && $day->copy()->startOfDay()->gte($deactivatedAt->copy()->startOfDay());
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<self, $this>
     */
    public function deactivatedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'deactivated_by', 'id', 'deactivatedBy');
    }

    public function scopeActive(Builder $builder): Builder
    {
        return $builder->whereNull($builder->qualifyColumn('deactivated_at'));
    }

    public function scopeDeactivated(Builder $builder): Builder
    {
        return $builder->whereNotNull($builder->qualifyColumn('deactivated_at'));
    }

    /**
     * Aktive Personen plus deaktivierte, die im Zeitraum noch Schichten haben (Dienstplan: bestehende
     * Zuteilungen bleiben sichtbar). Ohne Zeitraum nur aktive.
     */
    public function scopeActiveOrWithShiftsBetween(Builder $builder, ?Carbon $start, ?Carbon $end): Builder
    {
        return $builder->where(function (Builder $query) use ($start, $end): void {
            $query->whereNull($query->qualifyColumn('deactivated_at'));
            if ($start !== null && $end !== null) {
                $query->orWhereHas('shifts', function (Builder $shiftQuery) use ($start, $end): void {
                    $shiftQuery->where('shifts.start_date', '<=', $end)
                        ->where('shifts.end_date', '>=', $start);
                });
            }
        });
    }

    /**
     * Convenience scope to hide the placeholder user in queries. Über das Flag, nie über die E-Mail:
     * eine Adresse kann sich jedes Konto selbst geben.
     */
    public function scopeExcludeDeletedPlaceholder(Builder $builder): Builder
    {
        return $builder->where($builder->qualifyColumn('is_deleted_placeholder'), false);
    }

    /**
     * @return BelongsToMany<InventoryTag, $this>
     */
    public function inventoryTagsWithEditPermission(): BelongsToMany
    {
        return $this->belongsToMany(
            InventoryTag::class,
            'inventory_tag_user',
            'user_id',
            'inventory_tag_id'
        );
    }

    public function getCrmFields(): array
    {
        return array_merge(
            $this->getSharedCrmFields(),
            [
                'Position' => 'position',
                'Business' => 'business',
            ],
            $this->getWorkProfileCrmFields(),
        );
    }

    /**
     * Privat markierte E-Mail/Telefonnummer wird nicht in den (nicht vertraulichen) CRM-Kontakt kopiert.
     *
     * @return array<int, string>
     */
    protected function privateCrmFields(): array
    {
        $privateFields = [];

        if ($this->getAttribute('email_private')) {
            $privateFields[] = 'Email';
        }

        if ($this->getAttribute('phone_private')) {
            $privateFields[] = 'Telefon';
        }

        return $privateFields;
    }

    public function getCrmDisplayName(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function getCrmContactTypeSlug(): string
    {
        return 'user';
    }
}
