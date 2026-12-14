<?php

namespace Artwork\Modules\Process\Http\Requests;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Process\Services\EventChainService;
use Illuminate\Foundation\Http\FormRequest;

class EventChainPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Termine anlegen dürfen: allgemein oder im betroffenen Raum (Raumadmin, anfrageberechtigt)
        $roomId = $this->filled('trigger_event_id')
            ? Event::query()->whereKey((int) $this->input('trigger_event_id'))->value('room_id')
            : $this->input('trigger.room_id');

        return app(EventChainService::class)->userMayUseChains($this->user(), [$roomId]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'rule_id' => ['required', 'integer'],
            // Bezug ist ein gespeicherter Termin (Terminfenster) oder eine noch ungespeicherte Zeile (Massen-Termine)
            'trigger_event_id' => ['required_without:trigger', 'nullable', 'integer', 'exists:events,id'],
            'skip' => ['sometimes', 'array', 'max:50'],
            'skip.*' => ['integer', 'between:1,50'],
            'trigger' => ['required_without:trigger_event_id', 'array'],
            'trigger.event_type_id' => ['required_with:trigger', 'integer', 'exists:event_types,id'],
            'trigger.event_status_id' => ['nullable', 'integer'],
            'trigger.room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'trigger.project_id' => ['nullable', 'integer'],
            'trigger.project_name' => ['nullable', 'string', 'max:255'],
            'trigger.event_name' => ['nullable', 'string', 'max:255'],
            'trigger.description' => ['nullable', 'string'],
            'trigger.start' => ['required_with:trigger', 'date'],
            'trigger.end' => ['required_with:trigger', 'date', 'after_or_equal:trigger.start'],
            'trigger.all_day' => ['sometimes', 'boolean'],
            'trigger.is_planning' => ['sometimes', 'boolean'],
            'trigger.event_property_ids' => ['sometimes', 'array', 'max:100'],
            'trigger.event_property_ids.*' => ['integer'],
        ];
    }
}
