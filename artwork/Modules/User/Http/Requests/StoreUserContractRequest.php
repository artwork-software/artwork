<?php

namespace Artwork\Modules\User\Http\Requests;

use Artwork\Modules\User\Models\UserContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserContractRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Ganzzahlige Zielwerte mit NOT-NULL-Spalte und Vorgabe 0: Ein geleertes Feld bedeutet 0.
     */
    public const ZERO_WHEN_EMPTY = [
        'free_sundays_sat_mon_per_half',
        'free_sundays_and_saturdays_per_season',
        'free_sundays_per_calendar_year',
        'one_and_half_day_combinations',
        'annual_vacation_days',
    ];

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $contract = $this->route('userContract');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('user_contracts', 'name')
                    ->ignore($contract instanceof UserContract ? $contract->id : null),
            ],
            'free_full_days_per_week' => 'required|integer|min:0|max:7',
            'free_half_days_per_week' => 'required|integer|min:0|max:14',
            'special_day_rule_active' => 'boolean',
            'compensation_period' => 'required|integer|min:0|max:3650',
            'use_three_month_average_for_target_reduction' => 'boolean',
            'description' => 'nullable|string|max:1000',
            'free_sundays_per_season' => 'required|integer|min:0|max:366',
            // Spalte decimal(5,2): größere Werte würden beim Speichern scheitern
            'days_off_first_26_weeks' => 'required|numeric|min:0|max:182',
            // Spielzeitbezogene Infodaten (DP-18)
            'free_sundays_per_season_active' => 'boolean',
            'days_off_first_26_weeks_active' => 'boolean',
            'free_sundays_sat_mon_per_half' => 'nullable|integer|min:0|max:366',
            'free_sundays_sat_mon_per_half_active' => 'boolean',
            'free_sundays_and_saturdays_per_season' => 'nullable|integer|min:0|max:366',
            'free_sundays_and_saturdays_per_season_active' => 'boolean',
            'free_sundays_per_calendar_year' => 'nullable|integer|min:0|max:366',
            'free_sundays_per_calendar_year_active' => 'boolean',
            'one_and_half_day_combinations' => 'nullable|integer|min:0|max:366',
            'one_and_half_day_combinations_active' => 'boolean',
            'annual_vacation_days' => 'nullable|integer|min:0|max:366',
            // Überstunden-Regel (Vorgabe für die Zuweisung am User)
            'overtime_rule_active' => 'boolean',
            'overtime_compensation_period' => 'nullable|integer|min:1|max:3650',
            // Einheit der Frist: Tage (Standard) oder Kalenderwochen nach der Entstehungswoche
            'overtime_compensation_period_unit' => 'nullable|string|in:days,calendar_weeks',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Please enter a name for the contract template.'),
            'name.unique' => __('A contract template with this name already exists.'),
        ];
    }

    /**
     * Geprüfte Daten für das Speichern: geleerte Zielwerte (null) werden 0, weil die Spalten NOT NULL sind.
     *
     * @return array<string, mixed>
     */
    public function contractData(): array
    {
        $data = $this->validated();

        foreach (self::ZERO_WHEN_EMPTY as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = 0;
            }
        }
        unset($data['id']);

        return $data;
    }
}
