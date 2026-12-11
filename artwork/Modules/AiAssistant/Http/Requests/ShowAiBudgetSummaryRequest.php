<?php

namespace Artwork\Modules\AiAssistant\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/v1/ai/projects/{project}/budget-summary (ai-scenarios-3 S2). `with_sub_positions=1` liefert je
 * Hauptposition zusaetzlich die Summen ihrer Unterpositionen.
 */
class ShowAiBudgetSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['with_sub_positions' => ['sometimes', 'boolean']];
    }

    public function withSubPositions(): bool
    {
        return $this->boolean('with_sub_positions');
    }
}
