<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use App\Settings\EventSettings;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Rules\MaxEventDuration;
use Artwork\Modules\EventType\Models\EventType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The fields of the web event dialog (EventStoreOrUpdateRequest) that a date of a project has; series
 * definitions, room-request answers and planning dates stay in the web. Optional fields left out keep
 * their value, like the web's partial update (EventUpdateRequest); only the name is always written, since
 * the event type decides whether it is required.
 */
class AppEventRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $eventSettings = app(EventSettings::class);

        return [
            // Event types with an individual name require one (the web dialog's eventNameMandatory)
            'name' => [
                Rule::requiredIf(fn (): bool => (bool) EventType::query()
                    ->whereKey($this->input('event_type_id'))
                    ->value('individual_name')),
                'nullable',
                'string',
                'max:255',
            ],
            'start' => ['required', 'date'],
            'end' => [
                'required',
                'date',
                'after:start',
                new MaxEventDuration('start', $this->route('event') instanceof Event ? $this->route('event') : null),
            ],
            'all_day' => ['required', 'boolean'],
            'room_id' => ['sometimes', 'nullable', 'integer', 'exists:rooms,id'],
            'event_type_id' => ['required', 'integer', 'exists:event_types,id'],
            'description' => ['sometimes', 'nullable', 'string'],
            // Admission and status only where the instance shows them (EventSettings)
            'admission_time' => [
                Rule::prohibitedIf(!$eventSettings->enable_admission),
                'sometimes',
                'nullable',
                'date_format:H:i',
            ],
            'event_status_id' => [
                Rule::prohibitedIf(!$eventSettings->enable_status),
                'sometimes',
                'integer',
                'exists:event_statuses,id',
            ],
            'event_property_ids' => ['sometimes', 'array'],
            'event_property_ids.*' => ['integer', 'distinct', 'exists:event_properties,id'],
            // Moving an existing date to another project; a new one belongs to the path's project.
            'project_id' => [
                Rule::prohibitedIf(fn (): bool => !$this->route('event') instanceof Event),
                'sometimes',
                'integer',
                'exists:projects,id',
            ],
        ];
    }
}
