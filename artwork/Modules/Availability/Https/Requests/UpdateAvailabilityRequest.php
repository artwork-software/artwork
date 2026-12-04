<?php

namespace Artwork\Modules\Availability\Https\Requests;

use Artwork\Modules\Vacation\Rules\MaxSeriesLength;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @property mixed $id
 * @property mixed $start_time
 * @property mixed $end_time
 * @property mixed $date
 * @property mixed $full_day
 * @property mixed $comment
 * @property mixed $is_series
 * @property mixed $series_repeat
 * @property mixed $series_repeat_until
 * @property mixed $type
 * @property mixed $type_before_update
 */
class UpdateAvailabilityRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id' => 'required|integer|exists:availabilities,id',
            'start_time' => 'nullable|date_format:H:i,H:i:s',
            'end_time' => 'nullable|date_format:H:i,H:i:s',
            'date' => 'required|date',
            'full_day' => 'nullable|boolean',
            'comment' => 'nullable|string|max:100',
            'is_series' => 'nullable|boolean',
            // Wechsel zur Abwesenheit legt eine Serie an: gleiche Grenzen wie CreateVacationRequest
            'series_repeat' => [
                Rule::requiredIf(fn (): bool => $this->boolean('is_series')),
                'nullable',
                'string',
                'in:daily,weekly',
            ],
            'series_repeat_until' => [
                Rule::requiredIf(fn (): bool => $this->boolean('is_series')),
                'nullable',
                'date',
                'after_or_equal:date',
                new MaxSeriesLength(),
            ],
            'type' => 'required|string',
            'type_before_update' => 'required|string',
        ];
    }
}
