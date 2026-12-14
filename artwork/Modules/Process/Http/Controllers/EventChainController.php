<?php

namespace Artwork\Modules\Process\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Event\Http\Resources\CalendarEventResource;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Process\Http\Requests\EventChainPreviewRequest;
use Artwork\Modules\Process\Http\Requests\EventChainStepRequest;
use Artwork\Modules\Process\Services\EventChainService;
use Artwork\Modules\Process\Services\ProcessRuleService;
use Artwork\Modules\Process\Support\ReferenceEvent;
use Artwork\Modules\Process\Triggers\EventCreatedTrigger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Terminketten im Terminfenster und in den Massen-Terminen. Die Endpunkte legen keine Termine an: sie
 * liefern nur, was angeboten wird und wie ein Folgetermin vorbelegt ist.
 */
class EventChainController extends Controller
{
    public function __construct(
        private readonly EventChainService $eventChainService,
        private readonly ProcessRuleService $processRuleService,
    ) {
    }

    /**
     * Welche Terminketten passen zu Termintyp und Raum? Nimmt mehrere Anfragen auf einmal (Massen-Termine).
     */
    public function match(Request $request): JsonResponse
    {
        $items = $request->input('items');
        $this->authorizeChainUse(
            $request,
            is_array($items) ? array_column(array_filter($items, 'is_array'), 'room_id') : []
        );
        $validated = $request->validate([
            'items' => ['required', 'array', 'max:500'],
            'items.*.key' => ['required', 'string', 'max:100'],
            'items.*.event_type_id' => ['nullable', 'integer'],
            'items.*.room_id' => ['nullable', 'integer'],
        ]);

        $chains = [];
        foreach ($validated['items'] as $item) {
            $chains[$item['key']] = $this->eventChainService->chainsFor(
                isset($item['event_type_id']) ? (int) $item['event_type_id'] : null,
                isset($item['room_id']) ? (int) $item['room_id'] : null,
            );
        }

        return response()->json(['chains' => $chains]);
    }

    /**
     * Vorbelegung eines Folgetermins im Terminfenster. Bezug sind gespeicherte Termine: der Ausgangstermin
     * und, je nach Regel, der zuvor bestätigte Folgetermin.
     */
    public function step(EventChainStepRequest $request): JsonResponse
    {
        $rule = $this->rule((int) $request->integer('rule_id'));
        $trigger = Event::query()->findOrFail($request->integer('trigger_event_id'));
        $this->authorize('view', $trigger);
        $previous = null;
        if ($request->filled('previous_event_id')) {
            $previous = Event::query()->findOrFail($request->integer('previous_event_id'));
            $this->authorize('view', $previous);
        }

        $draft = $this->eventChainService->step(
            $rule,
            (int) $request->integer('step'),
            ReferenceEvent::fromEvent($trigger),
            $previous ? ReferenceEvent::fromEvent($previous) : null,
        );
        abort_if($draft === null, 404);

        return response()->json(['draft' => $draft]);
    }

    /**
     * Ganze Kette zu einem noch nicht gespeicherten Termin (Massen-Termine), mit Raumkonflikten und dem
     * Vermerk, ob es den Folgetermin schon gibt.
     */
    public function preview(EventChainPreviewRequest $request): JsonResponse
    {
        $rule = $this->rule((int) $request->integer('rule_id'));
        $skip = array_map('intval', (array) $request->validated('skip', []));

        if ($request->filled('trigger_event_id')) {
            $event = Event::query()->findOrFail($request->integer('trigger_event_id'));
            $this->authorize('view', $event);

            return response()->json(['steps' => $this->eventChainService->preview(
                $rule,
                ReferenceEvent::fromEvent($event),
                true,
                $skip,
                $event->getAttribute('process_chain_id')
            )]);
        }

        $trigger = $request->validated('trigger');
        $trigger['event_type_name'] = EventType::query()->whereKey($trigger['event_type_id'])->value('name');

        return response()->json([
            'steps' => $this->eventChainService->preview($rule, ReferenceEvent::fromArray($trigger), true, $skip),
        ]);
    }

