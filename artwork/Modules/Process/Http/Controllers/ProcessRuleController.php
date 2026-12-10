<?php

namespace Artwork\Modules\Process\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Process\Http\Requests\SaveProcessRuleRequest;
use Artwork\Modules\Process\Http\Requests\TestProcessRuleRequest;
use Artwork\Modules\Process\Models\ProcessRule;
use Artwork\Modules\Process\Services\EventChainService;
use Artwork\Modules\Process\Services\ProcessRegistry;
use Artwork\Modules\Process\Services\ProcessRuleService;
use Artwork\Modules\Process\Support\ReferenceEvent;
use Artwork\Modules\Room\Models\Room;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProcessRuleController extends Controller
{
    public function __construct(
        private readonly ProcessRuleService $processRuleService,
        private readonly ProcessRegistry $registry,
        private readonly EventChainService $eventChainService,
    ) {
    }

    public function index(): Response
    {
        return Inertia::render('Settings/ProcessBuilder/Index', [
            'rules' => $this->processRuleService->all()
                ->map(fn (ProcessRule $rule): array => $this->processRuleService->toArray($rule) + [
                    'incomplete' => $this->processRuleService->isIncomplete($rule),
                ])
                ->values(),
            'definitions' => $this->registry->definitions(),
            'entities' => [
                'room' => Room::query()->orderBy('name')->get(['id', 'name']),
                'event_type' => EventType::query()->orderBy('name')->get(['id', 'name', 'hex_code']),
                'event_status' => EventStatus::query()->orderBy('order')->get(['id', 'name', 'color']),
            ],
        ]);
    }

    public function store(SaveProcessRuleRequest $request): RedirectResponse
    {
        $this->processRuleService->create($request->definition());

        return redirect()->back();
    }

    public function update(SaveProcessRuleRequest $request, ProcessRule $processRule): RedirectResponse
    {
        $this->processRuleService->update($processRule, $request->definition());

        return redirect()->back();
    }

    public function toggle(Request $request, ProcessRule $processRule): RedirectResponse
    {
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $this->processRuleService->update($processRule, ['is_active' => (bool) $validated['is_active']]);

        return redirect()->back();
    }

    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:process_rules,id'],
        ]);
        $this->processRuleService->reorder($validated['ids']);

        return redirect()->back();
    }

    public function duplicate(ProcessRule $processRule): RedirectResponse
    {
        $this->processRuleService->duplicate(
            $processRule,
            __(':name (copy)', ['name' => $processRule->getAttribute('name')])
        );

        return redirect()->back();
    }

    public function destroy(ProcessRule $processRule): RedirectResponse
    {
        $this->processRuleService->delete($processRule);

        return redirect()->back();
    }

    /**
     * "Regel testen": rechnet die Terminkette für einen Beispieltermin mit der Regel aus dem Formular,
     * auch wenn sie noch nicht gespeichert ist.
     */
    public function test(TestProcessRuleRequest $request): JsonResponse
    {
        $definition = $request->definition();
        $sample = $request->validated('sample');
        $sample['event_type_name'] = EventType::query()->whereKey($sample['event_type_id'])->value('name');

        return response()->json([
            'matches' => $this->processRuleService->conditionsMatch($definition['conditions'], [
                'event_type_id' => $sample['event_type_id'],
                'room_id' => $sample['room_id'] ?? null,
            ]),
            'steps' => $this->eventChainService->preview($definition, ReferenceEvent::fromArray($sample)),
        ]);
    }
}
