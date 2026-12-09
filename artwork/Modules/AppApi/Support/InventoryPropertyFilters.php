<?php

namespace Artwork\Modules\AppApi\Support;

use Artwork\Modules\AppApi\Enums\InventoryFilterOperator;
use Illuminate\Validation\Rule;

/**
 * Property filters of the inventory in the shape InventoryArticleRepository::applyFilters reads, from
 * validated app input or from a saved web preset.
 */
final class InventoryPropertyFilters
{
    /**
     * Validation rules for a `filters` list and a `tag_ids` list in a request.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'filters' => ['nullable', 'array', 'max:50'],
            'filters.*.property_id' => ['required', 'integer', 'exists:inventory_article_properties,id'],
            'filters.*.operator' => ['required', 'string', Rule::enum(InventoryFilterOperator::class)],
            'filters.*.value' => ['nullable', 'string', 'max:255'],
            'tag_ids' => ['nullable', 'array', 'max:100'],
            'tag_ids.*' => ['integer', 'exists:inventory_tags,id'],
        ];
    }

    /**
     * Filters from input that passed rules(), or from a stored preset; entries without a property or
     * with an operator core does not know are dropped, values become strings.
     *
     * @param array<mixed> $filters
     * @return list<array{property_id: int, operator: string, value: string|null}>
     */
    public static function normalize(array $filters): array
    {
        $normalized = [];
        foreach ($filters as $filter) {
            if (!is_array($filter) || !is_numeric($filter['property_id'] ?? null)) {
                continue;
            }
            $operator = InventoryFilterOperator::tryFrom((string) ($filter['operator'] ?? 'like'));
            $value = $filter['value'] ?? null;
            if ($operator === null || $value === false) {
                continue;
            }
            $normalized[] = [
                'property_id' => (int) $filter['property_id'],
                'operator' => $operator->value,
                'value' => match (true) {
                    $value === true => '1',
                    is_scalar($value) => (string) $value,
                    default => null,
                },
            ];
        }

        return $normalized;
    }

    /**
     * @param array<mixed> $tagIds
     * @return list<int>
     */
    public static function tagIds(array $tagIds): array
    {
        return array_values(array_filter(
            array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $tagIds),
            static fn (int $id): bool => $id > 0,
        ));
    }
}
