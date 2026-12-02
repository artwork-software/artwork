<?php

namespace App\Jobs;

use Artwork\Modules\Inventory\Services\InventoryImageOptimizationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Ein Block des Hintergrundlaufs „vorhandene Artikelbilder verkleinern“. Reicht sich selbst weiter, bis
 * alle Bilder geprüft sind oder der Lauf abgebrochen wurde.
 */
class OptimizeInventoryArticleImages implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public string $runId, public int $afterId = 0)
    {
    }

    public function handle(InventoryImageOptimizationService $optimizationService): void
    {
        $nextAfterId = $optimizationService->processBlock($this->runId, $this->afterId);

        if ($nextAfterId !== null) {
            self::dispatch($this->runId, $nextAfterId);
        }
    }

    public function failed(): void
    {
        app(InventoryImageOptimizationService::class)->markFailed($this->runId);
    }
}
