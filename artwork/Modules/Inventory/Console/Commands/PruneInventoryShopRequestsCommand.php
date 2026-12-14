<?php

namespace Artwork\Modules\Inventory\Console\Commands;

use Artwork\Modules\Inventory\Services\InventoryShopRequestService;
use Illuminate\Console\Command;

class PruneInventoryShopRequestsCommand extends Command
{
    protected $signature = 'inventory:prune-shop-requests';

    protected $description = 'Delete handled shop requests and their contact data after the retention period';

    public function handle(InventoryShopRequestService $requestService): int
    {
        $deleted = $requestService->pruneHandled();

        $this->info("Deleted {$deleted} handled shop request(s).");

        return self::SUCCESS;
    }
}
