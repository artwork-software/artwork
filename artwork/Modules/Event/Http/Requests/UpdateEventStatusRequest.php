<?php

namespace Artwork\Modules\Event\Http\Requests;

use Artwork\Core\Validation\Rules\HexColorRule;
use Artwork\Modules\Event\Models\EventStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEventStatusRequest extends FormRequest
{
    /**
     * Rechteprüfung liegt auf der Routengruppe (can:change event settings).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Namen ohne Leerzeichen am Rand prüfen und speichern.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id' => 'required|exists:event_statuses,id',
            'name' => ['required', 'string', 'max:255', ...$this->uniqueNameRules()],
            'color' => ['required', 'string', 'max:255', new HexColorRule()],
            'default' => 'required|boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Please enter a name for the event status.'),
            'name.unique' => __('An event status with this name already exists.'),
        ];
    }

    /**
     * Eindeutigkeit nur prüfen, wenn der Name geändert wird: bestehende Dubletten bleiben bearbeitbar.
     *
     * @return array<int, mixed>
     */
    private function uniqueNameRules(): array
    {
        $eventStatus = $this->route('eventStatus');
        $name = $this->input('name');

        if (
            $eventStatus instanceof EventStatus
            && is_string($name)
            && mb_strtolower($name) === mb_strtolower(trim((string) $eventStatus->name))
        ) {
            return [];
        }

        return [
            Rule::unique('event_statuses', 'name')
                ->ignore($eventStatus instanceof EventStatus ? $eventStatus->id : null),
        ];
    }
}
