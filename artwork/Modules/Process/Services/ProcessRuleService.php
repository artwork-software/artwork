<?php

namespace Artwork\Modules\Process\Services;

use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Process\Models\ProcessRule;
use Artwork\Modules\Process\Support\ParameterSchema;
use Artwork\Modules\Room\Models\Room;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Verwaltet die Regeln und hält die aktiven, vollständigen Regeln im Cache: im Speicherpfad eines Termins
 * und beim Öffnen des Terminfensters läuft dafür keine Datenbankabfrage.
 */
class ProcessRuleService
{
    public const CACHE_KEY = 'process.rules.active.v1';

    public function __construct(private readonly ProcessRegistry $registry)
    {
    }

    /**
     * @return Collection<int, ProcessRule>
     */
    public function all(): Collection
    {
        return ProcessRule::query()->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Aktive, vollständige Regeln eines Auslösers in Reihenfolge.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeRules(string $trigger): array
    {
        $rules = Cache::rememberForever(self::CACHE_KEY, function (): array {
            return $this->all()
                ->filter(fn (ProcessRule $rule): bool => $rule->is_active && !$this->isIncomplete($rule))
                ->map(fn (ProcessRule $rule): array => $this->toArray($rule))
                ->values()
                ->all();
        });

        return array_values(array_filter($rules, fn (array $rule): bool => $rule['trigger'] === $trigger));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function activeRule(string $trigger, int $ruleId): ?array
    {
        foreach ($this->activeRules($trigger) as $rule) {
            if ($rule['id'] === $ruleId) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Regeln, deren Bedingungen zum Ereignis passen.
     *
     * @param array<string, mixed> $context
     * @return array<int, array<string, mixed>>
     */
    public function matchingRules(string $trigger, array $context): array
    {
        return array_values(array_filter(
            $this->activeRules($trigger),
            fn (array $rule): bool => $this->conditionsMatch($rule['conditions'], $context)
        ));
    }

    /**
     * @param array<int, array{type: string, params: array<string, mixed>}> $conditions
     * @param array<string, mixed> $context
     */
    public function conditionsMatch(array $conditions, array $context): bool
    {
        foreach ($conditions as $condition) {
            $block = $this->registry->condition($condition['type']);
            if ($block === null || !$block->matches($condition['params'] ?? [], $context)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $definition geprüft durch ProcessDefinitionValidator
     */
    public function create(array $definition): ProcessRule
    {
        $definition['position'] = (int) ProcessRule::query()->max('position') + 1;
        $rule = ProcessRule::query()->create($definition);
        $this->flushCache();

        return $rule;
    }

    /**
     * @param array<string, mixed> $definition
     */
    public function update(ProcessRule $rule, array $definition): ProcessRule
    {
        $rule->update($definition);
        $this->flushCache();

        return $rule;
    }

    /**
     * Kopie einer Regel: steht am Ende der Liste und ist inaktiv, bis sie angepasst und eingeschaltet wird.
     */
    public function duplicate(ProcessRule $rule, string $name): ProcessRule
    {
        return $this->create([
            'name' => mb_substr($name, 0, 255),
            'trigger' => $rule->getAttribute('trigger'),
            'is_active' => false,
            'conditions' => $rule->getAttribute('conditions') ?? [],
            'actions' => $rule->getAttribute('actions') ?? [],
            'options' => $rule->getAttribute('options') ?? [],
        ]);
    }

    public function delete(ProcessRule $rule): void
    {
        $rule->delete();
        $this->flushCache();
    }

    /**
     * @param array<int, int> $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        foreach (array_values($orderedIds) as $position => $id) {
            ProcessRule::query()->whereKey($id)->update(['position' => $position + 1]);
        }
        $this->flushCache();
    }

    public function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function isIncomplete(ProcessRule $rule): bool
    {
        return $this->missingReferences($rule->conditions ?? [], $rule->actions ?? []) !== []
            || $this->registry->trigger($rule->trigger) === null;
    }

    /**
     * Verweise auf Räume, Termintypen oder Status, die es nicht (mehr) gibt.
     *
     * @param array<int, array{type: string, params: array<string, mixed>}> $conditions
     * @param array<int, array{type: string, params: array<string, mixed>}> $actions
     * @return array<string, array<int, int>> Entität → fehlende IDs
     */
    public function missingReferences(array $conditions, array $actions): array
    {
        $referenced = [];
        foreach ($conditions as $condition) {
            $block = $this->registry->condition($condition['type']);
            if ($block === null) {
                return ['block' => [0]];
            }
            $referenced = array_merge_recursive($referenced, $block->referencedEntities($condition['params'] ?? []));
        }
        foreach ($actions as $action) {
            $block = $this->registry->action($action['type']);
            if ($block === null) {
                return ['block' => [0]];
            }
            $referenced = array_merge_recursive($referenced, $block->referencedEntities($action['params'] ?? []));
        }

        $models = [
            ParameterSchema::ENTITY_ROOM => Room::class,
            ParameterSchema::ENTITY_EVENT_TYPE => EventType::class,
            ParameterSchema::ENTITY_EVENT_STATUS => EventStatus::class,
        ];
        $missing = [];
        foreach ($referenced as $entity => $ids) {
            $ids = array_values(array_unique(array_map('intval', $ids)));
            $existing = $models[$entity]::query()->whereIn('id', $ids)->pluck('id')->map('intval')->all();
            $gone = array_values(array_diff($ids, $existing));
            if ($gone !== []) {
                $missing[$entity] = $gone;
            }
        }

        return $missing;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(ProcessRule $rule): array
    {
        return [
            'id' => (int) $rule->id,
            'name' => $rule->name,
            'trigger' => $rule->trigger,
            'is_active' => (bool) $rule->is_active,
            'position' => (int) $rule->position,
            'conditions' => $rule->conditions ?? [],
            'actions' => $rule->actions ?? [],
            'options' => $rule->options ?? [],
        ];
    }
}
