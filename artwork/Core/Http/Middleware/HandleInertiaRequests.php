<?php

namespace Artwork\Core\Http\Middleware;

use App\Settings\EventSettings;
use App\Settings\GeneralCalendarSettings;
use Artwork\Core\Localization\SupportedLocales;
use Artwork\Modules\AiAssistant\Services\AiAssistantAccess;
use Artwork\Modules\ExternalAccess\Services\ExternalAccessSettingsResolver;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Permission\Models\Permission;
use Artwork\Modules\Project\Services\ProjectService;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\SageApiSettings\Services\SageApiSettingsService;
use Artwork\Modules\Shift\Models\ShiftCommitWorkflowUser;
use Artwork\Modules\Ticketing\Services\TicketingConnectionService;
use Artwork\Modules\User\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly ModuleSettingsService $moduleSettingsService,
        private readonly ProjectService $projectService
    ) {
    }

    /**
     * Axios-/Fetch-Aufruf ohne Inertia-Header (JSON-Endpunkte, z. B. Dienstplan-Aktionen, Komponenten der
     * Projekt-Tabs, Kalender-Monate). Die geteilten Props landen nur in Inertia-Seitenantworten — für diese
     * Requests liefen die Settings-, Rollen- und Workflow-Abfragen von share() bisher bei jedem Aufruf umsonst.
     */
    public static function isPlainXhrRequest(Request $request): bool
    {
        return $request->ajax() && !$request->header('X-Inertia');
    }

    /**
     * @return array<string, mixed>
     * @throws \JsonException
     */
    //@todo: fix phpcs error - complexity too high
    //phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
    public function share(Request $request): array
    {
        if (self::isPlainXhrRequest($request)) {
            return parent::share($request);
        }

        $generalSettings = app(GeneralSettings::class);
        $lendingSettings = app(\Artwork\Modules\Inventory\Settings\InventoryLendingSettings::class);
        $generalCalendarSettings = app(GeneralCalendarSettings::class);
        $eventSettings = app(EventSettings::class);
        // "Termine immer direkt buchbar": keine Raumanfragen, keine Verifizierung (Menü/Seiten/Dialoge)
        $alwaysDirectBooking = (bool) ($eventSettings->always_direct_booking ?? false);

        $user = Auth::user();
        // Settings-Relationen werden hier (vor den Controllern) gelesen und sowohl als Top-Level-Props
        // als auch via auth.user serialisiert. Fehlt der Datensatz (frisch angelegter User / Erstaufruf),
        // einmalig anlegen statt null zu teilen – sonst lesen Kalender-/Schichtplan-Komponenten null und
        // die Seite crasht zum White-Screen.
        $ensureSettings = static function ($user, string $relation) {
            if ($user === null) {
                return null;
            }
            $settings = $user->getAttribute($relation);
            if ($settings === null) {
                try {
                    $settings = $user->{$relation}()->create();
                } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                    // Race beim Erstaufruf: paralleler Request hat die Row gerade angelegt
                    // (unique user_id) — dann einfach die vorhandene lesen.
                    $settings = $user->{$relation}()->first();
                }
                $user->setRelation($relation, $settings);
            }
            return $settings;
        };
        // Der Planungskalender hat eigene Anzeigeeinstellungen. Auf seiner Seite liegen sie unter denselben
        // Schlüsseln (calendar_settings / daily_view_calendar_settings, auch auth.user), damit alle Kalender-
        // Komponenten ohne Unterscheidung die Einstellungen der gerade offenen Ansicht lesen.
        if ($user !== null && $request->routeIs('planning-event-calendar.index')) {
            $calendarSettings = $ensureSettings($user, 'planningCalendarSettings');
            $dailyViewCalendarSettings = $ensureSettings($user, 'planningDailyViewCalendarSettings');
            $user->setRelation('calendar_settings', $calendarSettings);
            $user->setRelation('daily_view_calendar_settings', $dailyViewCalendarSettings);
            $user->unsetRelation('planningCalendarSettings');
            $user->unsetRelation('planningDailyViewCalendarSettings');
        } else {
            $calendarSettings = $ensureSettings($user, 'calendar_settings');
            $dailyViewCalendarSettings = $ensureSettings($user, 'daily_view_calendar_settings');
        }
        $shiftPlanSettings = $ensureSettings($user, 'shift_plan_settings');
        $shiftPlanDailySettings = $ensureSettings($user, 'shift_plan_daily_settings');

        $projectName = null;
        if ($calendarSettings?->use_project_time_period) {
            $projectName = $this->projectService->resolveTimePeriodProject($calendarSettings)?->name;
        }

        $storage = Storage::disk('public');
        $smallLogo = $generalSettings->small_logo_path ? $storage->url($generalSettings->small_logo_path) : null;
        $bigLogo = $generalSettings->big_logo_path ? $storage->url($generalSettings->big_logo_path) : null;
        $banner = $generalSettings->banner_path ? $storage->url($generalSettings->banner_path) : null;

        // Rollen/Permissions pro User kurz cachen: diese Queries liefen sonst bei jedem Request
        // (inkl. Permission::all() für Admins) und ein zweites Mal für den 'permissions'-Prop
        // (vormals jsPermissions()). Rollen-Änderungen greifen dadurch mit max. 5 Minuten Verzögerung.
        [$rolesArray, $userPermissions, $permissionsArray] = $user
            ? Cache::remember(
                "user:{$user->id}:roles_permissions",
                now()->addMinutes(5),
                static function () use ($user): array {
                    $roles = $user->allRoles();
                    $userPermissions = $user->allPermissions();
                    $permissions = in_array(RoleEnum::ARTWORK_ADMIN->value, $roles, true)
                        ? Permission::query()->pluck('name')->toArray()
                        : $userPermissions;

                    return [$roles, $userPermissions, $permissions];
                }
            )
            : [[], [], []];

        // Stundenraster aus $generalCalendarSettings (start/end), z.B. Start 22:00, Ende 08:00
        // → [22:00, 23:00, 00:00, 01:00, 02:00, 03:00, 04:00, 05:00, 06:00, 07:00, 08:00]
        $start = explode(':', $generalCalendarSettings->start);
        $end = explode(':', $generalCalendarSettings->end);

        $hours = [];
        $startHour = (int)$start[0];
        $endHour = (int)$end[0];
        $currentHour = $startHour;

        $failSave = 0;
        while (true) {
            $hours[] = str_pad($currentHour, 2, '0', STR_PAD_LEFT) . ':00';
            if ($currentHour === $endHour || $failSave === 24) {
                break;
            }
            $currentHour = ($currentHour + 1) % 24;
            $failSave++;
        }
        $sageApiEnabled = app(SageApiSettingsService::class)->isEnabled();
        $ticketingConnections = app(TicketingConnectionService::class);

        $shiftCommitWorkflowEnabled = (bool) $generalSettings->shift_commit_workflow_enabled;

        $isUserWorkFlowUser = false;
        $hasCraftPlanningRights = false;
        $isGlobalShiftPlanner = false;

        if ($user) {
            // Cache-Key pro User
            $cacheKey = "user:{$user->id}:shift_workflow_flags";

            [
                $isUserWorkFlowUser,
                $hasCraftPlanningRights,
                $isGlobalShiftPlanner,
            ] = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($user) {
                $isWorkflowUser = ShiftCommitWorkflowUser::where('user_id', $user->id)->exists();
                $hasCraftPlanning = Craft::whereHas('craftShiftPlaner', function ($q) use ($user): void {
                    $q->where('user_id', $user->id);
                })->exists();
                $isGlobalPlanner =
                    $user->can('can view shift plan')
                    || $user->hasRole(RoleEnum::ARTWORK_ADMIN->value);

                return [
                    $isWorkflowUser,
                    $hasCraftPlanning,
                    $isGlobalPlanner,
                ];
            });
        }

        $canSeeShiftPlanReview = $shiftCommitWorkflowEnabled && (
                $isUserWorkFlowUser
                || ($user && $user->hasRole(RoleEnum::ARTWORK_ADMIN->value))
            );

        $canSeeShiftPlanChangeList = $canSeeShiftPlanReview;

        $canSeeShiftPlanRequestedPlans = $shiftCommitWorkflowEnabled && (
                $isGlobalShiftPlanner
                || $hasCraftPlanningRights
                || ($user && $user->hasRole(RoleEnum::ARTWORK_ADMIN->value))
            );

        // Genehmiger*innen des Freigabe-Workflows (Namen) für den Festschreib-Dialog
        // („Dienstplan zur Freigabe einreichen"); nur bei aktivem Workflow und nur für
        // Personen, die selbst festschreiben dürfen (einziger Konsument: ShiftCommitDateSelectModal).
        $canCommitShifts = $user && (
            $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
            || $user->can(PermissionEnum::CAN_COMMIT_SHIFTS->value)
        );
        $shiftCommitApprovers = ($shiftCommitWorkflowEnabled && $canCommitShifts)
            ? ShiftCommitWorkflowUser::query()
                ->with('user:id,first_name,last_name')
                ->get()
                ->map(static fn (ShiftCommitWorkflowUser $workflowUser): ?array => $workflowUser->user
                    ? [
                        'id' => $workflowUser->user->id,
                        'name' => trim($workflowUser->user->first_name . ' ' . $workflowUser->user->last_name),
                    ]
                    : null)
                ->filter()
                ->values()
                ->all()
            : [];

        // Drei exists()-Queries pro Request vermeiden — Ergebnis ändert sich selten, 5 Minuten cachen
        $canSeeIncomingRequests = $user && !$alwaysDirectBooking
            ? Cache::remember(
                "user:{$user->id}:can_see_incoming_requests",
                now()->addMinutes(5),
                static fn (): bool => $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
                    || $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value)
                    || DB::table('room_user')->where('user_id', $user->id)->where('is_admin', true)->exists()
                    // Raumadmin über ein Team
                    || DB::table('department_room')
                        ->join('department_user', 'department_user.department_id', '=', 'department_room.department_id')
                        ->where('department_user.user_id', $user->id)
                        ->where('department_room.is_admin', true)
                        ->exists()
                    || DB::table('event_type_user')->where('user_id', $user->id)->exists()
                    || DB::table('event_types')->where('specific_verifier_id', $user->id)->exists()
            )
            : false;

        // "Terminüberprüfungen" nur für Personen, die dort etwas finden: eingehende Anfragen beantworten,
        // selbst anfragen dürfen (Spiegel von EventPolicy::create) oder schon Anfragen gestellt haben.
        // Ein reiner Lese-Zugang (z. B. Technik-Bildschirm) sieht den Menüpunkt nicht. Lazy, damit JSON-Antworten
        // ohne Inertia-Seite die Abfragen nicht auslösen.
        $canSeeEventVerifications = static fn (): bool => $user && !$alwaysDirectBooking && (
            $canSeeIncomingRequests
            || $user->can(PermissionEnum::EVENT_REQUEST->value)
            || $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value)
            || $user->can(PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value)
            || $user->can(PermissionEnum::CAN_PLAN_FIXED_IN_PLANNING_CALENDAR->value)
            || Cache::remember(
                "user:{$user->id}:can_request_events",
                now()->addMinutes(5),
                static fn (): bool => Room::query()->requestableByUser($user->id)->exists()
                    || Event::query()->where('user_id', $user->id)->where('occupancy_option', true)->exists()
            )
        );

        $canViewBiDashboard = $user && (
            $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
            || $user->can(PermissionEnum::BI_DASHBOARD->value)
        );

        // Tagesbemerkungen: Instanz-Setting + Berechtigungen als ein kompakter Prop,
        // damit Kalender, Planungskalender, Dienstplan und Anzeigeeinstellungen
        // dieselbe Sichtbarkeitslogik nutzen ($permissionsArray enthält für Admins
        // bereits alle Permission-Namen).
        $canEditDayRemarks = in_array(PermissionEnum::DAY_REMARKS_EDIT->value, $permissionsArray, true);
        $dayRemarksState = [
            'enabled' => (bool) $generalCalendarSettings->day_remarks_enabled,
            'mandatory' => (bool) $generalCalendarSettings->day_remarks_mandatory,
            'can_edit' => $canEditDayRemarks,
            'can_view' => $canEditDayRemarks
                || in_array(PermissionEnum::DAY_REMARKS_VIEW->value, $permissionsArray, true),
        ];

        return array_merge(
            parent::share($request),
            [
                'name' => config('app.name'),
                'ai' => $this->aiAssistantState($user),
                'use_chat_module' => config('app.use_chat_module'),
                // Nur für Angemeldete (Tool-Einstellungen, Turn-Kontext der KI-Bar) – Login- und Einladungsseiten
                // verraten die Version nicht
                'artworkVersion' => $user ? config('app.version') : null,
                // Wählbare Sprachen (Code + Eigenname) aus app.supported_locales
                'supportedLocales' => SupportedLocales::toFrontend(),
                // Effektives PHP-Upload-Limit für transparente „Datei zu groß"-Meldungen
                // und die Datei-Einstellungsseite (Abnahme RG-04); nginx kann zusätzlich begrenzen
                'server_upload_limit_mb' => \Artwork\Core\FileHandling\ServerUploadLimit::inMegabytes(),
                'small_logo' => $smallLogo,
                'big_logo' => $bigLogo,
                'banner' => $banner,
                'projectNameOfCalendarProject' => $projectName,
                'businessName' => $generalSettings->business_name,
                // Regionale Formate der Instanz (Zahlen, Währung, Datum) – resources/js/Helper/instanceFormat.js
                'instanceFormat' => app(\Artwork\Modules\GeneralSettings\Services\InstanceFormatter::class)
                    ->toFrontend(),
                'event_time_length_minutes' => $generalSettings->event_time_length_minutes,
                'event_start_time' => $generalSettings->event_start_time,
                // Prozessbaukasten: nur wenn es aktive Terminketten gibt, fragt das Terminfenster nach passenden
                // Ketten (Regeln liegen im Cache, hier läuft keine Datenbankabfrage)
                'event_chains_active' => $user !== null && app(
                    \Artwork\Modules\Process\Services\EventChainService::class
                )->hasActiveChains(),
                'event_all_day_default' => $generalSettings->event_all_day_default,
                'warn_multiple_assignments' => $generalSettings->warn_multiple_assignments,
                'page_title' => $generalSettings->page_title ?? config('app.name'),
                'impressumLink' => $generalSettings->impressum_link,
                'privacyLink' => $generalSettings->privacy_link,
                'emailFooter' => $generalSettings->email_footer,
                'invitationEmail' => $generalSettings->invitation_email,
                'businessEmail' => $generalSettings->business_email,
                'playingTimeWindowStart' => $generalSettings->playing_time_window_start,
                'playingTimeWindowEnd' => $generalSettings->playing_time_window_end,
                'letterheadName' => $generalSettings->letterhead_name,
                'letterheadStreet' => $generalSettings->letterhead_street,
                'letterheadZipCode' => $generalSettings->letterhead_zip_code,
                'letterheadCity' => $generalSettings->letterhead_city,
                'letterheadEmail' => $generalSettings->letterhead_email,
                'budgetAccountManagementGlobal' => $generalSettings->budget_account_management_global,
                'budgetAccountDisplay' => $generalSettings->budget_account_display,
                'inventoryDetailedArticlesAlwaysQuantityOne' =>
                    $generalSettings->inventory_detailed_articles_always_quantity_one,
                'inventoryShowInventoryNumberAsName' => $generalSettings->inventory_show_inventory_number_as_name,
                'inventoryNumberPrefix' => $generalSettings->inventory_number_prefix,
                'inventoryArticleImageMaxSizeMb' => $generalSettings->inventory_article_image_max_size_mb,
                // Öffentlicher Shop eingeschaltet: steuert die Liste der Shop-Anfragen in der Materialausgabe
                'inventoryShopEnabled' => $user ? $lendingSettings->shop_enabled : null,
                // Verleih-Arbeitsplatz: eigene Seite für die Kasse, Verleih-Marke und Bezahlt-Vermerk
                'inventoryRentalEnabled' => $user ? $lendingSettings->rental_desk_enabled : null,
                // Verleih mit CRM: Kund*innen aus dem CRM wählen, Ausleihen im Kontaktprofil
                'inventoryRentalCrm' => $user
                    ? app(\Artwork\Modules\ExternalIssue\Services\RentalCustomerService::class)->usableByCurrentUser()
                    : null,
                // Verleihpreise: Schalter, Standard-Preisart und Rabattvorlagen für Artikel und externe Ausgabe
                'inventoryPricing' => $user ? [
                    'enabled' => $lendingSettings->pricing_enabled,
                    'price_mode' => $lendingSettings->priceMode()->value,
                    'discount_templates' => $lendingSettings->pricing_enabled
                        ? $lendingSettings->discountTemplates()
                        : [],
                ] : null,
                // Eingeschaltete Kennungsverfahren (Data Matrix …): steuert Scan-Felder und Etikettendruck
                'inventoryIdentifiers' => $user ? [
                    'types' => array_map(
                        static fn (\Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum $type): string
                            => $type->value,
                        $lendingSettings->enabledIdentifierTypes()
                    ),
                    'default_content_mode' => $lendingSettings->defaultContentMode()->value,
                ] : null,
                'show_hints' => Auth::guest() ? false : false,
                'rolesArray' => $rolesArray,
                'permissionsArray' => $permissionsArray,
                'urlParameters' => $request->query(),
                'flash' => [
                    'success' => fn() => $request->session()->get('success'),
                    'error' => fn() => $request->session()->get('error'),
                    // Einmalige Anzeige eines frisch erstellten Maschinen-Tokens. Der Klartext wird
                    // nirgends gespeichert, diese Flash-Nachricht ist die einzige Gelegenheit ihn zu lesen.
                    'plainTextToken' => fn() => $request->session()->get('plainTextToken'),
                    // Ebenso einmalig: das Signaturgeheimnis eines neu angelegten Webhook-Endpunkts.
                    'webhookSecret' => fn() => $request->session()->get('webhookSecret'),
                    // Neu angelegte Schichten (MultiShiftCreateInShiftPlan-Payload) für die anlegende Ansicht
                    'shiftPlanUpdate' => fn() => $request->session()->get('shiftPlanUpdate'),
                    // Id eines gerade kopierten Datensatzes, den die Seite direkt zum Bearbeiten öffnet
                    'createdId' => fn() => $request->session()->get('createdId'),
                ],
                'event_status_module' => $eventSettings->enable_status,
                'event_admission_module' => $eventSettings->enable_admission,
                'highlighted_event_type_ids' => $user ? EventType::highlightedIds() : [],
                'event_direct_booking_only' => $alwaysDirectBooking,
                // false = Termin-Dialoge bieten nur „Bestehendes Projekt“ an (Kalender-Einstellung)
                'project_creation_from_events_enabled' => (bool) (
                    $generalCalendarSettings->project_creation_from_events_enabled ?? true
                ),
                // true = sich überschneidende Termine eines Raums rahmt der Kalender als Gruppe rot ein
                'highlight_event_conflicts' => (bool) (
                    $generalCalendarSettings->highlight_event_conflicts ?? true
                ),
                'default_language' => config('app.fallback_locale'),
                'selected_language' => app()->getLocale(),
                'sageApiEnabled' => $sageApiEnabled,
                // Artwork-Tickets: configured = Einstellungen zum Verbinden, active = alles Übrige (Kalender, Termine, Terminarten)
                'ticketing' => [
                    'configured' => $ticketingConnections->isConfigured(),
                    'active' => $ticketingConnections->isActive(),
                    // Testmodus: jede Ansicht des Ticketings sagt, dass nichts davon echt verkauft ist.
                    'testMode' => $ticketingConnections->isConfigured() && $ticketingConnections->isTestMode(),
                ],
                // Externe Zugänge: gated Einladen-Buttons und CRM-Verwaltungslinks im Frontend
                'externalAccessEnabled' => app(ExternalAccessSettingsResolver::class)->isEnabled(),
                'calendar_settings' => $calendarSettings,
                'daily_view_calendar_settings' => $dailyViewCalendarSettings,
                'shift_plan_settings' => $shiftPlanSettings,
                'shift_plan_daily_settings' => $shiftPlanDailySettings,
                'module_settings' => $this->moduleSettingsService->getModuleSettings(),
                'isNotionKeySet' => config('app.notion_api_token') !== null && config('app.notion_api_token') !== '',
                'calendarHours' => $hours,
                // Gleiche Struktur wie vormals jsPermissions() ({roles, permissions}), aber ohne die
                // doppelten Rollen-/Permission-Queries und den json_encode/json_decode-Roundtrip
                'permissions' => $user
                    ? ['roles' => $rolesArray, 'permissions' => $userPermissions]
                    : [],
                // chatUsers only on reload and not on page change
                'chats' => Inertia::lazy(fn() => $user?->chats()->with(['users'])->get()),
                'shiftCommitWorkflow'          => $shiftCommitWorkflowEnabled,
                'allow_shift_overbooking'      => (bool) app(\App\Settings\ShiftSettings::class)
                    ->allow_shift_overbooking,
                'shift_confirmation_enabled'   => (bool) app(\App\Settings\ShiftSettings::class)
                    ->shift_confirmation_enabled,
                'project_assignments_enabled'  => (bool) app(\App\Settings\ShiftSettings::class)
                    ->project_assignments_enabled,
                'work_time_accounting_enabled' => (bool) app(\App\Settings\ShiftSettings::class)
                    ->work_time_accounting_enabled,
                'shift_settings_access'        => [
                    'granular_permissions_enabled' => (bool) app(\App\Settings\ShiftSettings::class)
                        ->granular_permissions_enabled,
                    'hide_uncommitted_shifts_from_own_roster' => (bool) app(\App\Settings\ShiftSettings::class)
                        ->hide_uncommitted_shifts_from_own_roster,
                ],
                'isUserWorkFlowUser'           => $isUserWorkFlowUser,
                'canSeeShiftPlanReview'        => $canSeeShiftPlanReview,
                'canSeeShiftPlanChangeList'    => $canSeeShiftPlanChangeList,
                'canSeeShiftPlanRequestedPlans' => $canSeeShiftPlanRequestedPlans,
                'shiftCommitApprovers'          => $shiftCommitApprovers,
                'canSeeEventVerifications'      => $canSeeEventVerifications,
                'canSeeIncomingRequests'         => $canSeeIncomingRequests,
                'canViewBiDashboard'             => $canViewBiDashboard,
                'day_remarks'                    => $dayRemarksState,
            ]
        );
    }

    /**
     * KI-Assistent: ein einziger Prop für das Rendern von Bar, Menüpunkt, Einstellungs-Reiter und
     * KI-Hinweisen. Ohne KI-Freischaltung der Person (User::hasAiAccess) wird nur `enabled: false`
     * geteilt — exakt dasselbe wie bei abgeschaltetem Haus, damit nichts verrät, dass es den
     * Assistenten gibt (ARTWORK-352). `visible` heißt: die Person darf KI-Bezüge sehen und die
     * Einstellungen öffnen, auch wenn das Haus den Assistenten gerade abgeschaltet hat.
     *
     * @return array<string, bool>
     */
    private function aiAssistantState(?User $user): array
    {
        $access = app(AiAssistantAccess::class);

        if (!$access->visibleTo($user)) {
            return ['enabled' => false];
        }

        if (!$access->allowed($user)) {
            return ['visible' => true, 'enabled' => false];
        }

        return [
            'visible' => true,
            'enabled' => true,
            'levelB' => $access->levelBAllowed($user),
            'levelC' => $access->levelCAllowed($user),
        ];
    }
}
