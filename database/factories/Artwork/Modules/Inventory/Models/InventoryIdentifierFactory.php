<?php

namespace Database\Factories\Artwork\Modules\Inventory\Models;

use Artwork\Modules\Inventory\Enums\InventoryIdentifierContentModeEnum;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Artwork\Modules\Inventory\Models\InventoryIdentifier>
 */
class InventoryIdentifierFactory extends Factory
{
    protected $model = InventoryIdentifier::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'identifiable_type' => InventoryArticle::class,
            'identifiable_id' => InventoryArticle::factory(),
            'type' => InventoryIdentifierTypeEnum::DataMatrix,
            'value' => fake()->unique()->regexify('[A-HJ-NP-Z2-9]{10}'),
            'content_mode' => InventoryIdentifierContentModeEnum::Plain,
            'is_generated' => true,
        ];
    }

    public function forOwner(InventoryArticle|InventoryDetailedQuantityArticle $owner): static
    {
        return $this->state([
            'identifiable_type' => $owner::class,
            'identifiable_id' => $owner->id,
        ]);
    }

    public function adopted(string $value): static
    {
        return $this->state(['value' => $value, 'is_generated' => false]);
    }

    public function withUrlContent(): static
    {
        return $this->state(['content_mode' => InventoryIdentifierContentModeEnum::Url]);
    }
}
