<?php

namespace Artwork\Modules\Process\Http\Requests;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Process\Services\EventChainService;
use Illuminate\Foundation\Http\FormRequest;

class EventChainStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Termine anlegen dürfen: allgemein oder im betroffenen Raum (Raumadmin, anfrageberechtigt)
        $roomId = Event::query()->whereKey((int) $this->input('trigger_event_id'))->value('room_id');

        return app(EventChainService::class)->userMayUseChains($this->user(), [$roomId]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'rule_id' => ['required', 'integer'],
            'step' => ['required', 'integer', 'min:1', 'max:50'],
            'trigger_event_id' => ['required', 'integer', 'exists:events,id'],
            'previous_event_id' => ['nullable', 'integer', 'exists:events,id'],
        ];
    }
}
