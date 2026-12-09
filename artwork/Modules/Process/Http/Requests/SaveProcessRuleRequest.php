<?php

namespace Artwork\Modules\Process\Http\Requests;

use Artwork\Modules\Process\Services\ProcessDefinitionValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveProcessRuleRequest extends FormRequest
{
    /** @var array<string, mixed> */
    private array $definition = [];

    /**
     * Zugriff regelt die Routen-Middleware `can:change tool settings`.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'trigger' => ['required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'conditions' => ['present', 'array'],
            'conditions.*.type' => ['required', 'string'],
            'conditions.*.params' => ['nullable', 'array'],
            'actions' => ['present', 'array'],
            'actions.*.type' => ['required', 'string'],
            'actions.*.params' => ['nullable', 'array'],
            'options' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $result = app(ProcessDefinitionValidator::class)->validate(
                    (string) $this->input('trigger'),
                    (array) $this->input('conditions', []),
                    (array) $this->input('actions', []),
                    (array) $this->input('options', []),
                );
                foreach ($result['errors'] as $key => $message) {
                    $validator->errors()->add($key, $message);
                }
                $this->definition = [
                    'name' => trim((string) $this->input('name')),
                    'trigger' => (string) $this->input('trigger'),
                    'is_active' => $this->boolean('is_active', true),
                    'conditions' => $result['conditions'],
                    'actions' => $result['actions'],
                    'options' => $result['options'],
                ];
            },
        ];
    }

    /**
     * Geprüfte und bereinigte Regel.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return $this->definition;
    }
}
