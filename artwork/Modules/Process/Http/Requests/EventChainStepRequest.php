<?php

namespace Artwork\Modules\Process\Http\Requests;

use Artwork\Modules\Event\Models\Event;
use Illuminate\Foundation\Http\FormRequest;

class EventChainStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Event::class) ?? false;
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
