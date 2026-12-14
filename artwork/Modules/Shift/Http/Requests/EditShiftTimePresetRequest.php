<?php

namespace Artwork\Modules\Shift\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EditShiftTimePresetRequest extends FormRequest
{
    /** Uhrzeit als HH:MM, optional mit Sekunden (sonst scheitert das Speichern erst in der Datenbank) */
    private const TIME_PATTERN = 'regex:/^([01]\\d|2[0-3]):[0-5]\\d(:[0-5]\\d)?$/';

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'string|max:255|required',
            'break_time' => 'integer|required|min:0|max:1440',
            'id' => 'integer|required|exists:shift_time_presets,id',
            'start_time' => ['required', 'string', self::TIME_PATTERN],
            'end_time' => ['required', 'string', self::TIME_PATTERN],
        ];
    }
}
