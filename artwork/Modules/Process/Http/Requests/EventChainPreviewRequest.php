<?php

namespace Artwork\Modules\Process\Http\Requests;

use Artwork\Modules\Process\Services\EventChainService;
use Illuminate\Foundation\Http\FormRequest;

class EventChainPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Termine anlegen dürfen: allgemein oder im betroffenen Raum (Raumadmin, anfrageberechtigt)
        return app(EventChainService::class)->userMayUseChains($this->user(), [$this->input('trigger.room_id')]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'rule_id' => ['required', 'integer'],
            'trigger' => ['required', 'array'],
            'trigger.event_type_id' => ['required', 'integer', 'exists:event_types,id'],
            'trigger.event_status_id' => ['nullable', 'integer'],
            'trigger.room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'trigger.project_id' => ['nullable', 'integer'],
            'trigger.project_name' => ['nullable', 'string', 'max:255'],
            'trigger.event_name' => ['nullable', 'string', 'max:255'],
            'trigger.description' => ['nullable', 'string'],
            'trigger.start' => ['required', 'date'],
            'trigger.end' => ['required', 'date', 'after_or_equal:trigger.start'],
            'trigger.all_day' => ['sometimes', 'boolean'],
            'trigger.is_planning' => ['sometimes', 'boolean'],
            'trigger.event_property_ids' => ['sometimes', 'array', 'max:100'],
            'trigger.event_property_ids.*' => ['integer'],
        ];
    }
}
