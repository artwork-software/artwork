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

        $this->downscaleUnlessOriginalsAreKept($imageService);

        if ($this->articleImage->thumbnail !== null) {
            return;
        }

        $thumbnail = $imageService->generateThumbnail($this->articleImage->image);

        if ($thumbnail !== null) {
            $this->articleImage->update(['thumbnail' => $thumbnail]);
        }
    }

    /**
     * Neue Bilder werden verkleinert gespeichert, wenn die Inventar-Einstellung das vorsieht.
     */
    private function downscaleUnlessOriginalsAreKept(InventoryArticleImageService $imageService): void
    {
        if (
            !$this->articleImage->image
            || $this->articleImage->optimized_at !== null
            || app(GeneralSettings::class)->inventory_article_image_keep_original
        ) {
            return;
        }

        $outcome = $imageService->downscale($this->articleImage->image);

        if ($outcome['status'] !== InventoryArticleImageService::DOWNSCALE_FAILED) {
            $this->articleImage->update(['optimized_at' => now()]);
        }
    }
}
