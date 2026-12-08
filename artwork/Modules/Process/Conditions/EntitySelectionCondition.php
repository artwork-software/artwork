<?php

namespace Artwork\Modules\Process\Conditions;

use Artwork\Modules\Process\Contracts\ProcessCondition;
use Artwork\Modules\Process\Support\ParameterSchema;

/**
 * Bedingung der Form "alle / nur bestimmte Einträge" für ein ID-Feld des Ereignisses.
 */
abstract class EntitySelectionCondition implements ProcessCondition
{
    public const MODE_ALL = 'all';
    public const MODE_SELECTED = 'selected';

    abstract protected function entity(): string;

    abstract protected function contextKey(): string;

    abstract protected function allLabel(): string;

    abstract protected function selectedLabel(): string;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parameterSchema(): array
    {
        return [
            ParameterSchema::select('mode', $this->label(), [
                self::MODE_ALL => $this->allLabel(),
                self::MODE_SELECTED => $this->selectedLabel(),
            ], self::MODE_ALL),
            ParameterSchema::showIf(
                ParameterSchema::entity('ids', $this->selectedLabel(), $this->entity(), true),
                'mode',
                [self::MODE_SELECTED]
            ),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $context
     */
    public function matches(array $params, array $context): bool
    {
        if (($params['mode'] ?? self::MODE_ALL) !== self::MODE_SELECTED) {
            return true;
        }

        $value = $context[$this->contextKey()] ?? null;

        return $value !== null && in_array((int) $value, array_map('intval', $params['ids'] ?? []), true);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, array<int, int>>
     */
    public function referencedEntities(array $params): array
    {
        if (($params['mode'] ?? self::MODE_ALL) !== self::MODE_SELECTED) {
            return [];
        }

        return [$this->entity() => array_map('intval', $params['ids'] ?? [])];
    }
}
