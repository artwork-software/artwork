<?php

namespace Artwork\Modules\AiAssistant\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

/**
 * POST /api/v1/ai/shifts/copy (ai-scenarios-4 S13; Werkzeug `copy_shifts`).
 *
 * Kopiert die eigenstaendigen Schichten eines Tages (`source_day`) auf einen anderen Tag
 * (`target_day`). Eingegrenzt wird ueber `room_id` und/oder `project_id` (mindestens eins),
 * optional ein Gewerk. Raum, Projekt und Uhrzeiten bleiben; Schichten haengen nicht an Terminen.
 */
class CopyAiShiftsRequest extends AiWriteRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->writeRules(), [
            'source_day' => ['required', 'date_format:Y-m-d'],
            'target_day' => ['required', 'date_format:Y-m-d', 'different:source_day'],
            'room_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'craft_id' => ['nullable', 'integer'],
            'with_assignments' => ['sometimes', 'boolean'],
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        $validator->after(function (Validator $validator): void {
            if ($this->input('room_id') === null && $this->input('project_id') === null) {
                $validator->errors()->add('room_id', 'Mindestens room_id oder project_id angeben.');
            }
        });
    }

    public function intOrNull(string $key): ?int
    {
        $value = $this->validated($key);

        return $value === null ? null : (int) $value;
    }
}
