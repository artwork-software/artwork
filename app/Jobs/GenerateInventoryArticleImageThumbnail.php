<?php

namespace App\Jobs;

use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Models\InventoryArticleImage;
use Artwork\Modules\Inventory\Services\InventoryArticleImageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class GenerateInventoryArticleImageThumbnail implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    /**
     * Verkleinern und Verdichten großer Bilder dauert länger als die 60 Sekunden, nach denen der Worker
     * einen Job sonst abbricht (gleicher Wert wie beim Bestandslauf OptimizeInventoryArticleImages).
     */
    public int $timeout = 300;

    public function __construct(public InventoryArticleImage $articleImage)
    {
    }

    public function handle(InventoryArticleImageService $imageService): void
    {
        if ($this->articleImage->image && $imageService->isHeic($this->articleImage->image)) {
            $converted = $imageService->convertHeicToJpeg($this->articleImage->image);

            if ($converted !== null) {
                $oldPath = $this->articleImage->image;
                $this->articleImage->update(['image' => $converted, 'thumbnail' => null]);

                $stillReferenced = InventoryArticleImage::withTrashed()
                    ->where('image', $oldPath)
                    ->where('id', '!=', $this->articleImage->id)
                    ->exists();

                if (!$stillReferenced) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
        }

        $this->optimizeImage($imageService);

        if ($this->articleImage->thumbnail !== null) {
            return;
        }

        $thumbnail = $imageService->generateThumbnail($this->articleImage->image);

        if ($thumbnail !== null) {
            $this->articleImage->update(['thumbnail' => $thumbnail]);
        }
    }

    /**
     * Neue Bilder werden optimiert, sofern die Inventar-Einstellung „Originale behalten“ aus ist; das
     * Original wird dann am selben Pfad ersetzt und nicht aufbewahrt.
     */
    private function optimizeImage(InventoryArticleImageService $imageService): void
    {
        if (
            !$this->articleImage->image
            || $this->articleImage->optimized_at !== null
            || app(GeneralSettings::class)->inventory_article_image_keep_original
        ) {
            return;
        }

        $outcome = $imageService->optimize($this->articleImage->image);

        // Ohne die Verdichtungsprogramme bleibt das Bild offen: der Bestandslauf holt es nach, sobald sie da sind
        if ($outcome['status'] !== InventoryArticleImageService::OPTIMIZE_FAILED && $imageService->canOptimize()) {
            $this->articleImage->update(['optimized_at' => now()]);
        }
    }
}
