<?php

namespace Artwork\Modules\Event\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Event\Http\Requests\CreateEventPropertyRequest;
use Artwork\Modules\Event\Http\Requests\UpdateEventPropertyRequest;
use Artwork\Modules\Event\Models\EventProperty;
use Artwork\Modules\Event\Services\EventPropertyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Response;
use Inertia\ResponseFactory;

class EventPropertyController extends Controller
{
    public function __construct(
        private ResponseFactory $responseFactory,
        private EventPropertyService $eventPropertyService,
        private Redirector $redirector
    ) {
    }

    /**
     * Eigenschaften in ihrer Reihenfolge, je Eigenschaft mit der Zahl der Termine (ohne Papierkorb).
     */
    public function index(): Response
    {
        return $this->responseFactory->render(
            'Settings/EventProperties/Index',
            [
                'event_properties' => EventProperty::query()->withCount('events')->get(),
            ]
        );
    }

    public function store(CreateEventPropertyRequest $request): RedirectResponse
    {
        $this->eventPropertyService->create($request->safe()->only(['name', 'icon']));

        return $this->redirector->back()->with('success', __('Event property created'));
    }

    public function update(
        EventProperty $eventProperty,
        UpdateEventPropertyRequest $request
    ): RedirectResponse {
        $this->eventPropertyService->update($eventProperty, $request->safe()->only(['name', 'icon']));

        return $this->redirector->back()->with('success', __('Event property saved'));
    }

    /**
     * Speichert die Reihenfolge der Eigenschaften: `ids` enthält alle Eigenschaften in der gewünschten Folge.
     */
    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', Rule::in(EventProperty::query()->pluck('id')->all())],
        ]);

        DB::transaction(static function () use ($validated): void {
            foreach (array_values($validated['ids']) as $index => $id) {
                EventProperty::query()->whereKey($id)->update(['position' => $index + 1]);
            }
        });

        return $this->redirector->back()->with('success', __('Order saved'));
    }

    public function destroy(EventProperty $eventProperty): RedirectResponse
    {
        $this->eventPropertyService->forceDelete($eventProperty);

        return $this->redirector->back()->with('success', __('Event property deleted'));
    }
}
