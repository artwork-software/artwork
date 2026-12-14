<?php

namespace Tests\Feature\Modules\Budget;

use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\BudgetCacheService;
use Artwork\Modules\Project\Models\Project;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Spalten, die noch den technischen Standardnamen tragen, bekommen den deutschen Namen.
 */
final class RenameDefaultNamedBudgetColumnsMigrationTest extends FeatureTestCase
{
    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_14_103939_rename_default_named_budget_columns.php'))->up();
    }

    #[Test]
    public function untouched_default_names_are_translated_and_custom_names_stay(): void
    {
        $project = Project::factory()->create();
        $table = Table::factory()->create(['project_id' => $project->id, 'is_template' => false]);
        $column = fn (string $type, string $name): Column => Column::factory()->create([
            'table_id' => $table->id,
            'type' => $type,
            'name' => $name,
        ]);
        $empty = $column('empty', 'empty');
        $difference = $column('difference', 'difference');
        $sum = $column('sum', 'sum');
        $renamedByHand = $column('difference', 'Abweichung zum Plan');
        // Eine Wertspalte, die jemand bewusst "sum" genannt hat, ist kein Standardname
        $valueColumnCalledSum = $column('empty', 'sum');
        $cache = app(BudgetCacheService::class);
        $cache->setBudgetPayload($project->id, ['table' => 'alt']);

        $this->runMigration();

        $this->assertSame('Leer', $empty->fresh()->name);
        $this->assertSame('Differenz', $difference->fresh()->name);
        $this->assertSame('Summe', $sum->fresh()->name);
        $this->assertSame('Abweichung zum Plan', $renamedByHand->fresh()->name);
        $this->assertSame('sum', $valueColumnCalledSum->fresh()->name);
        $this->assertSame(['empty', 'difference', 'sum'], [
            $empty->fresh()->type,
            $difference->fresh()->type,
            $sum->fresh()->type,
        ]);
        $this->assertNull($cache->getBudgetPayload($project->id));
    }

    #[Test]
    public function running_it_without_affected_columns_changes_nothing(): void
    {
        $table = Table::factory()->create(['is_template' => false]);
        $column = Column::factory()->create(['table_id' => $table->id, 'type' => 'empty', 'name' => 'Plan 2026']);

        $this->runMigration();

        $this->assertSame('Plan 2026', $column->fresh()->name);
    }
}
