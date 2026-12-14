<?php

namespace Database\Factories\Artwork\Modules\Project\Models;

use Artwork\Modules\Project\Models\BudgetDeadlineExportTemplate;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BudgetDeadlineExportTemplate>
 */
class BudgetDeadlineExportTemplateFactory extends Factory
{
    protected $model = BudgetDeadlineExportTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Template ' . $this->faker->unique()->word(),
            'is_detailed' => false,
            'columns' => ['cost_center', 'project_name', 'forecast_costs'],
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'created_by' => User::factory(),
        ];
    }
}
