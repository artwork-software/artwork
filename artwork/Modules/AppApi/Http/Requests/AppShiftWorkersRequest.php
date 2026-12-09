<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The staffing picker: a name filter, one function of the shift, and only people free at its time. */
class AppShiftWorkersRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'shift_qualification_id' => ['nullable', 'integer', 'exists:shift_qualifications,id'],
            'free_only' => ['nullable', 'boolean'],
        ];
    }

    public function search(): string
    {
        return trim((string) $this->input('q', ''));
    }

    public function qualificationId(): ?int
    {
        return $this->filled('shift_qualification_id') ? $this->integer('shift_qualification_id') : null;
    }

    public function freeOnly(): bool
    {
        return $this->boolean('free_only');
    }
}
