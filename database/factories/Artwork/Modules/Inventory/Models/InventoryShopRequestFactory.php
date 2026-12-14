<?php

namespace Database\Factories\Artwork\Modules\Inventory\Models;

use Artwork\Modules\Inventory\Enums\InventoryShopRequestStatusEnum;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Artwork\Modules\Inventory\Models\InventoryShopRequest>
 */
class InventoryShopRequestFactory extends Factory
{
    protected $model = InventoryShopRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'organization' => fake()->company(),
            'message' => fake()->sentence(),
            'start_date' => '2027-01-10',
            'end_date' => '2027-01-14',
            'status' => InventoryShopRequestStatusEnum::Open,
        ];
    }

    public function declined(): static
    {
        return $this->state(['status' => InventoryShopRequestStatusEnum::Declined, 'handled_at' => now()]);
    }
}