    /**
     * Startet eine Terminkette zu einem gespeicherten Termin (Kontextmenü) und kennzeichnet ihn als
     * Ausgangstermin, wenn er noch zu keiner Kette gehört.
     */
    public function start(Request $request, Event $event): JsonResponse
    {
        $this->authorize('view', $event);
        $this->authorizeChainUse($request, [$event->getAttribute('room_id')]);
        $validated = $request->validate(['rule_id' => ['required', 'integer']]);
        $rule = $this->rule((int) $validated['rule_id']);
        abort_if($event->getAttribute('is_series') || $event->getAttribute('process_chain_position') > 0, 422);
        // Nur Ketten, deren Bedingungen zu diesem Termin passen
        $matching = array_column(
            $this->eventChainService->chainsFor($event->getAttribute('event_type_id'), $event->getAttribute('room_id')),
            'id'
        );
        abort_unless(in_array($rule['id'], $matching, true), 422);

        $chainId = $event->getAttribute('process_chain_id');
        if ($chainId === null) {
            // Die Kennzeichnung ist nur ein Herkunftsvermerk und hängt nicht am Bearbeitungsrecht: ohne sie
            // bekäme jeder weitere Start eine neue Kette und legte vorhandene Folgetermine doppelt an
            $chainId = (string) Str::uuid();
            $this->eventChainService->tag($event, $rule['id'], $chainId, 0);
        }

        return response()->json([
            'chain_id' => $chainId,
            'steps' => count($rule['actions']),
            // Folgetermine, die es in dieser Kette schon gibt (Position => Termin): ein erneuter Start bietet
            // nur die fehlenden an
            'existing' => (object) array_map(
                static fn (Event $existing): int => (int) $existing->getKey(),
                $this->eventChainService->existingFollowUps($chainId, (int) $rule['id'])
            ),
        ]);
    }

    /**
     * "Kette mitverschieben": zeigt, wohin die anderen Termine der Kette rücken würden. Verschoben wird erst
     * nach Bestätigung über event-chains.shift.
     */
    public function shiftPreview(Request $request, Event $event): JsonResponse
    {
        // Angeboten wird das Mitverschieben nur, wer den Termin selbst gerade verschieben durfte
        $this->authorize('update', $event);
        $validated = $request->validate([
            'delta_minutes' => ['required', 'integer', 'between:-1051200,1051200', 'not_in:0'],
        ]);

        return response()->json([
            'events' => $this->eventChainService->shiftPreview($event, (int) $validated['delta_minutes']),
            // Der gerade verschobene Termin selbst: steht im Fenster gesondert, ohne Auswahl
            'moved_event' => $this->eventChainService->describeChainMember($event),
        ]);
    }

    /**
     * Ein Termin der Kette im Format des Kalenders, damit das Terminfenster aus der Kettenübersicht zu ihm
     * springen kann.
     */
    public function event(Event $event): JsonResponse
    {
        $this->authorize('view', $event);
        abort_if($event->getAttribute('process_chain_id') === null, 404);

        return response()->json(['event' => (new CalendarEventResource($event))->resolve()]);
    }

    /**
     * Terminketten darf nutzen, wer Termine anlegen darf: allgemein oder in einem der betroffenen Räume
     * (Raumadmin, anfrageberechtigt).
     *
     * @param array<int, int|string|null> $roomIds
     */
    private function authorizeChainUse(Request $request, array $roomIds): void
    {
        abort_unless($this->eventChainService->userMayUseChains($request->user(), $roomIds), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(int $ruleId): array
    {
        $rule = $this->processRuleService->activeRule(EventCreatedTrigger::KEY, $ruleId);
        abort_if($rule === null, 404);

        return $rule;
    }
}
