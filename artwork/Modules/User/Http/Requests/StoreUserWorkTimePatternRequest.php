<?php

namespace Artwork\Modules\User\Http\Requests;

use Artwork\Modules\User\Models\UserWorkTimePattern;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserWorkTimePatternRequest extends FormRequest
{
    public const WEEKDAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Name ohne Leerzeichen am Rand; Tagessollzeiten "HH:MM:SS" (Zeitfeld mit Sekunden) auf "HH:MM" kürzen.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($this->input('name'))) {
            $normalized['name'] = trim($this->input('name'));
        }

        foreach (self::WEEKDAYS as $day) {
            $value = $this->input($day);
            if (is_string($value) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $value) === 1) {
                $normalized[$day] = substr($value, 0, 5);
            }
        }

        $this->merge($normalized);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $pattern = $this->route('userWorkTimePattern');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('user_work_time_patterns', 'name')
                    ->ignore($pattern instanceof UserWorkTimePattern ? $pattern->id : null),
            ],
            'description' => 'nullable|string|max:500',
            'monday' => 'nullable|date_format:H:i',
            'tuesday' => 'nullable|date_format:H:i',
            'wednesday' => 'nullable|date_format:H:i',
            'thursday' => 'nullable|date_format:H:i',
            'friday' => 'nullable|date_format:H:i',
            'saturday' => 'nullable|date_format:H:i',
            'sunday' => 'nullable|date_format:H:i',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [
            'name.required' => __('Please enter a name for the work time pattern.'),
            'name.unique' => __('A work time pattern with this name already exists.'),
        ];

        foreach (self::WEEKDAYS as $day) {
            $messages[$day . '.date_format'] = __('Please enter the daily target hours as HH:MM, at most 23:59.');
        }

        return $messages;
    }

    /**
     * Geprüfte Daten für das Speichern: Ein geleerter Wochentag (null) bedeutet 0 Stunden, die Spalten
     * sind NOT NULL. Nicht gesendete Wochentage bleiben außen vor (Anlegen: Spaltenvorgabe 00:00,
     * Bearbeiten: bisheriger Wert).
     *
     * @return array<string, mixed>
     */
    public function patternData(): array
    {
        $data = $this->validated();

        foreach (self::WEEKDAYS as $day) {
            if (array_key_exists($day, $data) && $data[$day] === null) {
                $data[$day] = '00:00';
            }
        }

        return $data;
    }
}
