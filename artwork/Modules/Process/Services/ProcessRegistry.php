<?php

namespace Artwork\Modules\Process\Services;

use Artwork\Modules\Process\Contracts\ProcessAction;
use Artwork\Modules\Process\Contracts\ProcessCondition;
use Artwork\Modules\Process\Contracts\ProcessTrigger;

/**
 * Verzeichnis aller Bausteine des Prozessbaukastens. Neue Auslöser, Bedingungen und Aktionen werden im
 * ProcessServiceProvider angemeldet; die Einstellungsseite rendert sie aus definitions() ohne eigene Oberfläche.
 */
class ProcessRegistry
{
    /** @var array<string, ProcessTrigger> */
    private array $triggers = [];

    /** @var array<string, ProcessCondition> */
    private array $conditions = [];

    /** @var array<string, ProcessAction> */
    private array $actions = [];

    public function registerTrigger(ProcessTrigger $trigger): void
    {
        $this->triggers[$trigger->key()] = $trigger;
    }

    public function registerCondition(ProcessCondition $condition): void
    {
        $this->conditions[$condition->key()] = $condition;
    }

    public function registerAction(ProcessAction $action): void
    {
        $this->actions[$action->key()] = $action;
    }

    public function trigger(string $key): ?ProcessTrigger
    {
        return $this->triggers[$key] ?? null;
    }

    public function condition(string $key): ?ProcessCondition
    {
        return $this->conditions[$key] ?? null;
    }

    public function action(string $key): ?ProcessAction
    {
        return $this->actions[$key] ?? null;
    }

    /**
     * Beschreibung aller Bausteine für die Einstellungsseite.
     *
     * @return array{
     *     triggers: array<int, array<string, mixed>>,
     *     conditions: array<int, array<string, mixed>>,
     *     actions: array<int, array<string, mixed>>,
     * }
     */
    public function definitions(): array
    {
        return [
            'triggers' => array_values(array_map(fn (ProcessTrigger $trigger): array => [
                'key' => $trigger->key(),
                'label' => $trigger->label(),
                'condition_keys' => $trigger->conditionKeys(),
                'action_keys' => $trigger->actionKeys(),
            ], $this->triggers)),
            'conditions' => array_values(array_map(fn (ProcessCondition $condition): array => [
                'key' => $condition->key(),
                'label' => $condition->label(),
                'schema' => $condition->parameterSchema(),
            ], $this->conditions)),
            'actions' => array_values(array_map(fn (ProcessAction $action): array => [
                'key' => $action->key(),
                'label' => $action->label(),
                'mode' => $action->mode()->value,
                'schema' => $action->parameterSchema(),
                'rule_options_schema' => $action->ruleOptionsSchema(),
            ], $this->actions)),
        ];
    }
}
