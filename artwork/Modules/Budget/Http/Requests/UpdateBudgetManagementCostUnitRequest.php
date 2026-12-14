<?php

namespace Artwork\Modules\Budget\Http\Requests;

use Artwork\Modules\Budget\Models\BudgetManagementCostUnit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBudgetManagementCostUnitRequest extends FormRequest
{
    use DescribesDuplicateBudgetNumber;

    /**
     * Nummer und Bezeichnung ohne Leerzeichen am Rand, damit „4711 “ nicht als zweite Nummer durchgeht.
     */
    protected function prepareForValidation(): void
    {
        foreach (['cost_unit_number', 'title'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'cost_unit_number' => [
                'required',
                'string',
                'max:255',
                // Einträge im Papierkorb zählen nicht: ihre Nummer darf neu vergeben werden
                Rule::unique('budget_management_cost_units', 'cost_unit_number')
                    ->withoutTrashed()
                    ->ignore($this->route('budgetManagementCostUnit')),
            ],
            'title' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cost_unit_number.unique' => $this->duplicateNumberMessage(
                BudgetManagementCostUnit::class,
                'cost_unit_number',
                'Saving is not possible: the cost unit number :number is already assigned to ":title". Each cost unit number can only exist once.'
            ),
        ];
    }
}
