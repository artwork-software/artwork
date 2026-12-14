<?php

namespace App\Http\Controllers;

use Artwork\Modules\Project\Services\ProjectBudgetDeadlineService;
use Artwork\Modules\EventType\Cache\EventTypeArrayCache;
use Artwork\Modules\EventType\Http\Requests\StoreOrUpdateEventTypeRequest;
use Artwork\Modules\EventType\Http\Resources\EventTypeResource;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\EventType\Services\EventTypeService;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Inertia\Response;
use Inertia\ResponseFactory;

class EventTypeController extends Controller
{
    /**
     * Der Standard-Termintyp nimmt die Termine gelöschter Typen auf und ist selbst nicht löschbar.
     */
    public const STANDARD_EVENT_TYPE_ID = 1;

    public function index(): Response|ResponseFactory
    {
        $eventTypes = EventType::query()->with('verifiers')->withCount('events')->get();

        return inertia('Settings/EventSettings', [
            // events_count: Hinweis vor dem Löschen, wie viele Termine auf den Standard-Typ umgehängt werden
            'event_types' => $eventTypes->map(static fn (EventType $eventType): array => [
                ...(new EventTypeResource($eventType))->resolve(),
                'events_count' => (int) $eventType->events_count,
                'is_standard' => $eventType->id === self::STANDARD_EVENT_TYPE_ID,
            ])->all(),
        ]);
    }

    // Eigener Terminsettings-Reiter für BI-Tags (vormals unten im Terminarten-Tab)
    public function biTags(): Response|ResponseFactory
    {
        return inertia('Settings/EventBiTags/Index', [
            'event_types' => EventTypeResource::collection(EventType::query()->with('verifiers')->get())->resolve(),
        ]);
    }

    public function store(StoreOrUpdateEventTypeRequest $request, EventTypeService $eventTypeService): RedirectResponse
    {
        $eventType = DB::transaction(function () use ($request, $eventTypeService): EventType {
            $eventType = $eventTypeService->save($this->setProperties(new EventType(), $request));
            $this->syncVerifiers($eventType, $request);

            return $eventType;
        });

        // Verifier-Status beeinflusst den gecachten canSeeIncomingRequests-Flag
        User::forgetCachedShareDataForIds(array_unique(array_filter([
            ...$eventType->verifiers()->pluck('users.id')->all(),
            $eventType->specific_verifier_id,
        ])));

        return Redirect::back()->with('success', __('Event type created'));
    }

    public function update(
        StoreOrUpdateEventTypeRequest $request,
        EventType $eventType,
        EventTypeService $eventTypeService
    ): RedirectResponse {
        $previousSpecificVerifierId = $eventType->getOriginal('specific_verifier_id');
        $previousVerifierIds = $eventType->verifiers()->pluck('users.id')->all();

        $wasBudgetDeadlineType = (bool) $eventType->use_as_budget_deadline;
        $eventType = $eventTypeService->save($this->setProperties($eventType, $request));
        $newVerifierIds = $this->syncVerifiers($eventType, $request);

        // Neu als Stichtag-Typ markiert: Stichtage aller Projekte einmalig nachziehen
        if (!$wasBudgetDeadlineType && $eventType->use_as_budget_deadline) {
            app(ProjectBudgetDeadlineService::class)->syncAllProjects();
        }

        // Verifier-Status beeinflusst den gecachten canSeeIncomingRequests-Flag
        User::forgetCachedShareDataForIds(array_unique(array_filter([
            ...$previousVerifierIds,
            ...$newVerifierIds,
            $previousSpecificVerifierId,
            $eventType->specific_verifier_id,
        ])));

        return Redirect::route('event_types.management')->with('success', __('Event type saved'));
    }

