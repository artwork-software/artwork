<?php

namespace Artwork\Modules\Project\Http\Requests;

use Artwork\Modules\Project\Exports\BudgetsByBudgetDeadlineExport;
use Artwork\Modules\Project\Exports\DetailedBudgetsByBudgetDeadlineExport;
use Artwork\Modules\Project\Models\BudgetDeadlineExportTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Vorlage des Budget-Exports nach Stichtag: Variante, Spalten in Export-Reihenfolge und Zeitraum.
 */
class BudgetDeadlineExportTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var BudgetDeadlineExportTemplate|null $template */
        $template = $this->route('budgetDeadlineExportTemplate');
        $columnKeys = $this->boolean('is_detailed')
            ? DetailedBudgetsByBudgetDeadlineExport::availableColumnKeys()
            : array_keys(BudgetsByBudgetDeadlineExport::availableColumns());

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('budget_deadline_export_templates', 'name')->ignore($template?->id),
            ],
            'is_detailed' => ['required', 'boolean'],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*' => ['string', 'distinct', Rule::in($columnKeys)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('A template with this name already exists.'),
        ];
    }

    /**
     * @return array{
     *     name: string,
     *     is_detailed: bool,
     *     columns: array<int, string>,
     *     start_date: ?string,
     *     end_date: ?string
     * }
     */
    public function templateData(): array
    {
        $validated = $this->validated();

        return [
            'name' => trim((string) $validated['name']),
            'is_detailed' => (bool) $validated['is_detailed'],
            'columns' => array_values($validated['columns']),
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
        ];
    }
}
