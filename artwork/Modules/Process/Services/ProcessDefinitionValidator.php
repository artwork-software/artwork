<?php

namespace Artwork\Modules\Process\Services;

use Artwork\Modules\Process\Support\ParameterSchemaValidator;

/**
 * Prüft WENN und DANN einer Regel gegen die angemeldeten Bausteine und liefert die bereinigte Definition.
 */
class ProcessDefinitionValidator
{
    public const MAX_ACTIONS = 20;

    public function __construct(
        private readonly ProcessRegistry $registry,
        private readonly ParameterSchemaValidator $schemaValidator,
        private readonly ProcessRuleService $processRuleService,
    ) {
    }

    /**
     * @param array<int, mixed> $conditions
     * @param array<int, mixed> $actions
     * @param array<string, mixed> $options
     * @return array{
     *     conditions: array<int, array{type: string, params: array<string, mixed>}>,
     *     actions: array<int, array{type: string, params: array<string, mixed>}>,
     *     options: array<string, mixed>,
     *     errors: array<string, string>,
     * }
     */
    //phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
    public function validate(string $triggerKey, array $conditions, array $actions, array $options): array
    {
        $errors = [];
        $cleanConditions = [];
        $cleanActions = [];
        $cleanOptions = [];

        $trigger = $this->registry->trigger($triggerKey);
        if ($trigger === null) {
            return [
                'conditions' => [],
                'actions' => [],
                'options' => [],
                'errors' => ['trigger' => __('Unknown trigger.')],
            ];
        }

        $seen = [];
        foreach (array_values($conditions) as $index => $condition) {
            $type = (string) ($condition['type'] ?? '');
            $block = $this->registry->condition($type);
            if ($block === null || !in_array($type, $trigger->conditionKeys(), true) || isset($seen[$type])) {
                $errors["conditions.$index.type"] = __('This condition does not fit the trigger.');
                continue;
            }
            $seen[$type] = true;
            $result = $this->schemaValidator->validate($block->parameterSchema(), (array) ($condition['params'] ?? []));
            foreach ($result['errors'] as $key => $message) {
                $errors["conditions.$index.params.$key"] = $message;
            }
            $cleanConditions[] = ['type' => $type, 'params' => $result['values']];
        }

        if ($actions === []) {
            $errors['actions'] = __('Add at least one action.');
        }
        if (count($actions) > self::MAX_ACTIONS) {
            $errors['actions'] = __('A rule can have at most :max actions.', ['max' => self::MAX_ACTIONS]);
        }

        $optionSchema = [];
        foreach (array_values($actions) as $index => $action) {
            $type = (string) ($action['type'] ?? '');
            $block = $this->registry->action($type);
            if ($block === null || !in_array($type, $trigger->actionKeys(), true)) {
                $errors["actions.$index.type"] = __('This action does not fit the trigger.');
                continue;
            }
            $result = $this->schemaValidator->validate($block->parameterSchema(), (array) ($action['params'] ?? []));
            foreach ($result['errors'] as $key => $message) {
                $errors["actions.$index.params.$key"] = $message;
            }
            $cleanActions[] = ['type' => $type, 'params' => $result['values']];
            foreach ($block->ruleOptionsSchema() as $field) {
                $optionSchema[$field['key']] = $field;
            }
        }

        $optionResult = $this->schemaValidator->validate(array_values($optionSchema), $options);
        foreach ($optionResult['errors'] as $key => $message) {
            $errors["options.$key"] = $message;
        }
        $cleanOptions = $optionResult['values'];

        if ($errors === [] && $this->processRuleService->missingReferences($cleanConditions, $cleanActions) !== []) {
            $errors['references'] = __('The rule refers to a room, event type or status that no longer exists.');
        }

        return [
            'conditions' => $cleanConditions,
            'actions' => $cleanActions,
            'options' => $cleanOptions,
            'errors' => $errors,
        ];
    }
}