    /**
     * Speichert die Reihenfolge der Termintypen: `ids` enthält alle Typen in der gewünschten Folge.
     */
    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', Rule::in(EventType::query()->pluck('id')->all())],
        ]);

        DB::transaction(static function () use ($validated): void {
            foreach (array_values($validated['ids']) as $index => $id) {
                EventType::query()->whereKey($id)->update(['position' => $index + 1]);
            }
        });
        EventTypeArrayCache::forgetAll();

        return Redirect::back()->with('success', __('Order saved'));
    }

    public function destroy(EventType $eventType): RedirectResponse
    {
        if ($eventType->getAttribute('id') === self::STANDARD_EVENT_TYPE_ID) {
            return Redirect::back()->with('error', __('The standard event type cannot be deleted.'));
        }

        try {
            DB::transaction(function () use ($eventType): void {
                // Get all events associated with this event type and reassign to event type id 1
                // Use DB query to include soft-deleted events
                DB::table('events')->where('event_type_id', $eventType->id)->update(['event_type_id' => 1]);
                // Detach verifiers
                $eventType->verifiers()->detach();
                // Delete related records from event_type_filter table
                DB::table('event_type_filter')->where('event_type_id', $eventType->id)->delete();
                // Delete related records from event_type_shift_filter table
                DB::table('event_type_shift_filter')->where('event_type_id', $eventType->id)->delete();
                // Delete the event type after all events have been reassigned
                $eventType->delete();
            });
            return Redirect::route('event_types.management')->with('success', __('Event type deleted'));
        } catch (\Throwable $throwable) {
            // vorher wurde das Exception-Objekt selbst als Antwort zurückgegeben
            report($throwable);

            return Redirect::back()->with('error', __('The event type could not be deleted.'));
        }
    }

    public function updateRelevant(Request $request, EventType $eventType): void
    {
        $request->validate(['relevant_for_shift' => ['required', 'boolean']]);
        $eventType->update(['relevant_for_shift' => $request->boolean('relevant_for_shift')]);
    }

    public function updateRelevantForInventory(Request $request, EventType $eventType): void
    {
        $request->validate(['relevant_for_inventory' => ['required', 'boolean']]);
        $eventType->update(['relevant_for_inventory' => $request->boolean('relevant_for_inventory')]);
    }

    /**
     * Ersetzt die Prüfer*innen des Termintyps durch die übergebenen Nutzer*innen.
     *
     * @return array<int, int>
     */
    private function syncVerifiers(EventType $eventType, StoreOrUpdateEventTypeRequest $request): array
    {
        $verifierIds = $request->collect('users')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        $eventType->verifiers()->sync($verifierIds);

        return $verifierIds;
    }

    private function setProperties(EventType $eventType, StoreOrUpdateEventTypeRequest $request): EventType
    {
        $eventType->name = $request->get('name', $eventType->name);
        $eventType->hex_code = $request->get('hex_code') ?? $eventType->hex_code ?: '#EC7A3D';
        $eventType->project_mandatory = $request->boolean(
            'project_mandatory',
            (bool) $eventType->project_mandatory
        );
        $eventType->individual_name = $request->boolean('individual_name', (bool) $eventType->individual_name);
        $eventType->abbreviation = $request->get('abbreviation', $eventType->abbreviation);
        $eventType->relevant_for_project_period = $request->boolean(
            'relevant_for_project_period',
            (bool) $eventType->relevant_for_project_period
        );
        $eventType->relevant_for_ticketing = $request->boolean(
            'relevant_for_ticketing',
            (bool) $eventType->relevant_for_ticketing
        );
        $eventType->highlight_color = $request->boolean('highlight_color', (bool) $eventType->highlight_color);
        $eventType->use_as_budget_deadline = $request->boolean(
            'use_as_budget_deadline',
            (bool) $eventType->use_as_budget_deadline
        );
        $eventType->verification_mode = $request->validated('verification_mode')
            ?? $eventType->verification_mode
            ?? 'none';
        $eventType->specific_verifier_id = $eventType->verification_mode === 'specific'
            ? $request->validated('specific_verifier_id', $eventType->specific_verifier_id)
            : null;
        return $eventType;
    }
}
