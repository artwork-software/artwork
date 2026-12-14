<?php

namespace Artwork\Modules\Event\Http\Requests;

use App\Settings\GeneralCalendarSettings;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Rules\MaxEventDuration;
use Illuminate\Foundation\Http\FormRequest;

class EventStoreOrUpdateRequest extends FormRequest
{
    public function booleanValue(string $key, bool $default = false): bool
    {
        return filter_var($this->input($key, $default), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes','nullable', 'string'],
            'eventName' => ['required_if:eventNameMandatory,true','nullable','string', 'max:255'],
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start', $this->maxEventDurationRule()],
            // Einlass: bewusst ohne Abgleich mit start (Einlass am Vortag möglich)
            'admissionTime' => ['sometimes', 'nullable', 'date_format:H:i'],
            'roomId' => ['sometimes', 'nullable', 'exists:rooms,id'],
            'declinedRoomId' => ['sometimes','nullable','exists:rooms,id'],
            'description' => ['sometimes', 'nullable', 'string'],
            'audience' => ['sometimes', 'nullable', 'boolean'],
            'isLoud' => ['sometimes', 'nullable', 'boolean'],
            'isOption' => ['sometimes', 'boolean'],
            'isPlanning' => ['sometimes', 'boolean'],
            'projectIdMandatory' => 'required|boolean',
            'creatingProject' => 'required|boolean',
            'eventNameMandatory' => 'required|boolean',
            'projectId' => ['required_if:projectIdMandatory,true', 'nullable', 'exists:projects,id'],
            'projectName' => app(GeneralCalendarSettings::class)->project_creation_from_events_enabled
                ? ['required_unless:creatingProject,false', 'nullable', 'string']
                : ['prohibited'],
            'eventTypeId' => ['required', 'exists:event_types,id'],
            'adminComment' => ['sometimes','nullable','string'],
            'optionString' => ['sometimes','nullable','string'],
            'allDay' => ['sometimes', 'nullable', 'boolean'],
            'showProjectPeriodInCalendar' => ['sometimes', 'nullable', 'boolean'],
            'is_series' => ['sometimes', 'nullable', 'boolean'],
            'seriesFrequency' => ['sometimes', 'nullable', 'integer', 'in:1,2,3,4'],
            'seriesEndDate' => ['sometimes', 'nullable', 'date'],
            'seriesWeekdays' => ['sometimes', 'nullable', 'array'],
            'seriesWeekdays.*' => ['integer', 'between:1,7'],
            'seriesOccurrenceCount' => ['sometimes', 'nullable', 'integer', 'between:1,500'],
            'seriesScope' => ['sometimes', 'nullable', 'in:single,following,all'],
            // Terminkette (Prozessbaukasten): Herkunft des Termins, nur beim Anlegen ausgewertet
            'processRuleId' => ['sometimes', 'nullable', 'integer'],
            'processChainId' => ['sometimes', 'nullable', 'uuid'],
            'processChainPosition' => ['sometimes', 'nullable', 'integer', 'between:0,50'],
        ];
    }

    /**
     * Höchstdauer eines Termins; beim Ändern bleibt ein bestehender längerer Termin mit unverändertem
     * Zeitraum speicherbar.
     */
    protected function maxEventDurationRule(): MaxEventDuration
    {
        $routeEvent = $this->route('event');

        return new MaxEventDuration('start', $routeEvent instanceof Event ? $routeEvent : null);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'eventName.required_if'       => __('validation.custom.eventName.required_if'),
            'projectId.required_if'       => __('validation.custom.projectId.required_if'),
            'projectName.required_unless' => __('validation.custom.projectName.required_unless'),
            'projectName.prohibited'      => __('Creating new projects from events is deactivated in the calendar settings.'),
            'start.required'              => __('validation.custom.start.required'),
            'start.date'                  => __('validation.custom.start.date'),
            'end.required'                => __('validation.custom.end.required'),
            'end.date'                    => __('validation.custom.end.date'),
            'end.after'                   => __('validation.custom.end.after'),
            'roomId.exists'               => __('validation.custom.roomId.exists'),
            'declinedRoomId.exists'       => __('validation.custom.declinedRoomId.exists'),
            'eventTypeId.required'        => __('validation.custom.eventTypeId.required'),
            'eventTypeId.exists'          => __('validation.custom.eventTypeId.exists'),
            'eventStatusId.exists'        => __('validation.custom.eventStatusId.exists'),
            'projectIdMandatory.required' => __('validation.custom.projectIdMandatory.required'),
            'eventNameMandatory.required' => __('validation.custom.eventNameMandatory.required'),
            'creatingProject.required'    => __('validation.custom.creatingProject.required'),
        ];
    }
}
