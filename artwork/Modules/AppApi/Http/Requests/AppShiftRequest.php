<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\Shift\Models\Shift;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppShiftRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'day' => ['required', 'date_format:Y-m-d'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'description' => ['nullable', 'string', 'max:1000'],
            'craft_id' => ['required', 'integer', 'exists:crafts,id'],
            // Like the web (ShiftController::updateShift): a shift without event
            // needs a room — without one it drops out of the shift plan.
            'room_id' => [
                Rule::requiredIf(fn (): bool => $this->isShiftWithoutEvent()),
                'nullable',
                'integer',
                'exists:rooms,id',
            ],
            // Moving an existing shift to another project; a new one belongs to the path's project.
            'project_id' => [
                Rule::prohibitedIf(fn (): bool => !$this->route('shift') instanceof Shift),
                'sometimes',
                'integer',
                'exists:projects,id',
            ],
            // The shift's staffing requirements; values below the people
            // already booked are clamped up to the booked count (core rule).
            'qualifications' => ['present', 'array'],
            'qualifications.*.shift_qualification_id' => [
                'required',
                'integer',
                'exists:shift_qualifications,id',
                $this->belongsToTheCraft(...),
            ],
            'qualifications.*.value' => ['required', 'integer', 'min:0', 'max:99'],
        ];
    }

    /**
     * The web shift dialog (AddShiftModal) offers the chosen craft's functions
     * plus, when editing, the slots the shift already has — nothing else.
     */
    private function belongsToTheCraft(string $attribute, mixed $value, Closure $fail): void
    {
        // craft_id als Liste scheitert schon an seiner eigenen Regel; find() gäbe dafür eine Collection zurück
        $craftId = $this->input('craft_id');
        $craft = is_numeric($craftId) ? Craft::query()->find((int) $craftId) : null;
        $allowed = $craft?->qualifications()->pluck('shift_qualifications.id')->all() ?? [];
        $shift = $this->route('shift');
        if ($shift instanceof Shift) {
            $allowed = [...$allowed, ...$shift->shiftsQualifications()->pluck('shift_qualification_id')->all()];
        }

        if (!in_array((int) $value, array_map('intval', $allowed), true)) {
            $fail(__('This function does not belong to the chosen craft.'));
        }
    }

    /**
     * New shifts from the app never belong to an event (store); on update the
     * bound shift decides.
     */
    private function isShiftWithoutEvent(): bool
    {
        $shift = $this->route('shift');

        return !$shift instanceof Shift || $shift->event_id === null;
    }
}
