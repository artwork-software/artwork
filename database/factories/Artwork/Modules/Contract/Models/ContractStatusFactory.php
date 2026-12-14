<?php

namespace Database\Factories\Artwork\Modules\Contract\Models;

use Artwork\Modules\Contract\Models\ContractStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContractStatus>
 */
class ContractStatusFactory extends Factory
{
    protected $model = ContractStatus::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true),
            'color' => null,
        ];
    }
}
