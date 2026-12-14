<?php

namespace Artwork\Modules\Budget\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBudgetManagementAccountRequest extends FormRequest
{
    /**
     * Nummer und Bezeichnung ohne Leerzeichen am Rand, damit „4711 “ nicht als zweite Nummer durchgeht.
     */
    protected function prepareForValidation(): void
    {
        foreach (['account_number', 'title'] as $key) {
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
            'account_number' => [
                'required',
                'string',
                'max:255',
                // Einträge im Papierkorb zählen nicht: ihre Nummer darf neu vergeben werden
                Rule::unique('budget_management_accounts', 'account_number')
                    ->withoutTrashed()
                    ->ignore($this->route('budgetManagementAccount')),
            ],
            'title' => ['required', 'string', 'max:255'],
            'is_account_for_revenue' => ['boolean'],
        ];
    }
}
