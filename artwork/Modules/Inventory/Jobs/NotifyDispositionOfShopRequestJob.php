<?php

namespace Artwork\Modules\Inventory\Jobs;

use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Services\InventoryShopRequestService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Benachrichtigt die Disposition über eine neue Shop-Anfrage. Im Hintergrund, damit das Absenden im Shop
 * nicht auf die Benachrichtigung aller Empfänger*innen wartet.
 */
class NotifyDispositionOfShopRequestJob implements ShouldQueueAfterCommit
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 300];

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly InventoryShopRequest $shopRequest)
    {
    }

    public function handle(InventoryShopRequestService $requestService): void
    {
        $requestService->notifyDisposition($this->shopRequest);
    }
}
