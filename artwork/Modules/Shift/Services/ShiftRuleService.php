<?php

namespace Artwork\Modules\Shift\Services;

use Artwork\Modules\Shift\Models\CompensationDayOff;
use Artwork\Modules\Shift\Models\ShiftRule;
use Artwork\Modules\Shift\Models\ShiftRuleViolation;
use Artwork\Modules\Shift\Repositories\CompensationDayOffRepository;
use Artwork\Modules\Shift\RuleChecks\AbstractRuleCheck;
use Artwork\Modules\Shift\RuleChecks\ShiftRuleCheckContext;
use Spatie\Activitylog\Models\Activity;
use Artwork\Modules\Shift\Repositories\ShiftRuleRepository;
use Artwork\Modules\Shift\Repositories\ShiftRuleViolationRepository;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Models\UserContract;
use Artwork\Modules\User\Services\ContractSettingsResolver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class ShiftRuleService
{
    /** @var array<int, EloquentCollection<int, ShiftRule>>|null Regeln je Vertrag, nur während eines Laufs */
    private ?array $rulesByContractCache = null;

    public function __construct(
        private readonly ShiftRuleRepository $shiftRuleRepository,
        private readonly ShiftRuleViolationRepository $shiftRuleViolationRepository,
        private readonly CompensationDayOffRepository $compensationDayOffRepository,
        private readonly ShiftRuleCheckFactory $ruleCheckFactory,
        private readonly ShiftRuleRevalidationService $revalidationService,
        private readonly ContractSettingsResolver $contractSettings,
    ) {
    }

    public function getAllWithRelations(): EloquentCollection
    {
        return $this->shiftRuleRepository->getAllWithRelations();
    }

    /**
     * Regeln mit Zählern offener Verstöße für die Einstellungsliste (siehe Repository).
     */
    public function getAllForSettings(): EloquentCollection
    {
        return $this->shiftRuleRepository->getAllForSettings();
    }

    public function getActiveRules(array $columns = ['*']): EloquentCollection
    {
        return $this->shiftRuleRepository->getActive($columns);
    }

    public function createRule(array $attributes, ?array $contractIds = null, ?array $userIds = null): ShiftRule
    {
        $rule = $this->shiftRuleRepository->createRule($attributes);

        if (!empty($contractIds)) {
            $rule->contracts()->sync($contractIds);
        }

        if (!empty($userIds)) {
            $rule->usersToNotify()->sync($userIds);
        }

        // Neue Regel: Personen der zugeordneten Verträge neu prüfen (auch jenseits der 14-Tage-Cron-Sicht).
        $this->revalidationService->revalidateForContracts($contractIds ?? []);

        return $rule;
    }

    public function updateRule(
        ShiftRule $rule,
        array $attributes,
        ?array $contractIds = null,
        ?array $userIds = null
    ): ShiftRule {
        $previousContractIds = $rule->contracts()->pluck('user_contracts.id')->all();

        $this->shiftRuleRepository->update($rule, $attributes);

        $rule->contracts()->sync($contractIds ?? []);
        $rule->usersToNotify()->sync($userIds ?? []);

        // Geänderter Wert/Status oder geänderte Vertragszuordnung: alte UND neue Verträge neu prüfen.
        $this->revalidationService->revalidateForContracts(array_merge($previousContractIds, $contractIds ?? []));

        return $rule;
    }

    /**
     * Regel ein- oder ausschalten. Eine ausgeschaltete Regel wird nicht mehr ausgewertet und erzeugt
     * keine neuen Verstöße (getRulesForContract() lädt nur aktive Regeln). Ihre bestehenden offenen
     * Verstöße bleiben stehen (removeStaleViolations() fasst sie nicht an) und sind in der Liste als
     * „Regel deaktiviert“ erkennbar. Beim Einschalten werden die Personen der zugeordneten Verträge
     * neu geprüft: Das räumt überholte Verstöße auf und legt fehlende an.
     */
    public function setRuleActive(ShiftRule $rule, bool $active): ShiftRule
    {
        if ((bool) $rule->is_active === $active) {
            return $rule;
        }

        $this->shiftRuleRepository->update($rule, ['is_active' => $active]);

        if ($active) {
            $this->revalidationService->revalidateForContracts(
                $rule->contracts()->pluck('user_contracts.id')->all()
            );
        }

        return $rule;
    }

    /**
     * Regel löschen (Soft Delete — die FK-Kaskade greift daher NICHT): ihre aktiven automatischen
     * Verstöße werden hier entfernt, bearbeitete/ignorierte und manuelle bleiben als Historie.
     * Die betroffenen Personen werden anschließend neu geprüft.
     */
    public function deleteRule(ShiftRule $rule): bool
    {
        $contractIds = $rule->contracts()->pluck('user_contracts.id')->all();

        ShiftRuleViolation::query()
            ->where('shift_rule_id', $rule->id)
            ->where('status', 'active')
            ->where('is_manual', false)
            ->get()
            ->each->delete();

        $deleted = $this->shiftRuleRepository->delete($rule);

        $this->revalidationService->revalidateForContracts($contractIds);

        return $deleted;
    }

    public function syncContractsForRule(ShiftRule $rule, array $contractIds): void
    {
        $previousContractIds = $rule->contracts()->pluck('user_contracts.id')->all();

        $rule->contracts()->sync($contractIds);

        $this->revalidationService->revalidateForContracts(array_merge($previousContractIds, $contractIds));
    }

    public function syncUsersForRule(ShiftRule $rule, array $userIds): void
    {
        $rule->usersToNotify()->sync($userIds);
    }

    public function updateContractAssignments(UserContract $contract, array $ruleIds): void
    {
        $contract->shiftRules()->sync($ruleIds);

        $this->revalidationService->revalidateForContracts([$contract->id]);
    }

    /**
     * Seite der gefilterten Verstöße (Liste "Offene Verstöße"), Einträge bereits fürs Frontend gemappt.
     */
    public function paginateViolations(
        array $filters,
        int $perPage,
        string $sortDirection = 'desc'
    ): \Illuminate\Contracts\Pagination\LengthAwarePaginator {
        return $this->shiftRuleViolationRepository
            ->paginateFiltered($filters, $perPage, $sortDirection)
            ->withQueryString()
            ->through(fn (ShiftRuleViolation $violation) => $this->mapViolationToArray($violation));
    }

    /**
     * @return array{total: int, error: int, warning: int}
     */
    public function getViolationCounters(array $filters): array
    {
        return $this->shiftRuleViolationRepository->countActiveBySeverity($filters);
    }

    public function getUsersWithViolations(): Collection
    {
        return $this->shiftRuleViolationRepository->getUsersWithViolations();
    }

    /**
     * Sammelaktion "Ignorieren" (max. 200 IDs je Aufruf, siehe Controller); liefert die Anzahl der
     * tatsächlich ignorierten (vorher aktiven) Verstöße.
     *
     * @param array<int, int> $ids
     */
    public function ignoreViolations(array $ids, ?int $userId, string $ignoreReason): int
    {
        return $this->shiftRuleViolationRepository->ignoreMany($ids, $userId, $ignoreReason);
    }

    public function getViolationsForDateRange(
        string $startDate,
        string $endDate,
        ?array $userIds = null
    ): Collection {
        return $this->shiftRuleViolationRepository
            ->getActiveForDateRange($startDate, $endDate, $userIds)
            ->groupBy('user_id')
            ->map(fn ($userViolations) => $userViolations->groupBy(
                fn ($v) => $v->violation_date->format('Y-m-d')
            ));
    }

    public function createManualViolation(array $attributes): ShiftRuleViolation
    {
        return $this->shiftRuleViolationRepository->createViolation($attributes);
    }

    public function resolveViolation(ShiftRuleViolation $violation, ?int $userId = null): void
    {
        $this->shiftRuleViolationRepository->resolve($violation, $userId);
    }

    public function ignoreViolation(
        ShiftRuleViolation $violation,
        ?int $userId = null,
        ?string $ignoreReason = null
    ): void {
        $this->shiftRuleViolationRepository->ignore($violation, $userId, $ignoreReason);
    }

    public function processViolation(ShiftRuleViolation $violation, array $attributes, int $userId): void
    {
        $this->shiftRuleViolationRepository->update($violation, $attributes);

        $violation->resolve($userId);

        $this->compensationDayOffRepository->createFromProcessing(
            $violation->user_id,
            $violation->id,
            (float) $attributes['compensation_days'],
            $attributes['compensation_deadline'],
            $attributes['compensation_reason'] ?? null,
            $attributes['for_holiday'] ?? false,
            $attributes['half_day_period'] ?? null
        );
    }

    /**
     * DP-17 Nachbearbeitung: Ein bereits bearbeiteter (resolved) Verstoß darf erneut bearbeitet werden,
     * solange keiner seiner Ersatzfreitage gewährt wurde. Ungewährte Ersatzfreitage werden ersetzt,
     * die Felder aktualisiert und der alte/neue Stand im Activity-Log festgehalten.
     */
    public function hasGrantedCompensation(ShiftRuleViolation $violation): bool
    {
        return $violation->compensationDayOffs()->whereNotNull('granted_at')->exists();
    }

    public function reprocessViolation(ShiftRuleViolation $violation, array $attributes, int $userId): void
    {
        $before = [
            'compensation_days' => $violation->compensation_days,
            'compensation_deadline' => $violation->compensation_deadline?->toDateString(),
            'compensation_reason' => $violation->compensation_reason,
            'for_holiday' => (bool) $violation->compensationDayOffs()->where('for_holiday', true)->exists(),
            'half_day_period' => $violation->compensationDayOffs()->whereNotNull('half_day_period')
                ->value('half_day_period'),
        ];

        $violation->compensationDayOffs()->whereNull('granted_at')->get()->each->delete();

        $this->shiftRuleViolationRepository->update($violation, [
            'compensation_days' => $attributes['compensation_days'],
            'compensation_deadline' => $attributes['compensation_deadline'],
            'compensation_reason' => $attributes['compensation_reason'] ?? null,
            'resolved_at' => now(),
            'resolved_by' => $userId,
        ]);

        $this->compensationDayOffRepository->createFromProcessing(
            $violation->user_id,
            $violation->id,
            (float) $attributes['compensation_days'],
            $attributes['compensation_deadline'],
            $attributes['compensation_reason'] ?? null,
            $attributes['for_holiday'] ?? false,
            $attributes['half_day_period'] ?? null
        );

        $after = [
            'compensation_days' => $attributes['compensation_days'],
            'compensation_deadline' => $attributes['compensation_deadline'],
            'compensation_reason' => $attributes['compensation_reason'] ?? null,
            'for_holiday' => (bool) ($attributes['for_holiday'] ?? false),
            'half_day_period' => $attributes['half_day_period'] ?? null,
        ];

        activity('shift_rule_violation')
            ->performedOn($violation)
            ->causedBy($userId ? User::find($userId) : null)
            ->withProperties(['old' => $before, 'attributes' => $after])
            ->event('reprocessed')
            ->log('Rule violation reprocessed');
    }

    /**
     * Verlauf eines Verstoßes: Activity-Log-Einträge des Verstoßes selbst und seiner Ersatzfreitage
     * (Spatie activity_log via subject_type/subject_id), chronologisch mit Verursacher, Ereignis und
     * geänderten Feldern (alt -> neu).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getViolationHistory(ShiftRuleViolation $violation): array
    {
        // Auch bereits gelöschte Ersatzfreitage (Nachbearbeitung) sollen im Verlauf sichtbar bleiben:
        // ihre IDs stehen nur noch im "created"-Eintrag des Activity-Logs (properties.attributes.violation_id).
        $dayOffIds = $violation->compensationDayOffs()->pluck('id')
            ->merge(
                Activity::query()
                    ->where('subject_type', CompensationDayOff::class)
                    ->where('properties->attributes->violation_id', $violation->id)
                    ->pluck('subject_id')
            )
            ->filter()
            ->unique()
            ->values();

        $activities = Activity::query()
            ->with('causer')
            ->where(function ($query) use ($violation, $dayOffIds): void {
                $query->where(function ($sub) use ($violation): void {
                    $sub->where('subject_type', ShiftRuleViolation::class)
                        ->where('subject_id', $violation->id);
                });
                if ($dayOffIds->isNotEmpty()) {
                    $query->orWhere(function ($sub) use ($dayOffIds): void {
                        $sub->where('subject_type', CompensationDayOff::class)
                            ->whereIn('subject_id', $dayOffIds);
                    });
                }
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return $activities->map(function (Activity $activity): array {
            $properties = $activity->properties ?? collect();
            $new = (array) ($properties['attributes'] ?? []);
            $old = (array) ($properties['old'] ?? []);

            $changes = [];
            foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $field) {
                $oldValue = $old[$field] ?? null;
                $newValue = $new[$field] ?? null;
                if ($oldValue === $newValue) {
                    continue;
                }
                $changes[] = [
                    'field' => $field,
                    'old' => $oldValue,
                    'new' => $newValue,
                ];
            }

            $extra = collect($properties)->except(['attributes', 'old'])->all();

            return [
                'id' => $activity->id,
                'subject_type' => $activity->subject_type === CompensationDayOff::class
                    ? 'compensation_day_off'
                    : 'violation',
                'subject_id' => $activity->subject_id,
                'event' => $activity->event ?? $activity->description,
                'description' => $activity->description,
                'causer' => $activity->causer ? [
                    'id' => $activity->causer->id,
                    'first_name' => $activity->causer->first_name ?? null,
                    'last_name' => $activity->causer->last_name ?? null,
                ] : null,
                'changes' => $changes,
                'extra' => $extra,
                'created_at' => $activity->created_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    /**
     * Regelprüfung für eine Person im Zeitraum. Nach dem Lauf werden automatische Verstöße, die der Lauf
     * NICHT (neu) erzeugt oder bestätigt hat, gelöscht (siehe removeStaleViolations). Ohne Vertrag bzw.
     * ohne zugeordnete Regeln gelten alle automatischen aktiven Verstöße im Zeitraum als veraltet.
     *
     * Batching: Schichten (mit Pivot-Zeiten), Individualzeiten, Ersatzfreitage und Sondertage werden
     * einmal je Person und Lauf in einen ShiftRuleCheckContext geladen (Rand: Rückblick für "Tage in
     * Folge", Wochenfenster, Vortag für Ruhezeiten) und an alle Checks gereicht — die Zahl der Abfragen
     * je Person ist damit unabhängig von der Tagesanzahl.
     *
     * Vertragshistorie: Geprüft werden die Regeln aller Verträge der Historie der Person; ob eine Regel greift,
     * entscheidet je Verstoß der Vertrag eines Stichtags (siehe AbstractRuleCheck::setViolationDateFilter()):
     *  - Tagesregeln und Regeln, die auf einen Arbeitstag buchen (Tageshöchstzeit, Ruhezeiten, Wochenmaximum,
     *    Tage in Folge, Wochendurchschnitt, Nachtarbeit, Sonn-/Feiertagsarbeit): der Vertrag des Tages, auf den
     *    der Verstoß gebucht wird (violation_date). Die Tage davor zählen als Tatsachen mit.
     *  - Regeln, die über einen Zeitraum zählen und auf dessen Ende buchen (freie Tage je Woche, freie Sonntage
     *    je Spielzeithälfte und je Kalenderjahr): der Vertrag des letzten Tages im gezählten Zeitraum, an dem
     *    ein Vertrag gilt, auch wenn er vor dem Buchungstag endet. Grenzwerte aus dem Vertrag (freie Tage je
     *    Woche) kommen aus demselben Vertrag; nur das Vertragsziel der freien Sonntage je Hälfte wird wie im
     *    Info-Fenster anteilig über die Hälfte gerechnet, damit Regel und Kennzahl denselben Wert zeigen.
     *  - Überstundenfrist: der Vertrag, aus dem die Überstunden stammen (gültig am Buchungstag des Eintrags).
     * Gilt die Regel am Stichtag nicht, entsteht kein Verstoß, ein bestehender automatischer Verstoß gilt als
     * veraltet. An Tagen ohne Vertrag gelten keine Regeln. Die Historie wird je Person einmal geladen, die
     * Regeln je Vertrag einmal je Lauf. Alle Verträge der Historie (nicht nur die im Prüfzeitraum), weil
     * Zeitraum-Regeln auf Verträge außerhalb des Zeitraums zurückgreifen (z. B. Frist nach Austritt).
     */
    public function validateRulesForUser(
        User $user,
        Carbon $startDate,
        Carbon $endDate
    ): Collection {
        $violations = collect();

        $user->loadMissing('contractAssigns.userContract');
        /** @var array<int, list<int>> $ruleIdsByContract Vertrags-ID => IDs seiner aktiven Regeln */
        $ruleIdsByContract = [];
        $rules = $this->rulesForHistory($user, $ruleIdsByContract);

        [$daysBefore, $daysAfter] = $this->contextWindowFor($rules, $startDate, $endDate);
        $context = ShiftRuleCheckContext::forRange($user, $startDate, $endDate, $daysBefore, $daysAfter);

        // Je Regel das Fenster, das der Check tatsächlich beurteilt hat (Standard: der Zeitraum).
        $coveredRangeByRule = [];
        $checksWithContext = [];

        try {
            foreach ($rules as $rule) {
                if (!$this->ruleCheckFactory->has($rule->trigger_type)) {
                    // Unbekannter Regeltyp (z. B. Altbestand): weder prüfen noch aufräumen.
                    $coveredRangeByRule[$rule->id] = null;
                    continue;
                }

                $check = $this->ruleCheckFactory->create($rule->trigger_type);
                if ($check instanceof AbstractRuleCheck) {
                    $check->setContext($context);
                    $check->setViolationDateFilter(
                        function (Carbon $date) use ($user, $rule, &$ruleIdsByContract): bool {
                            $contract = $user->activeWorkContract($date);
                            if ($contract === null) {
                                return false;
                            }
                            $ruleIdsByContract[$contract->id] ??= $this->getRulesForContract($contract)
                                ->pluck('id')
                                ->all();

                            return in_array($rule->id, $ruleIdsByContract[$contract->id], true);
                        }
                    );
                    $checksWithContext[] = $check;
                }

                // null = Verstoßdatum außerhalb der Gültigkeit der Regel (Vertrag des Tages)
                $ruleViolations = $check->check($rule, $user, $startDate, $endDate)->filter();
                $violations = $violations->concat($ruleViolations);

                $coveredRangeByRule[$rule->id] = $check instanceof AbstractRuleCheck
                    ? $check->getCoveredRange($rule, $startDate, $endDate)
                    : [$startDate->copy()->startOfDay(), $endDate->copy()->startOfDay()];
            }
        } finally {
            foreach ($checksWithContext as $check) {
                $check->setContext(null);
                $check->setViolationDateFilter(null);
            }
        }

        $this->removeStaleViolations(
            $user,
            $startDate,
            $endDate,
            $violations->pluck('id')->filter()->unique()->all(),
            $coveredRangeByRule
        );

        return $violations;
    }

    /**
     * Aktive Regeln aller Verträge der (geladenen) Vertragshistorie der Person, ohne Duplikate.
     * Füllt $ruleIdsByContract (Vertrags-ID => Regel-IDs) für die Prüfung je Stichtag.
     *
     * @param array<int, list<int>> $ruleIdsByContract
     * @return Collection<int, ShiftRule>
     */
    private function rulesForHistory(User $user, array &$ruleIdsByContract): Collection
    {
        $rules = collect();
        foreach ($user->contractAssigns as $assign) {
            $contract = $assign->userContract;
            if ($contract === null || array_key_exists($contract->id, $ruleIdsByContract)) {
                continue;
            }
            $contractRules = $this->getRulesForContract($contract);
            $ruleIdsByContract[$contract->id] = $contractRules->pluck('id')->all();
            $rules = $rules->concat($contractRules);
        }

        return $rules->unique('id')->values();
    }

    /** Deckel für den Rand des Datenkontexts in beide Richtungen (Tage). */
    private const MAX_CONTEXT_MARGIN_DAYS = 53 * 7;

    /**
     * Rand des Datenkontexts (Tage vor/nach dem Prüfzeitraum), so dass jeder aktive Check seine Daten aus
     * dem einmal geladenen Kontext bedienen kann statt je Person/Tag auf Direktabfragen zurückzufallen:
     *  - getContextRange() je Regel (volle Wochen, period_weeks-Rückblick der Durchschnitts-Wochenstunden)
     *    plus ein Tag Rand für Vor-/Folgetag (Ruhezeiten, Nachtarbeit über Mitternacht, freie Tage);
     *    null = kein Beitrag (z. B. Jahres-/Spielzeit-Sonntagsregeln und Überstundenfrist, die den
     *    Kontext sonst auf ein Jahr aufblähen würden — sie fragen ihre Daten direkt ab),
     *  - "Tage in Folge": Regelwert + 1 Tage zurück (laufende Serie vor dem Zeitraum),
     *  - mindestens 7 Tage (Wochenfenster), höchstens 53 Wochen je Richtung.
     *
     * @param Collection<int, ShiftRule> $rules
     * @return array{0: int, 1: int} [Tage zurück, Tage voraus]
     */
    private function contextWindowFor(Collection $rules, Carbon $startDate, Carbon $endDate): array
    {
        $start = $startDate->copy()->startOfDay();
        $end = $endDate->copy()->startOfDay();
        $daysBefore = 7;
        $daysAfter = 7;

        foreach ($rules as $rule) {
            if ($rule->trigger_type === 'maxConsecWorkingDays') {
                $daysBefore = max($daysBefore, (int) ceil((float) $rule->individual_number_value) + 1);
            }

            if (!$this->ruleCheckFactory->has($rule->trigger_type)) {
                continue;
            }
            $check = $this->ruleCheckFactory->create($rule->trigger_type);
            if (!$check instanceof AbstractRuleCheck) {
                continue;
            }

            $range = $check->getContextRange($rule, $startDate, $endDate);
            if ($range === null) {
                continue;
            }
            [$from, $to] = $range;
            $from = $from->copy()->startOfDay();
            $to = $to->copy()->startOfDay();
            if ($from->lt($start)) {
                $daysBefore = max($daysBefore, $from->diffInDays($start) + 1);
            }
            if ($to->gt($end)) {
                $daysAfter = max($daysAfter, $end->diffInDays($to) + 1);
            }
        }

        return [
            min($daysBefore, self::MAX_CONTEXT_MARGIN_DAYS),
            min($daysAfter, self::MAX_CONTEXT_MARGIN_DAYS),
        ];
    }

    /**
     * Automatische Auflösung: löscht Verstöße der Person, die
     *  (a) status = active,
     *  (b) is_manual = false,
     *  (c) kein Folge-Verstoß sind (parent_violation_id null — "Frist abgelaufen" bleibt bestehen),
     *  (d) noch keine Ersatzfreitage haben (sonst würden Buchungen verwaisen),
     *  (e) im vom jeweiligen Check abgedeckten Fenster liegen und
     *  (f) in diesem Lauf nicht erzeugt/bestätigt wurden ($keptViolationIds).
     * Verstöße zu Regeln, die der Person nicht mehr zugeordnet sind (oder ohne Vertrag), werden im
     * gesamten Zeitraum gelöscht. Bearbeitete (resolved) und ignorierte Verstöße bleiben unberührt.
     * Verstöße deaktivierter Regeln bleiben ebenfalls stehen: Die Regel wird nicht ausgewertet, also
     * kann der Lauf nicht beurteilen, ob sie noch gelten (siehe setRuleActive()).
     * Manuelle Verstöße (auch ohne Regel) werden nie angefasst.
     *
     * Eine Abfrage über die Vereinigung aller Fenster, Zuordnung je Regel im Speicher.
     *
     * @param array<int, int> $keptViolationIds
     * @param array<int, array{0: Carbon, 1: Carbon}|null> $coveredRangeByRule
     */
    private function removeStaleViolations(
        User $user,
        Carbon $startDate,
        Carbon $endDate,
        array $keptViolationIds,
        array $coveredRangeByRule
    ): void {
        $overallFrom = $startDate->copy()->startOfDay();
        $overallTo = $endDate->copy()->startOfDay();
        foreach ($coveredRangeByRule as $range) {
            if ($range === null) {
                continue;
            }
            $overallFrom = $overallFrom->min($range[0]);
            $overallTo = $overallTo->max($range[1]);
        }

        $candidates = ShiftRuleViolation::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('is_manual', false)
            ->whereNotNull('shift_rule_id')
            ->whereNotIn('shift_rule_id', ShiftRule::query()->where('is_active', false)->select('id'))
            ->whereNull('parent_violation_id')
            ->whereDoesntHave('compensationDayOffs')
            ->when($keptViolationIds !== [], fn ($q) => $q->whereNotIn('id', $keptViolationIds))
            ->whereBetween('violation_date', [$overallFrom->toDateString(), $overallTo->toDateString()])
            ->get();

        $runFrom = $startDate->toDateString();
        $runTo = $endDate->toDateString();

        foreach ($candidates as $violation) {
            $dateKey = $violation->violation_date->toDateString();

            if (array_key_exists($violation->shift_rule_id, $coveredRangeByRule)) {
                // Regel wurde geprüft: nur im abgedeckten Fenster aufräumen.
                $range = $coveredRangeByRule[$violation->shift_rule_id];
                if ($range === null) {
                    continue;
                }
                if ($dateKey >= $range[0]->toDateString() && $dateKey <= $range[1]->toDateString()) {
                    $violation->delete();
                }
                continue;
            }

            // Regel ist der Person nicht (mehr) zugeordnet: im gesamten Zeitraum aufräumen.
            if ($dateKey >= $runFrom && $dateKey <= $runTo) {
                $violation->delete();
            }
        }
    }

    /**
     * Aktive Regeln des am Stichtag (Default heute) gültigen Vertrags der Person (leer ohne Vertrag) —
     * dieselbe Menge, die validateRulesForUser() für diesen Tag anwendet.
     *
     * @return Collection<int, ShiftRule>
     */
    public function getActiveRulesForUser(User $user, ?Carbon $date = null): Collection
    {
        $activeContract = $user->activeWorkContract($date);

        return $activeContract ? $this->getRulesForContract($activeContract) : collect();
    }

    /**
     * Innerhalb von validateShiftRulesForDateRange() je Vertrag nur einmal abgefragt (Cache nur für die
     * Dauer des Laufs, damit Regeländerungen beim nächsten Lauf greifen).
     */
    private function getRulesForContract(UserContract $contract): Collection
    {
        if ($this->rulesByContractCache !== null && array_key_exists($contract->id, $this->rulesByContractCache)) {
            return $this->rulesByContractCache[$contract->id];
        }

        $rules = ShiftRule::whereHas('contracts', function ($query) use ($contract): void {
            $query->where('contract_id', $contract->id);
        })->where('is_active', true)->get();

        if ($this->rulesByContractCache !== null) {
            $this->rulesByContractCache[$contract->id] = $rules;
        }

        return $rules;
    }

    public function getActiveRuleByTriggerTypeForUser(User $user, string $triggerType, ?Carbon $date = null): ?ShiftRule
    {
        $activeContract = $user->activeWorkContract($date);
        if (!$activeContract) {
            return null;
        }

        return $this->getRulesForContract($activeContract)
            ->firstWhere('trigger_type', $triggerType);
    }

    public function validateShiftRulesForDateRange(Carbon $startDate, Carbon $endDate): Collection
    {
        $violations = collect();

        // Personen mit Vertrag werden geprüft; Personen ohne Vertrag, die noch aktive automatische
        // Verstöße im Zeitraum haben, laufen ebenfalls durch, damit diese aufgeräumt werden.
        $usersWithStaleCandidates = ShiftRuleViolation::query()
            ->where('status', 'active')
            ->where('is_manual', false)
            ->whereNull('parent_violation_id')
            ->whereBetween('violation_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->select('user_id');

        $users = User::query()
            ->where(function ($query) use ($usersWithStaleCandidates): void {
                // Alle Personen mit irgendeinem Vertragszeitraum (auch künftig beginnende),
                // die Prüfung je Tag löst den dann gültigen Vertrag auf.
                $query->whereHas('contractAssigns')
                    ->orWhereIn('id', $usersWithStaleCandidates);
            })
            // Vertragshistorie einmal für alle Personen: die Auflösung je Tag läuft danach im Speicher
            ->with('contractAssigns.userContract')
            ->get();

        $this->rulesByContractCache = [];
        try {
            foreach ($users as $user) {
                // Ein fehlerhafter Datensatz darf die Prüfung der übrigen Personen nicht abbrechen
                try {
                    $userViolations = $this->validateRulesForUser($user, $startDate, $endDate);
                    $violations = $violations->concat($userViolations);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        } finally {
            $this->rulesByContractCache = null;
        }

        return $violations;
    }

    public function getCompensationDataForUser(User $user): array
    {
        return [
            'openCompensations' => $this->compensationDayOffRepository
                ->getOpenForUser($user->id),
            'grantedCompensations' => $this->compensationDayOffRepository
                ->getGrantedForUser($user->id),
            'unprocessedViolations' => $this->shiftRuleViolationRepository
                ->getUnprocessedViolationsForUser($user->id),
            // Zuweisung vor Vorlage (0 auf der Zuweisung = nicht gesetzt), siehe ContractSettingsResolver
            'compensationPeriod' => $this->contractSettings->compensationPeriod($user),
        ];
    }

    public function getAvailableRuleTypes(): array
    {
        return [
            'maxWorkingHoursOnDay',
            'maxConsecWorkingDays',
            'weeklyMaxHours',
            'restTimeBeforeWorkday',
            'restTimeBeforeHoliday',
            'restTimeBetweenShiftGroups',
            'halfDayOffConflict',
            'halfDayOffOnSpecialDay',
            'minDaysBeforeCommit',
            'workOnSunday',
            'workOnHoliday',
            'overtimeDeadline',
            'minFreeSundaysPerSeasonHalf',
            'minFreeSundaysPerYear',
            'averageWeeklyHours',
            'nightWorkMaxHours',
            'minFreeDaysPerWeek',
            'weeklyPlanCommitDeadline',
            'halfDayOffMaxHours',
            'restTimeBetweenShiftsOnDay',
            'freeDayAfterWorkOnDate',
            'freeDayAnnouncementLeadTime',
        ];
    }

    /**
     * Regeltypen mit Ausgleichszeitraum in Wochen (shift_rules.period_weeks, Pflicht beim Anlegen).
     *
     * @return array<int, string>
     */
    public static function ruleTypesWithPeriodWeeks(): array
    {
        return ['averageWeeklyHours'];
    }

    /**
     * Regeltypen ohne Zahlenwert (individual_number_value wird ignoriert und mit 0 gespeichert).
     *
     * @return array<int, string>
     */
    public static function ruleTypesWithoutValue(): array
    {
        return [
            'halfDayOffOnSpecialDay',
            'workOnSunday',
            'workOnHoliday',
            'weeklyPlanCommitDeadline',
            'freeDayAfterWorkOnDate',
        ];
    }

    /**
     * Regeltypen mit OPTIONALEM Zahlenwert: leer/0 = Zielwert aus dem Vertrag (freie Sonntage je
     * Spielzeithälfte aus free_sundays_sat_mon_per_half, freie Tage je Woche aus free_full_days_per_week)
     * bzw. gesetzlicher Standard (freie Sonntage je Jahr: 15).
     *
     * @return array<int, string>
     */
    public static function ruleTypesWithOptionalValue(): array
    {
        return ['minFreeSundaysPerSeasonHalf', 'minFreeSundaysPerYear', 'minFreeDaysPerWeek'];
    }

    public function mapViolationsToArray(Collection $violations): Collection
    {
        return $violations->map(fn ($violation) => $this->mapViolationToArray($violation))->values();
    }

    /**
     * Frontend-Shape eines einzelnen Verstoßes (Liste, Prüfansicht, Export-Vorschau).
     *
     * @return array<string, mixed>
     */
    public function mapViolationToArray(ShiftRuleViolation $violation): array
    {
        return [
            'id' => $violation->id,
            // Schicht-Kontext (Datum, Zeit, Raum) für Liste und Export
            'shift' => $violation->shift ? [
                'id' => $violation->shift->id,
                'start_date' => $violation->shift->start_date?->format('Y-m-d'),
                'end_date' => $violation->shift->end_date?->format('Y-m-d'),
                'start' => $violation->shift->start,
                'end' => $violation->shift->end,
                'room' => $violation->shift->room?->name,
                'craft' => $violation->shift->craft?->abbreviation ?? $violation->shift->craft?->name,
            ] : null,
            'user_crafts' => $violation->user?->relationLoaded('assignedCrafts')
                ? $violation->user->assignedCrafts->pluck('name')->values()->all()
                : [],
            'rule_name' => $violation->shiftRule?->name,
            // Regel ausgeschaltet: Der Verstoß bleibt offen, wird aber nicht mehr neu geprüft
            'rule_inactive' => $violation->shiftRule !== null && !$violation->shiftRule->is_active,
            // Manuelle Verstöße ohne Regel tragen einen eigenen Titel
            'title' => $violation->title,
            'display_name' => $violation->getDisplayName(),
            'user_name' => $violation->user->first_name . ' ' . $violation->user->last_name,
            'violation_date' => $violation->violation_date,
            'message' => $violation->getViolationMessage(),
            'severity' => $violation->severity,
            'warning_color' => $violation->getWarningColor(),
            'violation_data' => $violation->violation_data ?? null,
            'status' => $violation->status ?? null,
            'is_manual' => $violation->is_manual ?? false,
            'reason' => $violation->reason,
            'compensation_days' => $violation->compensation_days,
            'compensation_deadline' => $violation->compensation_deadline,
            'compensation_reason' => $violation->compensation_reason,
            'ignore_reason' => $violation->ignore_reason,
            'resolved_at' => $violation->resolved_at?->toIso8601String(),
            'updated_at' => $violation->updated_at?->toIso8601String(),
            'resolved_by_user' => $violation->resolvedByUser ? [
                'first_name' => $violation->resolvedByUser->first_name,
                'last_name' => $violation->resolvedByUser->last_name,
            ] : null,
            'shift_rule' => $violation->shiftRule ? [
                'name' => $violation->shiftRule->name,
                'trigger_type' => $violation->shiftRule->trigger_type,
                'config' => $violation->shiftRule->config,
                'description' => $violation->shiftRule->description,
                'warning_color' => $violation->shiftRule->warning_color,
                'default_compensation_days' => $violation->shiftRule->default_compensation_days,
                'default_compensation_deadline_days' => $violation->shiftRule->default_compensation_deadline_days,
            ] : null,
            'created_by_user' => $violation->createdByUser ? [
                'first_name' => $violation->createdByUser->first_name,
                'last_name' => $violation->createdByUser->last_name,
            ] : null,
        ];
    }
}
