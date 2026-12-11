<?php

namespace App\Http\Controllers;

use App\Settings\EventSettings;
use Artwork\Modules\Event\Http\Requests\CreateEventStatusRequest;
use Artwork\Modules\Event\Http\Requests\UpdateEventStatusRequest;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\Event\Services\EventStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class EventStatusController extends Controller
{
    public function __construct(
        private readonly EventStatusService $eventStatusService
    ) {
    }

    /**
     * Statusliste in ihrer Reihenfolge, je Status mit der Zahl der Termine (ohne Papierkorb).
     */
    public function index(): \Inertia\Response
    {
        return Inertia::render('Settings/EventStatus/Index', [
            'eventStatuses' => EventStatus::query()->withCount('events')->orderBy('order')->orderBy('id')->get(),
            'enable_status' => app(EventSettings::class)->enable_status,
        ]);
    }

    public function store(CreateEventStatusRequest $request): RedirectResponse
    {
        $this->eventStatusService->create($request->validated());

        return Redirect::back()->with('success', __('Event status created'));
    }

    public function update(UpdateEventStatusRequest $request, EventStatus $eventStatus): RedirectResponse
    {
        $this->eventStatusService->update($eventStatus, $request->validated());

        return Redirect::back()->with('success', __('Event status saved'));
    }

    /**
     * Legt den Status als Standard fest; der bisherige Standard verliert die Kennzeichnung.
     */
    public function setDefault(EventStatus $eventStatus): RedirectResponse
    {
        $this->eventStatusService->setDefault($eventStatus);

        return Redirect::back()->with(
            'success',
            __('“:name” is now the default status', ['name' => $eventStatus->name])
        );
    }

    public function updateSettings(Request $request): void
    {
        $this->eventStatusService->updateSettings($request);
    }

    /**
     * Speichert die Reihenfolge: je Status `id` und `order`.
     */
    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'eventStatuses' => ['required', 'array'],
            'eventStatuses.*.id' => ['required', 'integer', 'distinct', Rule::exists('event_statuses', 'id')],
            'eventStatuses.*.order' => ['required', 'integer', 'min:0', 'max:32767'],
        ]);

        DB::transaction(static function () use ($validated): void {
            foreach ($validated['eventStatuses'] as $eventStatus) {
                EventStatus::query()->whereKey($eventStatus['id'])->update(['order' => $eventStatus['order']]);
            }
        });

        return Redirect::back()->with('success', __('Order saved'));
    }

    /**
     * Der Standardstatus ist nicht löschbar. Termine eines gelöschten Status wechseln auf den Standardstatus.
     */
    public function destroy(EventStatus $eventStatus): RedirectResponse
    {
        if ($eventStatus->default) {
            return Redirect::back()->with(
                'error',
                __('The default status cannot be deleted. Set another status as default first.')
            );
        }

        $this->eventStatusService->deleteAndMoveEvents($eventStatus);

        return Redirect::back()->with('success', __('Event status deleted'));
    }
}
