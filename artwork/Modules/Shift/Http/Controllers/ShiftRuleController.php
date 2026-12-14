<?php

namespace Artwork\Modules\Shift\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Shift\Http\Requests\AssignContractsToRuleRequest;
use Artwork\Modules\Shift\Http\Requests\AssignUsersToRuleRequest;
use Artwork\Modules\Shift\Http\Requests\GetViolationsForDateRangeRequest;
use Artwork\Modules\Shift\Http\Requests\ProcessViolationRequest;
use Artwork\Modules\Shift\Http\Requests\StoreLegalDefaultShiftRulesRequest;
use Artwork\Modules\Shift\Http\Requests\StoreManualViolationRequest;
use Artwork\Modules\Shift\Http\Requests\StoreShiftRuleRequest;
use Artwork\Modules\Shift\Http\Requests\UpdateContractAssignmentsRequest;
use Artwork\Modules\Shift\Http\Requests\UpdateShiftRuleRequest;
use Artwork\Modules\Shift\Http\Requests\ValidateShiftRulesRequest;
use Artwork\Modules\Shift\Exports\ShiftRuleViolationsExcelExport;
use Artwork\Modules\Shift\Models\CompensationDayOff;
use Artwork\Modules\Shift\Models\ShiftRuleViolation;
use Artwork\Modules\Shift\Repositories\CompensationDayOffRepository;
use Artwork\Modules\Shift\Repositories\ShiftRuleViolationRepository;
use Artwork\Modules\Shift\Services\ShiftRuleNotificationRecipientService;
use Artwork\Modules\Shift\Services\ShiftRuleRevalidationService;
use Artwork\Modules\Shift\Services\ShiftRuleService;
use Artwork\Modules\Shift\Support\ExportPeriodLimit;
use Artwork\Modules\Shift\Models\ShiftRule;
use Artwork\Modules\Shift\Models\ShiftGroup;
use Artwork\Modules\Shift\Support\LegalDefaultShiftRules;
use Artwork\Modules\Shift\Support\ShiftRuleConfig;
use Artwork\Modules\Shift\Support\ShiftRuleSets;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Models\UserContract;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShiftRuleController extends Controller
{
    private const DASHBOARD_PER_PAGE = 25;

    /** Sammelaktion "Ignorieren": Obergrenze je Aufruf */
    public const BULK_IGNORE_LIMIT = 200;

    public function __construct(
        private readonly ShiftRuleService $shiftRuleService
    ) {
    }

    /**
     * Filter des Dashboards aus der Query: Gewerk, Person, Frist von–bis, Status (open|granted|overdue).
     *
     * @return array{
     *     craft_id: int|null,
     *     user_id: int|null,
     *     deadline_from: string|null,
     *     deadline_to: string|null,
     *     status: string|null,
     * }
     */
    private function dashboardFilters(Request $request): array
    {
        $validated = $request->validate([
            'craft_id' => 'nullable|integer',
            'user_id' => 'nullable|integer',
            'deadline_from' => 'nullable|date_format:Y-m-d',
            'deadline_to' => 'nullable|date_format:Y-m-d|after_or_equal:deadline_from',
            'status' => 'nullable|in:open,granted,overdue',
        ]);

        return [
            'craft_id' => !empty($validated['craft_id']) ? (int) $validated['craft_id'] : null,
            'user_id' => !empty($validated['user_id']) ? (int) $validated['user_id'] : null,
            'deadline_from' => $validated['deadline_from'] ?? null,
            'deadline_to' => $validated['deadline_to'] ?? null,
            'status' => $validated['status'] ?? null,
        ];
    }

    /**
     * Gefilterte Listen (überfällig/offen/gewährt). Bei Statusfilter sind die anderen Listen leer;
     * "offen" enthält auch überfällige Einträge (überfällig = offen mit abgelaufener Frist).
     *
     * @return array{
     *     overdue: \Illuminate\Database\Eloquent\Collection,
     *     open: \Illuminate\Database\Eloquent\Collection,
     *     granted: \Illuminate\Database\Eloquent\Collection,
     * }
     */
    private function dashboardLists(CompensationDayOffRepository $repository, array $filters): array
    {
        $status = $filters['status'];
        $empty = new \Illuminate\Database\Eloquent\Collection();

        return [
            'overdue' => in_array($status, [
                null,
                'overdue',
                'open',
            ], true) ? $repository->getAllOverdue($filters) : $empty,
            'open' => in_array($status, [null, 'open'], true) ? $repository->getAllOpen($filters) : $empty,
            'granted' => in_array($status, [null, 'granted'], true) ? $repository->getAllGranted($filters) : $empty,
        ];
    }

    public function compensationDashboard(Request $request): Response
    {
        $compensationDayOffRepository = app(CompensationDayOffRepository::class);

        $filters = $this->dashboardFilters($request);

        // Die drei Listen serverseitig paginiert (je 25) mit eigenen Seitenparametern, damit sie
        // unabhängig blättern; bei Statusfilter bleiben die anderen Listen leer (wie zuvor).
        $status = $filters['status'];
        $emptyPage = fn (string $pageName) => new \Illuminate\Pagination\LengthAwarePaginator(
            [],
            0,
            self::DASHBOARD_PER_PAGE,
            1,
            ['path' => $request->url(), 'pageName' => $pageName]
        );
        $lists = [
            'overdue' => in_array($status, [null, 'overdue', 'open'], true)
                ? $compensationDayOffRepository->paginateDashboardList(
                    'overdue',
                    $filters,
                    self::DASHBOARD_PER_PAGE,
                    'overdue_page'
                )
                : $emptyPage('overdue_page'),
            'open' => in_array($status, [null, 'open'], true)
                ? $compensationDayOffRepository->paginateDashboardList(
                    'open',
                    $filters,
                    self::DASHBOARD_PER_PAGE,
                    'open_page'
                )
                : $emptyPage('open_page'),
            'granted' => in_array($status, [null, 'granted'], true)
                ? $compensationDayOffRepository->paginateDashboardList(
                    'granted',
                    $filters,
                    self::DASHBOARD_PER_PAGE,
                    'granted_page'
                )
                : $emptyPage('granted_page'),
        ];

        $recentActivity = \Spatie\Activitylog\Models\Activity::query()
            ->whereIn('log_name', ['compensation_day_off', 'shift_rule_violation'])
            ->with('causer')
            ->latest()
            ->paginate(15, ['*'], 'activity_page')
            ->through(fn ($a) => [
                'id' => $a->id,
                'description' => $a->description,
                'event' => $a->event,
                'log_name' => $a->log_name,
                'properties' => $a->properties,
                'causer' => $a->causer ? [
                    'first_name' => $a->causer->first_name,
                    'last_name' => $a->causer->last_name,
                ] : null,
                'created_at' => $a->created_at->toIso8601String(),
            ]);

        // Filterauswahl: nur Name/Kürzel — ohne die über Craft::$with mitgeladenen Planer:innen
        $crafts = \Artwork\Modules\Craft\Models\Craft::select('id', 'name', 'abbreviation', 'color')
            ->without(['craftShiftPlaner'])
            ->orderBy('name')
            ->get();

        return Inertia::render('CompensationDays/Index', [
            'openCompensations' => $lists['open'],
            'grantedCompensations' => $lists['granted'],
            'overdueCompensations' => $lists['overdue'],
            'stats' => $compensationDayOffRepository->getDashboardStats($filters),
            'recentActivity' => $recentActivity,
            'crafts' => $crafts,
            'users' => $compensationDayOffRepository->getUsersWithEntries(),
            'selectedCraftId' => $filters['craft_id'],
            'filters' => $filters,
        ]);
    }

    /**
     * Excel-Export der gefilterten Ersatzfrei-Liste — gleiche Filter und dieselben Rechte wie das Dashboard.
     */
    public function exportCompensationDays(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $filters = $this->dashboardFilters($request);
        $lists = $this->dashboardLists(app(CompensationDayOffRepository::class), $filters);

        // "offen" enthält bereits die überfälligen Einträge -> nur bei reinem Überfällig-Filter separat.
        $items = $filters['status'] === 'overdue'
            ? $lists['overdue']
            : $lists['open']->concat($lists['granted']);

        return (new \Artwork\Modules\Shift\Exports\CompensationDaysExcelExport(collect($items)))
            ->download(sprintf('Ersatzfreie_Tage_%s.xlsx', Carbon::today()->format('Y-m-d')));
    }

    public function index(): Response
    {
        return Inertia::render('ShiftWarnings/Index', [
            // Mit open_violations_count / deletable_violations_count für Zeile und Löschdialog
            'rules' => $this->shiftRuleService->getAllForSettings(),
            'availableRuleTypes' => $this->shiftRuleService->getAvailableRuleTypes(),
            // Gesetzliche Standardregeln (ArbZG) — einzige Definitionsquelle, keine Kopie im Frontend
            'legalDefaultRules' => LegalDefaultShiftRules::all(),
            // Alle Regelsätze (gesetzliche Standardregeln, NV Bühne …) in der Reihenfolge der Schaltflächen
            'ruleSets' => array_values(ShiftRuleSets::all()),
            // Auswahl für Zusatzparameter, die Schichtgruppen referenzieren (z. B. Endproben ausnehmen)
            'shiftGroups' => ShiftGroup::query()->orderBy('name')->get(['id', 'name']),
            'contracts' => UserContract::all(),
            // Auswahl "Benachrichtigen" (usersToNotify) — nur Name und ID, nur Personen mit
            // Dienstplan-Sicht-/Planungsrecht oder Admin (gleicher Filter wie beim Versand)
            'users' => app(ShiftRuleNotificationRecipientService::class)
                ->eligibleUsersQuery()
                ->select(['users.id', 'users.first_name', 'users.last_name'])
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(),
        ]);
    }

    public function store(StoreShiftRuleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->shiftRuleService->createRule(
            [
                'name' => $validated['name'],
                'description' => $validated['description'] ?? '',
                'trigger_type' => $validated['trigger_type'],
                // Regeltypen ohne Zahlenwert (Sonntag/Sondertag/HFT an Sondertag): Spalte ist NOT NULL -> 0
                'individual_number_value' => $this->numberValueFor($validated['trigger_type'], $validated),
                'period_weeks' => $this->periodWeeksFor($validated['trigger_type'], $validated),
                'config' => ShiftRuleConfig::normalize($validated['trigger_type'], $validated['config'] ?? null),
                'warning_color' => $validated['warning_color'],
                'default_compensation_days' => $validated['default_compensation_days'] ?? null,
                'default_compensation_deadline_days' => $validated['default_compensation_deadline_days'] ?? null,
                'is_active' => true,
            ],
            $validated['contract_ids'] ?? null,
            $this->eligibleNotificationUserIds($validated['user_ids'] ?? null)
        );

        return redirect()->back()->with('success', __('Rule successfully created'));
    }

    /**
     * Empfänger*innen „Benachrichtigen" auf berechtigte Personen einschränken (Dienstplan-Sicht-/
     * Planungsrecht oder Admin, siehe ShiftRuleNotificationRecipientService). Ohne diesen Filter
     * überlebten nicht (mehr) berechtigte Altzuordnungen jedes Speichern, obwohl der Dialog sie
     * gar nicht anzeigt — sie würden beim Versand ohnehin übersprungen, hier fallen sie weg.
     *
     * @param array<int, int|string>|null $userIds
     * @return array<int, int>|null null bleibt null (Semantik von createRule/updateRule unverändert)
     */
    private function eligibleNotificationUserIds(?array $userIds): ?array
    {
        if ($userIds === null) {
            return null;
        }

        $ids = array_values(array_unique(array_map('intval', $userIds)));
        if ($ids === []) {
            return [];
        }

        return app(ShiftRuleNotificationRecipientService::class)
            ->eligibleUsersQuery()
            ->whereIn('users.id', $ids)
            ->pluck('users.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Regelsatz anlegen ("Gesetzliche Standardregeln" nach ArbZG, "NV Bühne (Bühnentechnik)", siehe
     * ShiftRuleSets): legt die gewählten Regeln des Satzes als ganz normale Regeln an und ordnet sie den
     * gewählten Vertragsvorlagen zu. Ohne Angabe gilt der Satz der gesetzlichen Standardregeln.
     * Idempotent: existiert bereits eine (nicht gelöschte) Regel mit gleichem Typ, Wert und gleichen
     * Zusatzparametern (beim Wochendurchschnitt auch gleichem Zeitraum), wird sie nicht erneut angelegt,
     * sondern nur den noch fehlenden Vorlagen zugeordnet.
     * Neuprüfung einmal für alle betroffenen Vorlagen (wie beim normalen Anlegen).
     */
    public function storeDefaults(StoreLegalDefaultShiftRulesRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $contractIds = array_values(array_unique(array_map('intval', $validated['contract_ids'] ?? [])));
        $set = $validated['set'] ?? ShiftRuleSets::LEGAL;

        $existingRules = ShiftRule::query()->get();

        $created = 0;
        $alreadyExisting = 0;
        $newlyAssignedContractIds = [];

        foreach ($validated['rules'] as $key) {
            $definition = ShiftRuleSets::find($set, $key);
            if ($definition === null) {
                continue;
            }

            // Aktive gleichartige Regel vor inaktiver: eine deaktivierte Regel wird reaktiviert
            // (zählt als "bereits vorhanden"), statt daneben eine Dublette anzulegen.
            $rule = $existingRules->first(
                static fn (ShiftRule $candidate): bool => ShiftRuleSets::matches($candidate, $definition)
            ) ?? $existingRules->first(
                static fn (ShiftRule $candidate): bool => ShiftRuleSets::matches(
                    $candidate,
                    $definition,
                    false
                )
            );

            if ($rule === null) {
                // Ohne Vorlagen anlegen (keine Neuprüfung je Regel) — Zuordnung und EINE Neuprüfung unten
                $rule = $this->shiftRuleService->createRule(ShiftRuleSets::attributesFor($definition));
                $existingRules->push($rule);
                $created++;
                $missingContractIds = $contractIds;
            } else {
                $alreadyExisting++;
                $assigned = $rule->contracts()->pluck('user_contracts.id')->map(fn ($id) => (int) $id)->all();
                $missingContractIds = array_values(array_diff($contractIds, $assigned));

                if (!$rule->is_active) {
                    $rule->is_active = true;
                    $rule->save();
                    // Reaktiviert: auch die schon zugeordneten Vorlagen neu prüfen (Regel war bisher stumm)
                    $newlyAssignedContractIds = array_merge($newlyAssignedContractIds, $assigned);
                }
            }

            if ($missingContractIds !== []) {
                $rule->contracts()->syncWithoutDetaching($missingContractIds);
                $newlyAssignedContractIds = array_merge($newlyAssignedContractIds, $missingContractIds);
            }
        }

        $newlyAssignedContractIds = array_values(array_unique($newlyAssignedContractIds));
        if ($newlyAssignedContractIds !== []) {
            app(ShiftRuleRevalidationService::class)->revalidateForContracts($newlyAssignedContractIds);
        }

        return redirect()->back()->with(
            'success',
            __(':created rules created, :existing already existed, :assigned contract templates assigned', [

                'created' => $created,
                'existing' => $alreadyExisting,
                'assigned' => count($newlyAssignedContractIds),
            ])
        );
    }

    public function update(UpdateShiftRuleRequest $request, ShiftRule $shiftRule): RedirectResponse
    {
        $validated = $request->validated();

        $attributes = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? '',
            'individual_number_value' => $this->numberValueFor($shiftRule->trigger_type, $validated),
            'period_weeks' => $this->periodWeeksFor($shiftRule->trigger_type, $validated),
            'warning_color' => $validated['warning_color'],
            'default_compensation_days' => $validated['default_compensation_days'] ?? null,
            'default_compensation_deadline_days' => $validated['default_compensation_deadline_days'] ?? null,
        ];
        // Zusatzparameter nur anfassen, wenn der Aufruf sie mitschickt (ältere Clients lassen sie unberührt)
        if (array_key_exists('config', $validated)) {
            $attributes['config'] = ShiftRuleConfig::normalize($shiftRule->trigger_type, $validated['config']);
        }

        $this->shiftRuleService->updateRule(
            $shiftRule,
            $attributes,
            $validated['contract_ids'] ?? null,
            $this->eligibleNotificationUserIds($validated['user_ids'] ?? null)
        );

        return redirect()->back()->with('success', __('Rule successfully updated'));
    }

    private function numberValueFor(string $triggerType, array $validated): float
    {
        if (in_array($triggerType, ShiftRuleService::ruleTypesWithoutValue(), true)) {
            return 0.0;
        }

        return (float) ($validated['individual_number_value'] ?? 0);
    }

    /**
     * Ausgleichszeitraum in Wochen nur für Regeltypen mit Zeitraum (Wochendurchschnitt), sonst null.
     */
    private function periodWeeksFor(string $triggerType, array $validated): ?int
    {
        if (!in_array($triggerType, ShiftRuleService::ruleTypesWithPeriodWeeks(), true)) {
            return null;
        }

        return (int) ($validated['period_weeks'] ?? 0) ?: null;
    }

    /**
     * Schalter „aktiv“ der Regelliste: speichert sofort. Ausgeschaltete Regeln werden nicht ausgewertet,
     * ihre offenen Verstöße bleiben stehen (siehe ShiftRuleService::setRuleActive()).
     */
    public function updateActive(Request $request, ShiftRule $shiftRule): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => 'required|boolean',
        ]);
        $active = (bool) $validated['is_active'];

        $this->shiftRuleService->setRuleActive($shiftRule, $active);

        return redirect()->back()->with(
            'success',
            $active ? __('Rule activated') : __('Rule deactivated')
        );
    }

    public function destroy(ShiftRule $shiftRule): RedirectResponse
    {
        $this->shiftRuleService->deleteRule($shiftRule);

        return redirect()->back()->with('success', __('Rule successfully deleted'));
    }

    public function contractAssignments(): Response
    {
        return Inertia::render('ShiftWarnings/ContractAssignments', [
            'contracts' => UserContract::with(['shiftRules', 'userContractAssigns.user'])->get(),
            // Alle Regeln, auch ausgeschaltete: Sonst verlöre ein Vertrag beim Speichern der Zuordnung
            // stillschweigend seine ausgeschalteten Regeln. Die Seite kennzeichnet sie.
            'rules' => $this->shiftRuleService->getAllWithRelations(),
        ]);
    }

    public function updateContractAssignments(
        UpdateContractAssignmentsRequest $request,
        UserContract $contract
    ): RedirectResponse {
        $this->shiftRuleService->updateContractAssignments($contract, $request->validated()['rule_ids'] ?? []);

        return redirect()->back()->with('success', __('Rule assignments successfully updated'));
    }

    /**
     * Regelprüfung für einen Zeitraum (optional eine Person) anstoßen. API-Endpunkt: liefert JSON,
     * keine Inertia-Seite (kein Frontend rendert das Ergebnis mehr).
     */
    public function validateRules(ValidateShiftRulesRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $startDate = Carbon::parse($validated['start_date']);
            $endDate = Carbon::parse($validated['end_date']);

            if (!empty($validated['user_id'])) {
                $user = User::findOrFail($validated['user_id']);
                $violations = $this->shiftRuleService->validateRulesForUser($user, $startDate, $endDate);
            } else {
                $violations = $this->shiftRuleService->validateShiftRulesForDateRange($startDate, $endDate);
            }

            return new JsonResponse([
                'violations' => $this->shiftRuleService->mapViolationsToArray($violations),
                'violationsCount' => $violations->count(),
                'dateRange' => [
                    'start' => $startDate->toDateString(),
                    'end' => $endDate->toDateString()
                ]
            ]);
        } catch (\Exception $e) {
            return new JsonResponse([
                'error' => 'Error validating rules: ' . $e->getMessage()
            ], 422);
        }
    }

    /**
     * Filter der Verstoßliste/-exports aus der Query. Status-Default: aktiv.
     *
     * Liste (Inertia-GET, $forExport = false): darf nicht mit 422 antworten — Inertia würde nur stumm
     * zurückleiten (die Seite rendert keine Fehler). Deshalb keine exists-Regeln (unbekannte IDs
     * liefern eine leere Liste) und ein Zeitraum länger als ein Jahr wird auf von + 366 Tage begrenzt
     * (period_clamped = true, die Seite zeigt einen Hinweis); ohne Zeitraum = alle Einträge des Status.
     *
     * Export ($forExport = true): strikt — exists-Regeln und Zeitraum-Deckel mit 422; fehlende Grenzen
     * werden VOR der Prüfung aufgefüllt (ohne Angabe aktueller Monat, eine Grenze → höchstens ein Jahr),
     * damit ein Export nie unbegrenzt läuft.
     *
     * @return array{
     *     craft_ids: array<int, int>, user_id: int|null, shift_rule_id: int|null, severity: string|null,
     *     status: string, date_from: string|null, date_to: string|null, sort: string, period_clamped: bool
     * }
     */
    private function violationFilters(Request $request, bool $forExport = false): array
    {
        $validated = $request->validate([
            'craft_id' => 'nullable|array|max:100',
            'craft_id.*' => $forExport ? 'integer|exists:crafts,id' : 'integer',
            'user_id' => $forExport ? 'nullable|integer|exists:users,id' : 'nullable|integer',
            'shift_rule_id' => $forExport ? 'nullable|integer|exists:shift_rules,id' : 'nullable|integer',
            'severity' => 'nullable|in:warning,error',
            'status' => 'nullable|in:active,resolved,ignored,all',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
            'sort' => 'nullable|in:asc,desc',
            'per_page' => 'nullable|integer|in:25,50,100',
        ]);

        if ($forExport) {
            // Defaults VOR dem Deckel: eine fehlende Grenze macht den Export sonst unbegrenzt
            [
                $from,
                $to,
            ] = ExportPeriodLimit::resolveBounds($validated['date_from'] ?? null, $validated['date_to'] ?? null);
            $period = [
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
                'period_clamped' => false,
            ];
        } else {
            $period = ExportPeriodLimit::clampForList($validated['date_from'] ?? null, $validated['date_to'] ?? null);
        }

        return [
            'craft_ids' => array_values(array_filter(array_map('intval', (array) ($validated['craft_id'] ?? [])))),
            'user_id' => !empty($validated['user_id']) ? (int) $validated['user_id'] : null,
            'shift_rule_id' => !empty($validated['shift_rule_id']) ? (int) $validated['shift_rule_id'] : null,
            'severity' => $validated['severity'] ?? null,
            'status' => $validated['status'] ?? 'active',
            'date_from' => $period['date_from'],
            'date_to' => $period['date_to'],
            'sort' => $validated['sort'] ?? 'desc',
            'period_clamped' => $period['period_clamped'],
        ];
    }

    /**
     * Liste "Offene Verstöße": serverseitig paginiert (25/50/100, Default 50) mit Filtern Gewerke,
     * Person, Regel, Schwere, Status (Default aktiv), Zeitraum und Sortierung; Zähler-Chips (aktiv
     * gesamt / Fehler / Warnungen) über alle Seiten, unabhängig vom Statusfilter.
     */
    public function getPendingViolations(Request $request): Response
    {
        $filters = $this->violationFilters($request);
        $perPage = (int) $request->query('per_page', 50);
        $perPage = in_array($perPage, [25, 50, 100], true) ? $perPage : 50;

        return Inertia::render('ShiftWarnings/Violations', [
            'violations' => $this->shiftRuleService->paginateViolations($filters, $perPage, $filters['sort']),
            'counters' => $this->shiftRuleService->getViolationCounters($filters),
            'filters' => $filters,
            'perPage' => $perPage,
            // Filter-Stammdaten als Closure-Props: beim Erstaufruf enthalten, bei Teil-Reloads der Seite
            // (Paginierung/Filter mit only: [...]) nicht ausgewertet. Bewusst NICHT Inertia::optional(),
            // das würde die Props auch beim Erstaufruf weglassen.
            'crafts' => static fn () => \Artwork\Modules\Craft\Models\Craft::query()
                ->select('id', 'name', 'abbreviation', 'color')
                ->without(['craftShiftPlaner'])
                ->orderBy('name')
                ->get(),
            'rules' => static fn () => ShiftRule::query()->select('id', 'name', 'trigger_type')->orderBy('name')->get(),
            'users' => fn () => $this->shiftRuleService->getUsersWithViolations(),
            'bulkIgnoreLimit' => self::BULK_IGNORE_LIMIT,
        ]);
    }

    /**
     * Sammelaktion "Ignorieren": Auswahl (max. 200 IDs) mit Grund in einer Transaktion ignorieren —
     * dieselbe Logik wie das Ignorieren je Verstoß.
     */
    public function bulkIgnoreViolations(Request $request): RedirectResponse
    {
        // ignoreMany() zählt nur Verstöße mit Status active (fremde/erledigte IDs bleiben unberührt)
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:' . self::BULK_IGNORE_LIMIT,
            'ids.*' => 'integer|exists:shift_rule_violations,id',
            'ignore_reason' => 'required|string|max:500',
        ]);

        $count = $this->shiftRuleService->ignoreViolations(
            $validated['ids'],
            auth()->id(),
            $validated['ignore_reason']
        );

        return redirect()->back()->with('success', __(':count violations ignored.', ['count' => $count]));
    }

    /**
     * Excel-Export der Verstöße (Filter wie die Liste, Zeitraum Pflicht — Default aktueller Monat,
     * höchstens ein Jahr, sonst 422; siehe violationFilters($forExport = true)).
     * Dateiname verstoesse_YYYY-MM-DD_bis_YYYY-MM-DD.xlsx, Query wird in Chunks gelesen.
     */
    public function exportViolations(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $filters = $this->violationFilters($request, true);

        $export = new ShiftRuleViolationsExcelExport(
            app(ShiftRuleViolationRepository::class),
            $filters,
            $filters['sort'],
            $request->user()?->language ?? app()->getLocale()
        );

        return $export->download(sprintf('verstoesse_%s_bis_%s.xlsx', $filters['date_from'], $filters['date_to']));
    }

    public function assignContracts(AssignContractsToRuleRequest $request, ShiftRule $shiftRule): RedirectResponse
    {
        $this->shiftRuleService->syncContractsForRule($shiftRule, $request->validated()['contract_ids']);

        return redirect()->back()->with('success', __('Contracts successfully assigned'));
    }

    public function assignUsers(AssignUsersToRuleRequest $request, ShiftRule $shiftRule): RedirectResponse
    {
        $this->shiftRuleService->syncUsersForRule($shiftRule, $request->validated()['user_ids']);

        return redirect()->back()->with('success', __('Users successfully assigned'));
    }

    public function resolveViolation(Request $request, ShiftRuleViolation $violation): RedirectResponse
    {
        $this->shiftRuleService->resolveViolation($violation, auth()->id());

        return redirect()->back()->with('success', __('Rule violation successfully resolved'));
    }

    public function ignoreViolation(Request $request, ShiftRuleViolation $violation): RedirectResponse
    {
        $validated = $request->validate([
            'ignore_reason' => 'required|string|max:500',
        ]);

        $this->shiftRuleService->ignoreViolation($violation, auth()->id(), $validated['ignore_reason']);

        return redirect()->back()->with('success', __('Rule violation successfully ignored'));
    }

    /**
     * DP-17 Verlauf: Activity-Log des Verstoßes und seiner Ersatzfreitage plus Genehmigungsvermerk
     * (bearbeitet/ignoriert von … am …) und ob eine Nachbearbeitung noch möglich ist.
     */
    public function violationHistory(ShiftRuleViolation $violation): JsonResponse
    {
        $violation->loadMissing(['resolvedByUser:id,first_name,last_name']);

        return new JsonResponse([
            'violation' => [
                'id' => $violation->id,
                'status' => $violation->status,
                'resolved_at' => $violation->resolved_at?->toIso8601String(),
                'resolved_by_user' => $violation->resolvedByUser ? [
                    'first_name' => $violation->resolvedByUser->first_name,
                    'last_name' => $violation->resolvedByUser->last_name,
                ] : null,
                'has_granted_compensation' => $this->shiftRuleService->hasGrantedCompensation($violation),
                'can_reprocess' => $violation->status === 'resolved'
                    && !$this->shiftRuleService->hasGrantedCompensation($violation),
            ],
            'entries' => $this->shiftRuleService->getViolationHistory($violation),
        ]);
    }

    public function storeManualViolation(StoreManualViolationRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->shiftRuleService->createManualViolation([
            'user_id' => $validated['user_id'],
            // "Sonstiges (ohne Regel)": shift_rule_id null, Titel Pflicht (Request)
            'shift_rule_id' => $validated['shift_rule_id'] ?? null,
            'title' => !empty($validated['shift_rule_id']) ? null : ($validated['title'] ?? null),
            'violation_date' => $validated['violation_date'],
            'reason' => $validated['reason'] ?? null,
            'severity' => $validated['severity'] ?? 'warning',
            'status' => 'active',
            'is_manual' => true,
            'created_by_user_id' => auth()->id(),
        ]);

        return redirect()->back()->with('success', __('Rule violation successfully created'));
    }

    /**
     * Verstoß bearbeiten (Ersatzfreitage buchen). DP-17: auch ein bereits bearbeiteter Verstoß darf
     * nachbearbeitet werden, solange keiner seiner Ersatzfreitage gewährt wurde — sonst 422.
     */
    public function processViolation(ProcessViolationRequest $request, ShiftRuleViolation $violation): RedirectResponse
    {
        if (!in_array($violation->status, ['active', 'resolved'], true)) {
            return redirect()->back()->with(
                'error',
                __('This violation has already been processed or ignored. Open it from the history to see details.')
            );
        }

        if ($violation->status === 'resolved' && $this->shiftRuleService->hasGrantedCompensation($violation)) {
            abort(
                422,
                __('This rule violation cannot be edited anymore: a compensation day has already been granted.')
            );
        }

        $validated = $request->validated();

        $days = (float) $validated['compensation_days'];
        if (round($days * 2) !== (float) ($days * 2)) {
            return redirect()->back()->withErrors([
                'compensation_days' => __('Compensation days are entered in half days (0.5; 1; 1.5 …).'),
            ]);
        }

        $attributes = [
            'compensation_days' => $validated['compensation_days'],
            'compensation_deadline' => $validated['compensation_deadline'],
            'compensation_reason' => $validated['compensation_reason'] ?? null,
            'for_holiday' => $validated['for_holiday'] ?? false,
            'half_day_period' => $validated['half_day_period'] ?? null,
        ];

        if ($violation->status === 'resolved') {
            $this->shiftRuleService->reprocessViolation($violation, $attributes, auth()->id());
        } else {
            $this->shiftRuleService->processViolation($violation, $attributes, auth()->id());
        }

        app(\Artwork\Modules\User\Services\WorkingHourCacheService::class)
            ->forgetForEntity('user', $violation->user_id);

        return redirect()->back()->with('success', __('Rule violation successfully processed'));
    }

    public function grantCompensationDay(
        Request $request,
        CompensationDayOff $compensationDayOff
    ): JsonResponse|RedirectResponse {
        if ($compensationDayOff->isGranted()) {
            return new JsonResponse(['error' => 'Compensation day already granted.'], 422);
        }

        $validated = $request->validate([
            'granted_date' => 'required|date',
            'remove_shifts' => 'boolean',
            'check_only' => 'boolean',
            'half_day_period' => 'nullable|in:morning,afternoon,both',
        ]);

        $grantedDate = $validated['granted_date'];

        // Check if user has shifts on that date (unified shift_workers pivot)
        $shiftsOnDate = $this->userShiftWorkersOnDateQuery($compensationDayOff->user_id, $grantedDate)->count();

        if (!empty($validated['check_only'])) {
            return new JsonResponse([
                'has_shifts' => $shiftsOnDate > 0,
                'shift_count' => $shiftsOnDate,
            ]);
        }

        // Remove shifts if requested - via ShiftWorkerService so activity log, change
        // records and notifications fire like a manual removal from the shift plan.
        if (!empty($validated['remove_shifts']) && $shiftsOnDate > 0) {
            $shiftWorkerService = app(\Artwork\Modules\Shift\Services\ShiftWorkerService::class);
            $pivots = $this->userShiftWorkersOnDateQuery($compensationDayOff->user_id, $grantedDate)
                ->with('shift')
                ->get();
            // Nur aus Schichten planbarer Gewerke entfernen – sonst wird gar nichts geändert
            app(\Artwork\Modules\Craft\Services\CraftScopeService::class)
                ->assertCanPlanShifts($request->user(), $pivots->pluck('shift')->filter());
            /** @var \Artwork\Modules\Shift\Models\ShiftWorker $pivot */
            foreach ($pivots as $pivot) {
                $shiftWorkerService->removeFromShift(
                    $pivot,
                    true,
                    app(\Artwork\Modules\Notification\Services\NotificationService::class),
                    app(\Artwork\Modules\Vacation\Services\VacationConflictService::class),
                    app(\Artwork\Modules\Availability\Services\AvailabilityConflictService::class),
                    app(\Artwork\Modules\Change\Services\ChangeService::class)
                );
            }
        }

        $period = $validated['half_day_period'] ?? null;
        $isHalfDay = (float) $compensationDayOff->value < 1.0;

        // "both" pairs a second open half day on the same date (morning + afternoon = whole day off).
        if ($isHalfDay && $period === 'both') {
            $secondHalf = $this->compensationDayOffRepository()
                ->findOpenHalfForUserExcept($compensationDayOff->user_id, $compensationDayOff->id);

            if (!$secondHalf) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                'half_day_period' => __('"Both" requires two open half days off. Create the second half day '
                        . 'first via "Grant compensation day".'),
                ]);
            }

            $compensationDayOff->update([
                'half_day_period' => 'morning',
                'granted_date' => $grantedDate,
                'granted_by' => auth()->id(),
                'granted_at' => now(),
            ]);
            $secondHalf->update([
                'half_day_period' => 'afternoon',
                'granted_date' => $grantedDate,
                'granted_by' => auth()->id(),
                'granted_at' => now(),
            ]);
        } else {
            $compensationDayOff->update([
                'half_day_period' => $isHalfDay ? $period : null,
                'granted_date' => $grantedDate,
                'granted_by' => auth()->id(),
                'granted_at' => now(),
            ]);
        }

        // Invalidate WorkingHourCache
        app(\Artwork\Modules\User\Services\WorkingHourCacheService::class)
            ->forgetForEntity('user', $compensationDayOff->user_id);

        // Immediately re-validate shift rules for the affected day so HFT/shift conflicts surface at once.
        if ($compensationDayOff->user) {
            $day = Carbon::parse($grantedDate);
            $this->shiftRuleService->validateRulesForUser($compensationDayOff->user, $day->copy(), $day->copy());
        }

        return redirect()->back()->with('success', __('Compensation day successfully granted'));
    }

    /**
     * Schicht-Zuweisungen eines Users an einem Tag aus der vereinheitlichten shift_workers-Pivot.
     * Matcht Pivot-Zeitraum (worker-individuelle Zeiten) ODER Schicht-Zeitraum.
     */
    private function userShiftWorkersOnDateQuery(int $userId, string $date): \Illuminate\Database\Eloquent\Builder
    {
        return \Artwork\Modules\Shift\Models\ShiftWorker::query()
            ->where('employable_type', User::class)
            ->where('employable_id', $userId)
            ->where(function ($query) use ($date): void {
                $query->where(function ($subQuery) use ($date): void {
                    $subQuery->whereDate('start_date', '<=', $date)
                        ->whereDate('end_date', '>=', $date);
                })->orWhereHas('shift', function ($subQuery) use ($date): void {
                    $subQuery->whereDate('start_date', '<=', $date)
                        ->whereDate('end_date', '>=', $date);
                });
            });
    }

    private function compensationDayOffRepository(): CompensationDayOffRepository
    {
        return app(CompensationDayOffRepository::class);
    }

    public function checkCompensationDay(Request $request, CompensationDayOff $compensationDayOff): JsonResponse
    {
        $validated = $request->validate([
            'granted_date' => 'required|date',
        ]);

        $shiftsOnDate = $this->userShiftWorkersOnDateQuery(
            $compensationDayOff->user_id,
            $validated['granted_date']
        )->count();

        // Special day check: granting a half day off on a "Sondertag" violates the halfDayOffOnSpecialDay rule.
        $specialDayRule = null;
        $isHalfDay = (float) $compensationDayOff->value < 1.0;

        if (
            $isHalfDay
            && \Artwork\Modules\Holidays\Models\Holiday::isSpecialDay($validated['granted_date'])
            && $compensationDayOff->user
        ) {
            // Regeln des am Ersatzfrei-Tag gültigen Vertrags
            $rule = $this->shiftRuleService->getActiveRuleByTriggerTypeForUser(
                $compensationDayOff->user,
                'halfDayOffOnSpecialDay',
                Carbon::parse($validated['granted_date'])
            );
            if ($rule) {
                $specialDayRule = [
                    'id' => $rule->id,
                    'name' => $rule->name,
                    'description' => $rule->description,
                ];
            }
        }

        return new JsonResponse([
            'has_shifts' => $shiftsOnDate > 0,
            'shift_count' => $shiftsOnDate,
            'special_day' => $specialDayRule !== null,
            'special_day_rule' => $specialDayRule,
        ]);
    }

    public function getOpenCompensationDays(User $user): JsonResponse
    {
        $compensationDayOffRepository = app(CompensationDayOffRepository::class);

        return new JsonResponse(
            $compensationDayOffRepository->getOpenForUser($user->id)
        );
    }

    public function getViolationsForDateRange(GetViolationsForDateRangeRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $violations = $this->shiftRuleService->getViolationsForDateRange(
            $validated['start_date'],
            $validated['end_date'],
            $validated['user_ids'] ?? null
        );

        return new JsonResponse($violations);
    }

    public function activeRules(): JsonResponse
    {
        return new JsonResponse(
            $this->shiftRuleService->getActiveRules(['id', 'name', 'description', 'warning_color', 'trigger_type'])
        );
    }

    public function revokeCompensationDay(CompensationDayOff $compensationDayOff): RedirectResponse
    {
        if (!$compensationDayOff->isGranted()) {
            return redirect()->back()->with('error', 'Compensation day is not granted.');
        }

        $compensationDayOff->update([
            'granted_date' => null,
            'granted_by' => null,
            'granted_at' => null,
        ]);

        app(\Artwork\Modules\User\Services\WorkingHourCacheService::class)
            ->forgetForEntity('user', $compensationDayOff->user_id);

        return redirect()->back()->with('success', __('Compensation day revoked successfully'));
    }

    public function deleteCompensationDay(Request $request, CompensationDayOff $compensationDayOff): RedirectResponse
    {
        $validated = $request->validate([
            'delete_reason' => 'required|string|max:500',
        ]);

        activity('compensation_day_off')
            ->performedOn($compensationDayOff)
            ->causedBy(auth()->user())
            ->withProperties([
                'delete_reason' => $validated['delete_reason'],
                'deleted_data' => $compensationDayOff->toArray(),
            ])
            ->event('deleted_with_reason')
            ->log('Compensation day off deleted');

        $userId = $compensationDayOff->user_id;
        $compensationDayOff->delete();

        app(\Artwork\Modules\User\Services\WorkingHourCacheService::class)
            ->forgetForEntity('user', $userId);

        return redirect()->back()->with('success', __('Compensation day successfully deleted'));
    }

    public function getUserWeekSchedule(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'required|date',
        ]);

        $date = Carbon::parse($validated['date']);
        $monday = $date->copy()->startOfWeek(Carbon::MONDAY);
        $sunday = $monday->copy()->addDays(6);

        $dayNames = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

        // Load shifts for the week from the unified shift_workers pivot. The pivot carries
        // per-worker dates/times that may differ from the shift itself (individual shift times).
        $weekStart = $monday->toDateString();
        $weekEnd = $sunday->toDateString();
        $shifts = $user->shifts()
            ->where(function ($query) use ($weekStart, $weekEnd): void {
                $query->where(function ($subQuery) use ($weekStart, $weekEnd): void {
                    $subQuery->whereDate('shifts.start_date', '<=', $weekEnd)
                        ->whereDate('shifts.end_date', '>=', $weekStart);
                })->orWhere(function ($subQuery) use ($weekStart, $weekEnd): void {
                    $subQuery->whereDate('shift_workers.start_date', '<=', $weekEnd)
                        ->whereDate('shift_workers.end_date', '>=', $weekStart);
                });
            })
            ->get();

        // Load individual times for the week
        $individualTimes = $user->individualTimes()
            ->where('start_date', '<=', $sunday->toDateString())
            ->where('end_date', '>=', $monday->toDateString())
            ->get();

        // Load vacations for the week
        $vacations = $user->vacations()
            ->whereBetween('date', [$monday->toDateString(), $sunday->toDateString()])
            ->get()
            ->keyBy('date');

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $currentDay = $monday->copy()->addDays($i);
            $dateStr = $currentDay->toDateString();

            $dayShifts = $shifts->filter(function ($shift) use ($dateStr) {
                $shiftStart = $shift->pivot->start_date ?? $shift->start_date;
                $shiftEnd = $shift->pivot->end_date ?? $shift->end_date;
                if (!$shiftStart || !$shiftEnd) {
                    return false;
                }
                return Carbon::parse($shiftStart)->toDateString() <= $dateStr
                    && Carbon::parse($shiftEnd)->toDateString() >= $dateStr;
            })->map(fn ($shift) => [
                'start' => substr((string) ($shift->pivot->start_time ?? $shift->start ?? ''), 0, 5),
                'end' => substr((string) ($shift->pivot->end_time ?? $shift->end ?? ''), 0, 5),
            ])->values();

            $dayIndividualTimes = $individualTimes->filter(function ($it) use ($dateStr) {
                return $it->start_date <= $dateStr && $it->end_date >= $dateStr;
            })->map(fn ($it) => [
                'start_time' => $it->start_time ?? '',
                'end_time' => $it->end_time ?? '',
                'title' => $it->title ?? '',
            ])->values();

            $vacation = $vacations->get($dateStr);

            $days[] = [
                'date' => $dateStr,
                'day_name' => $dayNames[$i],
                'day_short' => $currentDay->format('d.m'),
                'is_selected' => $dateStr === $date->toDateString(),
                'shifts' => $dayShifts,
                'individual_times' => $dayIndividualTimes,
                'is_free' => $dayShifts->isEmpty() && $dayIndividualTimes->isEmpty() && !$vacation,
                'vacation_type' => $vacation?->type ?? null,
            ];
        }

        return new JsonResponse([
            'calendar_week' => $monday->isoWeek(),
            'days' => $days,
        ]);
    }

    public function storeManualCompensationDay(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'value' => 'required|in:0.5,1.0',
            'deadline' => 'required|date',
            'reason' => 'nullable|string|max:500',
            'for_holiday' => 'sometimes|boolean',
            'half_day_period' => 'nullable|in:morning,afternoon',
        ]);

        $isHalfDay = (float) $validated['value'] < 1.0;

        CompensationDayOff::create([
            'user_id' => $validated['user_id'],
            'violation_id' => null,
            'value' => $validated['value'],
            'deadline' => $validated['deadline'],
            'reason' => $validated['reason'] ?? null,
            'for_holiday' => $validated['for_holiday'] ?? false,
            // The period only applies to a half day.
            'half_day_period' => $isHalfDay ? ($validated['half_day_period'] ?? null) : null,
        ]);

        return redirect()->back()->with('success', __('Compensation day created successfully'));
    }
}
