<?php

namespace Artwork\Modules\Event\Http\Requests;

use Artwork\Core\Validation\Rules\HexColorRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateEventStatusRequest extends FormRequest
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
     * Statusnamen sind eindeutig.
     *
     * @return array<int, mixed>
     */
    private function uniqueNameRules(): array
    {
        return [Rule::unique('event_statuses', 'name')];
    }
}
