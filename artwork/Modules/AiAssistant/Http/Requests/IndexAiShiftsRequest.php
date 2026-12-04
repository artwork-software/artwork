<?php

namespace Artwork\Modules\AiAssistant\Http\Requests;

/**
 * GET /api/v1/ai/shifts (ai-shift-planning, Erweiterung 2).
 *
 * Eigenstaendige Schichten eines Zeitraums mit Besetzung. Schichten haengen nicht an Terminen:
 * gesucht wird ueber Zeitraum (`from`/`to`, ganze Tage) und optional Raum, Projekt und Gewerk.
 */
class IndexAiShiftsRequest extends AiTimeRangeRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge($this->rangeRules(), [
            'room_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'craft_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    public function intOrNull(string $key): ?int
    {
        return $this->validated($key) === null ? null : (int) $this->validated($key);
    }
}
