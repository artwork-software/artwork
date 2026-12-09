<?php

namespace Artwork\Modules\Process\Http\Controllers;

use App\Http\Controllers\Controller;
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
        $trigger = $request->validated('trigger');
        $trigger['event_type_name'] = EventType::query()->whereKey($trigger['event_type_id'])->value('name');

        return response()->json([
            'steps' => $this->eventChainService->preview($rule, ReferenceEvent::fromArray($trigger)),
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
            $chainId = (string) Str::uuid();
            if ($request->user()->can('update', $event)) {
                $this->eventChainService->tag($event, $rule['id'], $chainId, 0);
            }
        }

        return response()->json(['chain_id' => $chainId, 'steps' => count($rule['actions'])]);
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
