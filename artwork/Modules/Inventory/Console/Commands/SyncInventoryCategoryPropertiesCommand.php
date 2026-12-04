<?php

namespace Artwork\Modules\Inventory\Console\Commands;

use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Services\InventoryCategorySchemaService;
use Illuminate\Console\Command;

class SyncInventoryCategoryPropertiesCommand extends Command
{
    protected $signature = 'artwork:inventory:sync-category-properties';

    protected $description = 'Adds the properties of each inventory category and sub-category to the articles '
        . 'that do not have them yet (empty value) and drops sub-category assignments the category already '
        . 'covers. Existing values are never changed.';

    public function handle(InventoryCategorySchemaService $schemaService): int
    {
        $added = 0;
        $redundant = 0;

        InventoryCategory::query()->chunkById(
            50,
            function ($categories) use ($schemaService, &$added, &$redundant): void {
                foreach ($categories as $category) {
                    $redundant += $schemaService->removeRedundantSubCategoryAssignments($category);
                    $added += $schemaService->addMissingPropertiesToArticles($category);
                }
            }
        );

        $this->info("Removed {$redundant} sub-category assignments already covered by their category.");
        $this->info("Added {$added} missing property fields to inventory articles.");

        return self::SUCCESS;
    }
}
