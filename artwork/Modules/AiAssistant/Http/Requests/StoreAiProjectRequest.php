<?php

namespace Artwork\Modules\AiAssistant\Http\Requests;

use Artwork\Modules\Project\Models\ProjectCreateSettings;
use Carbon\CarbonImmutable;

/**
 * POST /api/v1/ai/projects (ai-project-create; Werkzeug `create_project`).
 *
 * Name Pflicht; Projektstatus (`state_id`) ist Pflicht, wenn die Projekt-Einstellungen ihn beim Anlegen
 * verlangen, sonst optional. Optional Budget-Deadline (`budget_deadline`, `Y-m-d`) und weitere
 * Projektleitungen (`manager_ids`). Alles Weitere (Kategorien, Gruppen, Kostenstelle) bleibt der
 * Oberflaeche ueberlassen.
 */
class StoreAiProjectRequest extends AiWriteRequest
{
    public const MAX_MANAGERS = 10;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $createSettings = app(ProjectCreateSettings::class);
        // Gleiche Pflicht wie im Anlage-Dialog der Oberfläche (StoreProjectRequest)
        $stateRequired = $createSettings->state && $createSettings->state_required;

        return array_merge($this->writeRules(), [
            'name' => ['required', 'string', 'max:255'],
            'state_id' => [$stateRequired ? 'required' : 'nullable', 'integer', 'exists:project_states,id'],
            'budget_deadline' => ['nullable', 'date_format:Y-m-d'],
            'manager_ids' => ['nullable', 'array', 'max:' . self::MAX_MANAGERS],
            'manager_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);
    }

    /**
     * Die Meldung liest der Assistent: sie sagt ihm, dass er den Status erfragen muss.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'state_id.required' => __(
                'A project status is required for new projects. Ask which status the project should get and send it as state_id.'
            ),
        ];
    }

    public function name(): string
    {
        return trim((string) $this->validated('name'));
    }

    public function stateId(): ?int
    {
        $value = $this->validated('state_id');

        return $value === null ? null : (int) $value;
    }

    public function budgetDeadline(): ?string
    {
        $value = $this->validated('budget_deadline');

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->toDateString() : null;
    }

    /**
     * @return list<int>
     */
    public function managerIds(): array
    {
        return array_values(array_map('intval', (array) $this->validated('manager_ids', [])));
    }
}
