<?php

namespace Artwork\Modules\Inventory\Console\Commands;

use Artwork\Modules\Inventory\Services\InventoryImageOptimizationService;
use Illuminate\Console\Command;

/**
 * Startet den Hintergrundlauf, der alle noch nicht geprüften Artikelbilder optimiert. Läuft bei jedem
 * `artwork:update`: Ohne offene Bilder oder bei laufendem Lauf passiert nichts, ein stehen gebliebener
 * Lauf wird fortgesetzt.
 */
class OptimizeInventoryArticleImagesCommand extends Command
{
    protected $signature = 'artwork:inventory:optimize-article-images';

    protected $description = 'Optimize all inventory article images that have not been checked yet (queued run)';

    public function handle(InventoryImageOptimizationService $optimizationService): int
    {
        if ($optimizationService->keepsOriginals()) {
            $this->info('Original article images are kept (inventory setting); nothing to do.');

            return self::SUCCESS;
        }

        $remaining = $optimizationService->status()['remaining'];

        if ($remaining === 0) {
            $this->info('All article images are optimized; nothing to do.');

            return self::SUCCESS;
        }

        $blocker = $optimizationService->blocker();

        if ($blocker === 'tools') {
            $this->warn(
                "{$remaining} article images are waiting to be optimized, but Imagick or one of the programs "
                . 'jpegoptim, pngquant and optipng is missing. Install them; the next update starts the run.'
            );

            return self::SUCCESS;
        }

        if ($blocker === 'sync') {
            $this->warn(
                "{$remaining} article images are waiting to be optimized, but QUEUE_CONNECTION is \"sync\". "
                . 'The run needs a queue worker (e.g. "database" or "redis"); the next update starts it.'
            );

            return self::SUCCESS;
        }

        if (!$optimizationService->start()) {
            $this->info('The article image optimization is already running.');

            return self::SUCCESS;
        }

        $this->info("Article image optimization started for {$remaining} images.");

        return self::SUCCESS;
    }
}
