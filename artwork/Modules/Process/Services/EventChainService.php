<?php

namespace Artwork\Modules\Process\Services;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Process\Actions\OfferFollowUpEventAction as FollowUp;
use Artwork\Modules\Process\Support\ReferenceEvent;
use Artwork\Modules\Process\Triggers\EventCreatedTrigger;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Terminketten: findet die Regeln, die zu einem neuen Termin passen, und berechnet die vorbelegten
 * Folgetermine. Angelegt wird hier nichts; Terminfenster, Massen-Termine und "Regel testen" nutzen
 * dieselbe Berechnung.
 */
class EventChainService
{
    /** Attribute eines Termins ohne Terminkette, z. B. für Kopien */
    public const UNTAGGED = [
        'process_rule_id' => null,
        'process_rule_name' => null,
        'process_chain_id' => null,
        'process_chain_position' => null,
    ];

    private const FALLBACK_MINUTES = 60;

    private const CHAIN_EVENTS_LIMIT = 60;

    public function __construct(
        private readonly ProcessRuleService $processRuleService,
        private readonly GeneralSettings $generalSettings,
    ) {
    }

    /**
     * Gibt es überhaupt aktive Terminketten? Ohne sie fragt das Terminfenster gar nicht erst nach.
     */
    public function hasActiveChains(): bool
    {
        foreach ($this->processRuleService->activeRules(EventCreatedTrigger::KEY) as $rule) {
            if ($this->followUpActions($rule) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Terminketten, die für einen Termin mit diesem Termintyp und Raum angeboten werden.
     *
     * @return array<int, array{id: int, name: string, steps: int, reference: string}>
     */
    public function chainsFor(?int $eventTypeId, ?int $roomId): array
    {
        $rules = $this->processRuleService->matchingRules(EventCreatedTrigger::KEY, [
            'event_type_id' => $eventTypeId,
            'room_id' => $roomId,
        ]);

        $chains = [];
        foreach ($rules as $rule) {
            $steps = $this->followUpActions($rule);
            if ($steps === []) {
                continue;
            }
            $chains[] = [
                'id' => $rule['id'],
                'name' => $rule['name'],
                'steps' => count($steps),
                'reference' => $this->referenceMode($rule),
            ];
        }

        return $chains;
    }

    /**
     * Vorbelegung eines Folgetermins.
     *
     * @param array<string, mixed> $rule Regel als Array (ProcessRuleService::toArray)
     * @param int $step ab 1
     * @param ReferenceEvent|null $previous zuvor bestätigter Termin der Kette; null beim ersten Folgetermin
     * @return array<string, mixed>|null null, wenn es den Schritt nicht gibt
     */
    public function step(array $rule, int $step, ReferenceEvent $trigger, ?ReferenceEvent $previous = null): ?array
    {
        $actions = $this->followUpActions($rule);
        $params = $actions[$step - 1] ?? null;
        if ($params === null) {
            return null;
        }

        $usesPrevious = $this->referenceMode($rule) === FollowUp::REFERENCE_PREVIOUS && $step > 1 && $previous;
        $reference = $usesPrevious ? $previous : $trigger;
        $times = $this->times($params, $reference);

        return [
            'rule_id' => $rule['id'] ?? null,
            'rule_name' => $rule['name'] ?? null,
            'step' => $step,
            'steps_total' => count($actions),
            'label' => $params['label'] ?? null,
            'eventTypeId' => $this->pick($params, 'event_type_mode', 'event_type_id', $reference->eventTypeId),
            'eventStatusId' => $this->pick($params, 'status_mode', 'event_status_id', $reference->eventStatusId),
            'roomId' => $this->pick($params, 'room_mode', 'room_id', $reference->roomId),
            'eventName' => $this->eventName($params, $reference, $trigger),
            'project' => !empty($params['copy_project']) && $reference->projectId
                ? ['id' => $reference->projectId, 'name' => $reference->projectName]
                : null,
            'description' => !empty($params['copy_description']) ? $reference->description : null,
            'eventPropertyIds' => !empty($params['copy_properties']) ? $reference->propertyIds : [],
            'isPlanning' => $trigger->isPlanning,
            'allDay' => $times['all_day'],
            'start' => $times['start']->copy()->utc()->toIso8601String(),
            'end' => $times['end']->copy()->utc()->toIso8601String(),
            'start_local' => $times['start']->format('Y-m-d H:i'),
            'end_local' => $times['end']->format('Y-m-d H:i'),
            'reference' => ['kind' => $usesPrevious ? FollowUp::REFERENCE_PREVIOUS : FollowUp::REFERENCE_TRIGGER]
                + $reference->summary(),
            'derivation' => $times['derivation'],
        ];
    }

    /**
     * Ganze Kette auf einmal, gerechnet mit den Vorgabewerten (Massen-Termine, "Regel testen"). Bei Bezug
     * "vorheriger Termin" rechnet jeder Schritt ab dem berechneten Vorgänger, übersprungene Schritte zählen
     * dabei nicht. Mit Ketten-Kennung gelten Schritte, die es in der Kette schon gibt, als vorhanden.
     *
     * @param array<string, mixed> $rule
     * @param array<int, int> $skip Schritte (ab 1), die nicht angelegt werden
     * @return array<int, array<string, mixed>>
     */
    public function preview(
        array $rule,
        ReferenceEvent $trigger,
        bool $withChecks = true,
        array $skip = [],
        ?string $chainId = null
    ): array {
        $existing = $chainId === null ? [] : $this->existingFollowUps($chainId, (int) ($rule['id'] ?? 0));
        $steps = [];
        $previous = null;
        $typeNames = [];
        $total = count($this->followUpActions($rule));

        for ($number = 1; $number <= $total; $number++) {
            $draft = $this->step($rule, $number, $trigger, $previous);
            if ($draft === null) {
                break;
            }
            if ($draft['eventTypeId'] && !array_key_exists($draft['eventTypeId'], $typeNames)) {
                $typeNames[$draft['eventTypeId']] = EventType::query()->whereKey($draft['eventTypeId'])->value('name');
            }
            $draft['event_type_name'] = $typeNames[$draft['eventTypeId']] ?? null;
            if ($withChecks) {
                $draft += $this->checks($draft);
            }
            if (isset($existing[$number])) {
                // Den Folgetermin gibt es in der Kette schon: gezeigt wird er so, wie er gespeichert ist
                $draft['already_exists'] = true;
                $draft['existing'] = [
                    'id' => $existing[$number]->getKey(),
                    'start_local' => Carbon::parse($existing[$number]->getAttribute('start_time'))->format('Y-m-d H:i'),
                    'end_local' => Carbon::parse($existing[$number]->getAttribute('end_time'))->format('Y-m-d H:i'),
                    'all_day' => (bool) $existing[$number]->getAttribute('allDay'),
                    'room_id' => $existing[$number]->getAttribute('room_id'),
                ];
            }
            $draft['skipped'] = in_array($number, $skip, true);
            $steps[] = $draft;
            if ($draft['skipped']) {
                // Ein übersprungener Folgetermin wird nicht angelegt und ist kein "vorheriger Termin"; gibt es
                // ihn in der Kette schon, zählt der vorhandene Termin
                if (isset($existing[$number])) {
                    $previous = ReferenceEvent::fromEvent($existing[$number]);
                }
                continue;
            }

            $previous = new ReferenceEvent(
                start: Carbon::parse($draft['start_local'], config('app.timezone')),
                end: Carbon::parse($draft['end_local'], config('app.timezone')),
                allDay: $draft['allDay'],
                eventTypeId: $draft['eventTypeId'],
                eventStatusId: $draft['eventStatusId'],
                roomId: $draft['roomId'],
                projectId: $draft['project']['id'] ?? null,
                projectName: $draft['project']['name'] ?? null,
                eventName: $draft['eventName'],
                description: $draft['description'],
                propertyIds: $draft['eventPropertyIds'],
                isPlanning: $draft['isPlanning'],
                eventTypeName: $draft['event_type_name'],
            );
        }

        return $steps;
    }

    /**
     * Kennzeichnet einen Termin als Teil einer Terminkette. Der Regelname wird mitgespeichert, damit der
     * Hinweis im Terminfenster auch nach dem Umbenennen oder Löschen der Regel stimmt.
     */
    public function tag(Event $event, int $ruleId, string $chainId, int $position): void
    {
        $rule = $this->processRuleService->activeRule(EventCreatedTrigger::KEY, $ruleId);
        if ($rule === null) {
            return;
        }

        $event->forceFill([
            'process_rule_id' => $rule['id'],
            'process_rule_name' => $rule['name'],
            'process_chain_id' => $chainId,
            'process_chain_position' => $position,
        ])->saveQuietly();
    }

    /**
     * Folgetermine, die es in einer Kette schon gibt (ohne Papierkorb), je Position der zuerst angelegte.
     *
     * @return array<int, Event>
     */
    public function existingFollowUps(string $chainId, int $ruleId): array
    {
        // Nur Folgetermine derselben Regel: ein Ausgangstermin kann Ketten aus mehreren Regeln tragen
        return Event::query()
            ->where('process_chain_id', $chainId)
            ->where('process_rule_id', $ruleId)
            ->where('process_chain_position', '>', 0)
            ->orderByDesc('id')
            ->limit(self::CHAIN_EVENTS_LIMIT)
            ->get()
            ->keyBy(static fn (Event $event): int => (int) $event->getAttribute('process_chain_position'))
            ->all();
    }

    /**
     * Vorschau für "Kette mitverschieben": die anderen Termine der Kette um denselben Abstand versetzt, mit
     * Raumkonflikten am neuen Platz. Verschoben wird hier nichts.
     *
     * @return array<int, array<string, mixed>>
     */
    public function shiftPreview(Event $event, int $deltaMinutes): array
    {
        $others = $this->otherChainEvents($event)
            ->filter(fn (Event $entry): bool => $this->movesBy($entry, $deltaMinutes))
            ->values();
        $movedIds = $others->modelKeys();
        $position = (int) $event->getAttribute('process_chain_position');

        return $others->map(function (Event $entry) use ($event, $deltaMinutes, $movedIds, $position): array {
            $allDay = (bool) $entry->getAttribute('allDay');
            $start = $this->shifted($entry->getAttribute('start_time'), $deltaMinutes, $allDay);
            $end = $this->shifted($entry->getAttribute('end_time'), $deltaMinutes, $allDay);
            $conflicts = $entry->getAttribute('room_id') === null ? 0 : Event::query()
                ->where('room_id', $entry->getAttribute('room_id'))
                ->where('start_time', '<', $end)
                ->where('end_time', '>', $start)
                ->whereKeyNot([...$movedIds, $event->getKey()])
                ->count();

            return [
                ...$this->describeChainMember($entry),
                // Vorauswahl im Fenster: Termine, die in der Kette nach dem verschobenen kommen
                'later' => (int) $entry->getAttribute('process_chain_position') > $position,
                'new_start_local' => $start->format('Y-m-d H:i'),
                'new_end_local' => $end->format('Y-m-d H:i'),
                'conflicts' => $conflicts,
                'can_update' => auth()->user()?->can('update', $entry) ?? false,
            ];
        })->values()->all();
    }

    /**
     * Ein Termin der Kette für das Fenster "Kette mitverschieben": Bezeichnung des Folgetermins aus der Regel
     * (sofern vergeben), Termindaten und ob es der Ausgangstermin ist.
     *
     * @return array<string, mixed>
     */
    public function describeChainMember(Event $event): array
    {
        $event->loadMissing(['event_type:id,name', 'room:id,name']);
        $position = (int) $event->getAttribute('process_chain_position');

        return [
            'id' => $event->getKey(),
            'position' => $position,
            'is_initial' => $position === 0,
            'label' => $this->followUpLabel($event->getAttribute('process_rule_id'), $position),
            'event_name' => $event->getAttribute('eventName'),
            'event_type_name' => $event->getRelation('event_type')?->getAttribute('name'),
            'room_name' => $event->getRelation('room')?->getAttribute('name'),
            'all_day' => (bool) $event->getAttribute('allDay'),
            'start_local' => Carbon::parse($event->getAttribute('start_time'))->format('Y-m-d H:i'),
            'end_local' => Carbon::parse($event->getAttribute('end_time'))->format('Y-m-d H:i'),
        ];
    }

    /**
     * Bezeichnung eines Folgetermins laut Regel, z. B. "Aufbau". Null beim Ausgangstermin, ohne vergebene
     * Bezeichnung oder wenn es die Regel nicht mehr gibt.
     */
    private function followUpLabel(mixed $ruleId, int $position): ?string
    {
        if ($ruleId === null || $position < 1) {
            return null;
        }
        $rule = $this->processRuleService->activeRule(EventCreatedTrigger::KEY, (int) $ruleId);
        $label = $rule === null ? null : ($this->followUpActions($rule)[$position - 1]['label'] ?? null);

        return is_string($label) && trim($label) !== '' ? trim($label) : null;
    }

    /**
     * Zeitpunkt um einen Abstand versetzt: ganze Tage nach Uhrzeit (auch über die Zeitumstellung), der Rest
     * in Minuten. Ganztägige Termine wandern nur um ganze Tage, sie bleiben ganztägig.
     */
    public function shifted(mixed $time, int $deltaMinutes, bool $allDay = false): Carbon
    {
        $shifted = Carbon::parse($time)->addDays(intdiv($deltaMinutes, 1440));

        return $allDay ? $shifted : $shifted->addMinutes($deltaMinutes % 1440);
    }

    /**
     * Ändert der Abstand diesen Termin überhaupt? Ein ganztägiger Termin bleibt bei weniger als einem Tag
     * stehen und wird beim Mitverschieben nicht angeboten.
     */
    public function movesBy(Event $event, int $deltaMinutes): bool
    {
        return !$event->getAttribute('allDay') || intdiv($deltaMinutes, 1440) !== 0;
    }

    /**
     * Die anderen Termine derselben Kette (ohne Papierkorb), in Kettenreihenfolge. Ein Ausgangstermin kann
     * Ketten aus mehreren Regeln tragen: zu einem Folgetermin gehören der Ausgangstermin und die Folgetermine
     * seiner eigenen Regel, zum Ausgangstermin alle Folgetermine.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Event>
     */
    public function otherChainEvents(Event $event): \Illuminate\Database\Eloquent\Collection
    {
        $chainId = $event->getAttribute('process_chain_id');
        if ($chainId === null) {
            return Event::query()->whereRaw('1 = 0')->get();
        }

        $position = (int) $event->getAttribute('process_chain_position');

        return Event::query()
            ->where('process_chain_id', $chainId)
            ->when(
                $position > 0,
                static fn (Builder $query): Builder => $query->where(
                    static fn (Builder $inner): Builder => $inner
                        ->where('process_chain_position', 0)
                        ->orWhere('process_rule_id', $event->getAttribute('process_rule_id'))
                )
            )
            ->whereKeyNot($event->getKey())
            ->with(['event_type:id,name', 'room:id,name'])
            ->orderBy('process_chain_position')
            ->orderBy('start_time')
            ->limit(self::CHAIN_EVENTS_LIMIT)
            ->get()
            ->filter(fn (Event $entry): bool => auth()->user()?->can('view', $entry) ?? false)
            ->values();
    }

    /**
     * Terminketten darf nutzen, wer Termine anlegen darf: allgemein oder in einem der betroffenen Räume
     * (Raumadmin, anfrageberechtigt).
     *
     * @param array<int, mixed> $roomIds
     */
    public function userMayUseChains(?User $user, array $roomIds): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user->can('create', Event::class)) {
            return true;
        }
        $roomIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => is_scalar($id) ? (int) $id : 0, $roomIds)
        )));
        foreach (Room::query()->whereKey($roomIds)->get() as $room) {
            if ($user->can('create', [Event::class, $room])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Alle Termine derselben Terminkette für die Übersicht im Terminfenster, Ausgangstermin zuerst. Termine
     * im Papierkorb fehlen. Geplante Termine sieht nur, wer sie auch sonst sehen darf.
     *
     * @return array<int, array<string, mixed>>
     */
    public function chainEvents(Event $event): array
    {
        $chainId = $event->getAttribute('process_chain_id');
        if ($chainId === null) {
            return [];
        }

        return Event::query()
            ->where('process_chain_id', $chainId)
            ->with(['event_type:id,name', 'room:id,name'])
            ->orderBy('process_chain_position')
            ->orderBy('start_time')
            ->limit(self::CHAIN_EVENTS_LIMIT)
            ->get()
            ->filter(fn (Event $entry): bool => $entry->is($event) || (auth()->user()?->can('view', $entry) ?? false))
            ->map(fn (Event $entry): array => [
                'id' => $entry->getKey(),
                'position' => (int) $entry->getAttribute('process_chain_position'),
                'current' => $entry->is($event),
                'room_id' => $entry->getAttribute('room_id'),
                'can_delete' => auth()->user()?->can('delete', $entry) ?? false,
                'event_name' => $entry->getAttribute('eventName'),
                'event_type_name' => $entry->getRelation('event_type')?->getAttribute('name'),
                'room_name' => $entry->getRelation('room')?->getAttribute('name'),
                'all_day' => (bool) $entry->getAttribute('allDay'),
                'start_local' => Carbon::parse($entry->getAttribute('start_time'))->format('Y-m-d H:i'),
                'end_local' => Carbon::parse($entry->getAttribute('end_time'))->format('Y-m-d H:i'),
            ])
            ->values()
            ->all();
    }

    /**
     * @param array<string, mixed> $rule
     * @return array<int, array<string, mixed>> Parameter der Folgetermin-Aktionen in Reihenfolge
     */
    private function followUpActions(array $rule): array
    {
        $steps = [];
        foreach ($rule['actions'] ?? [] as $action) {
            if (($action['type'] ?? null) === FollowUp::KEY) {
                $steps[] = $action['params'] ?? [];
            }
        }

        return $steps;
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function referenceMode(array $rule): string
    {
        return ($rule['options']['reference'] ?? null) === FollowUp::REFERENCE_PREVIOUS
            ? FollowUp::REFERENCE_PREVIOUS
            : FollowUp::REFERENCE_TRIGGER;
    }

    /**
     * Terminname des Folgetermins: eigener Name mit {name} für den Namen des Ausgangstermins, sonst der
     * übernommene Name des Bezugstermins.
     *
     * @param array<string, mixed> $params
     */
    private function eventName(array $params, ReferenceEvent $reference, ReferenceEvent $trigger): ?string
    {
        $pattern = trim((string) ($params['name_pattern'] ?? ''));
        if ($pattern !== '') {
            $name = trim(str_replace('{name}', (string) $trigger->eventName, $pattern), " \t:-");

            return $name === '' ? null : mb_substr($name, 0, 255);
        }

        return !empty($params['copy_name']) ? $reference->eventName : null;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function pick(array $params, string $modeKey, string $idKey, ?int $same): ?int
    {
        return match ($params[$modeKey] ?? FollowUp::MODE_NONE) {
            FollowUp::MODE_SAME => $same,
            FollowUp::MODE_SPECIFIC => isset($params[$idKey]) ? (int) $params[$idKey] : null,
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $params
     * @return array{start: Carbon, end: Carbon, all_day: bool, derivation: array<string, mixed>}
     */
    private function times(array $params, ReferenceEvent $reference): array
    {
        $days = (int) ($params['day_offset'] ?? 0);
        $refStart = $reference->start->copy()->addDays($days);
        $refEnd = $reference->end->copy()->addDays($days);
        // Ganztägiger Bezugstermin endet rechnerisch um Mitternacht, nicht um 23:59: "direkt danach" beginnt
        // am Folgetag um 00:00
        $offsetEnd = $reference->allDay ? $refEnd->copy()->startOfDay()->addDay() : $refEnd;
        $mode = $params['time_mode'] ?? FollowUp::MODE_NONE;
        $derivation = ['day_offset' => $days, 'time_mode' => $mode, 'adjusted' => false];

        if ($mode === FollowUp::TIME_ALL_DAY) {
            return [
                'start' => $refStart->copy()->startOfDay(),
                'end' => ($reference->allDay ? $refEnd : $refStart)->copy()->setTime(23, 59),
                'all_day' => true,
                'derivation' => $derivation,
            ];
        }

        if ($mode !== FollowUp::TIME_TIMES) {
            // Keine Vorgabe: Standard des Terminfensters (Beginn und Dauer aus den Termin-Einstellungen)
            [$hour, $minute] = array_map('intval', explode(':', $this->generalSettings->event_start_time ?: '09:00'));
            $start = $refStart->copy()->setTime($hour, $minute);
            $length = (int) ($this->generalSettings->event_time_length_minutes ?: self::FALLBACK_MINUTES);

            return [
                'start' => $start,
                'end' => $start->copy()->addMinutes(max(1, $length)),
                'all_day' => false,
                'derivation' => $derivation,
            ];
        }

        $startMode = $params['start_mode'] ?? FollowUp::AT_OFFSET_END;
        $start = match ($startMode) {
            FollowUp::AT_FIXED => $this->atTime($refStart, (string) $params['start_time']),
            FollowUp::AT_OFFSET_START => $refStart->copy()->addMinutes((int) ($params['start_offset'] ?? 0)),
            default => $offsetEnd->copy()->addMinutes((int) ($params['start_offset'] ?? 0)),
        };
        $derivation['start'] = ['mode' => $startMode, 'minutes' => (int) ($params['start_offset'] ?? 0)];

        $endMode = $params['end_mode'] ?? FollowUp::AT_DURATION;
        $end = match ($endMode) {
            FollowUp::AT_FIXED => $this->atTime($start, (string) $params['end_time']),
            FollowUp::AT_OFFSET_START => $refStart->copy()->addMinutes((int) ($params['end_offset'] ?? 0)),
            FollowUp::AT_OFFSET_END => $offsetEnd->copy()->addMinutes((int) ($params['end_offset'] ?? 0)),
            default => $start->copy()->addMinutes(max(1, (int) ($params['duration'] ?? self::FALLBACK_MINUTES))),
        };
        $derivation['end'] = [
            'mode' => $endMode,
            'minutes' => (int) ($endMode === FollowUp::AT_DURATION
                ? ($params['duration'] ?? self::FALLBACK_MINUTES)
                : ($params['end_offset'] ?? 0)),
        ];

        if ($endMode === FollowUp::AT_FIXED && $end->lessThanOrEqualTo($start)) {
            // Feste Endzeit vor dem Beginn: Ende am Folgetag (z. B. 22:00 bis 01:00)
            $end->addDay();
        }
        if ($end->lessThanOrEqualTo($start)) {
            // Abstände ergeben ein Ende vor dem Beginn: auf eine Stunde setzen und im Fenster darauf hinweisen
            $end = $start->copy()->addMinutes(self::FALLBACK_MINUTES);
            $derivation['adjusted'] = true;
        }

        return ['start' => $start, 'end' => $end, 'all_day' => false, 'derivation' => $derivation];
    }

    private function atTime(Carbon $day, string $time): Carbon
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $day->copy()->setTime($hour, $minute);
    }

    /**
     * Raumkonflikte und bereits vorhandene Termine für die Vorschau.
     *
     * @param array<string, mixed> $draft
     * @return array{conflicts: int, already_exists: bool}
     */
    private function checks(array $draft): array
    {
        if (!$draft['roomId']) {
            return ['conflicts' => 0, 'already_exists' => false];
        }

        $overlapping = Event::query()
            ->where('room_id', $draft['roomId'])
            ->where('start_time', '<', $draft['end_local'])
            ->where('end_time', '>', $draft['start_local']);

        $existing = (clone $overlapping)
            ->where('event_type_id', $draft['eventTypeId'])
            ->where('start_time', $draft['start_local'])
            // Ganztägige Termine enden je nach Weg um 23:59:00 oder 23:59:59
            ->whereBetween('end_time', [$draft['end_local'] . ':00', $draft['end_local'] . ':59'])
            ->when(
                $draft['project']['id'] ?? null,
                fn ($query, $projectId) => $query->where('project_id', $projectId)
            )
            ->exists();

        return ['conflicts' => $overlapping->count(), 'already_exists' => $existing];
    }
}
