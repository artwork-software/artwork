<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Rules\MaxEventDuration;
use Illuminate\Foundation\Http\FormRequest;

class AppEventRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'start' => ['required', 'date'],
            'end' => [
                'required',
                'date',
                'after:start',
                new MaxEventDuration('start', $this->route('event') instanceof Event ? $this->route('event') : null),
            ],
            'all_day' => ['required', 'boolean'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'event_type_id' => ['required', 'integer', 'exists:event_types,id'],
        ];
    }
}
