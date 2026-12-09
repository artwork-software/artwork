<?php

namespace Artwork\Modules\Process\Http\Requests;

class TestProcessRuleRequest extends SaveProcessRuleRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'name' => ['nullable', 'string', 'max:255'],
            'sample' => ['required', 'array'],
            'sample.event_type_id' => ['required', 'integer', 'exists:event_types,id'],
            'sample.room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'sample.start' => ['required', 'date'],
            'sample.end' => ['required', 'date', 'after:sample.start'],
            'sample.all_day' => ['sometimes', 'boolean'],
            'sample.event_name' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
