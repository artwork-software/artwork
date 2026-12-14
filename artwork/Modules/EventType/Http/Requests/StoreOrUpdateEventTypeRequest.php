<?php

namespace Artwork\Modules\EventType\Http\Requests;

use Artwork\Core\Validation\Rules\HexColorRule;
use Artwork\Modules\EventType\Models\EventType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrUpdateEventTypeRequest extends FormRequest
{
    public const VERIFICATION_MODES = ['none', 'specific', 'any', 'all'];

    /**
     * Rechteprüfung liegt auf der Routengruppe (can:change event settings).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Namen und Kürzel ohne Leerzeichen am Rand prüfen und speichern.
     */
    protected function prepareForValidation(): void
    {
        foreach (['name', 'abbreviation'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $requiredOnCreate = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$requiredOnCreate, 'string', 'max:255', ...$this->uniqueNameRules()],
            'hex_code' => ['nullable', 'string', 'max:255', new HexColorRule()],
            'abbreviation' => [$requiredOnCreate, 'required', 'string', 'max:255'],
            'project_mandatory' => ['nullable', 'boolean'],
            'individual_name' => ['nullable', 'boolean'],
            'relevant_for_project_period' => ['nullable', 'boolean'],
            'highlight_color' => ['nullable', 'boolean'],
            'use_as_budget_deadline' => ['nullable', 'boolean'],
            'verification_mode' => ['sometimes', 'nullable', 'string', 'max:255', Rule::in(self::VERIFICATION_MODES)],
            'specific_verifier_id' => ['nullable', 'integer', 'exists:users,id'],
            'users' => ['nullable', 'array'],
            'users.*.id' => ['required', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Please enter a name for the event type.'),
            'name.unique' => __('An event type with this name already exists.'),
            'abbreviation.required' => __('Please enter an abbreviation for the event type.'),
        ];
    }

    /**
     * Eindeutigkeit nur prüfen, wenn der Name neu ist oder geändert wird: bestehende Dubletten
     * bleiben bearbeitbar.
     *
     * @return array<int, mixed>
     */
    private function uniqueNameRules(): array
    {
        $eventType = $this->route('event_type');
        $name = $this->input('name');

        if (
            $eventType instanceof EventType
            && is_string($name)
            && mb_strtolower($name) === mb_strtolower(trim((string) $eventType->name))
        ) {
            return [];
        }

        return [Rule::unique('event_types', 'name')->ignore($eventType instanceof EventType ? $eventType->id : null)];
    }
}
