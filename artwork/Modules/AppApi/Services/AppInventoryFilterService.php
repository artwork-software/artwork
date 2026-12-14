<?php

namespace Artwork\Modules\AppApi\Services;

use Artwork\Modules\AppApi\Enums\InventoryEditorPropertyType;
use Artwork\Modules\AppApi\Enums\InventoryFilterOperator;
use Artwork\Modules\AppApi\Support\InventoryPropertyFilters;
use Artwork\Modules\Inventory\Models\InventoryArticleFilterPreset;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Inventory\Models\InventoryTagGroup;
use Artwork\Modules\Inventory\Repositories\InventoryPropertyRepository;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Collection;

/**
 * The web's inventory filter for the app: statuses, the filterable properties of a category with the
 * web's operators, tags by group, and the user's saved filters.
 */
class AppInventoryFilterService
{
    public function __construct(private readonly InventoryPropertyRepository $properties)
    {
    }

    /**
     * @return array{
     *     statuses: list<array<string, mixed>>,
     *     properties: list<array<string, mixed>>,
     *     tag_groups: list<array<string, mixed>>,
     * }
     */
    public function options(?InventoryCategory $category, ?InventorySubCategory $subCategory): array
    {
        return [
            'statuses' => InventoryArticleStatus::query()
                ->orderBy('order')
                ->get()
                ->map(static fn (InventoryArticleStatus $status): array => [
                    'id' => $status->id,
                    'name' => $status->name,
                    'color' => $status->color,
                    'is_default' => (bool) $status->default,
                ])
                ->values()
                ->all(),
            'properties' => $this->properties->filterableFor($category, $subCategory)
                ->reject(static fn (InventoryArticleProperties $property): bool => $property->type === 'file')
                ->map(static function (InventoryArticleProperties $property): array {
                    $type = InventoryEditorPropertyType::fromStored($property->type);

                    return [
                        'id' => $property->id,
                        'name' => $property->name,
                        'type' => $type->value,
                        'select_values' => array_values(array_map('strval', $property->select_values ?? [])),
                        'operators' => array_map(
                            static fn (InventoryFilterOperator $operator): string => $operator->value,
                            InventoryFilterOperator::forType($type),
                        ),
                    ];
                })
                ->values()
                ->all(),
            'tag_groups' => $this->tagGroups(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function presets(User $user): array
    {
        return InventoryArticleFilterPreset::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (InventoryArticleFilterPreset $preset): array => $this->preset($preset))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function preset(InventoryArticleFilterPreset $preset): array
    {
        return [
            'id' => $preset->id,
            'name' => $preset->name,
            'is_default' => $preset->is_default,
            'category_id' => $preset->inventory_category_id,
            'subcategory_id' => $preset->inventory_sub_category_id,
            'filters' => InventoryPropertyFilters::normalize($preset->filters ?? []),
            'tag_ids' => InventoryPropertyFilters::tagIds($preset->tag_ids ?? []),
        ];
    }

    /**
     * The groups in their order, then the tags without a group (a group without id and name).
     *
     * @return list<array{id: int|null, name: string|null, tags: list<array<string, mixed>>}>
     */
    private function tagGroups(): array
    {
        $groups = InventoryTagGroup::query()
            ->with(['tags' => static fn ($query) => $query->orderBy('position')])
            ->orderBy('position')
            ->get()
            ->map(fn (InventoryTagGroup $group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'tags' => $this->tags($group->tags),
            ]);
        $ungrouped = InventoryTag::query()->whereNull('inventory_tag_group_id')->orderBy('position')->get();

        return $groups
            ->push(['id' => null, 'name' => null, 'tags' => $this->tags($ungrouped)])
            ->filter(static fn (array $group): bool => $group['tags'] !== [])
            ->values()
            ->all();
    }

    /**
     * @param Collection<int, InventoryTag> $tags
     * @return list<array{id: int, name: string, color: string|null}>
     */
    private function tags(Collection $tags): array
    {
        return $tags
            ->map(static fn (InventoryTag $tag): array => [
                'id' => $tag->id,
                'name' => $tag->name,
                'color' => $tag->color,
            ])
            ->values()
            ->all();
    }
}
