<?php

namespace Artwork\Modules\Inventory\Services;

use App\Jobs\OptimizeInventoryArticleImages;
use Artwork\Modules\Inventory\Models\InventoryArticleImage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Einmaliges Verkleinern aller vorhandenen Artikelbilder als Hintergrundlauf.
 *
 * Der Lauf arbeitet in kleinen Blöcken, die sich über die Warteschlange selbst weiterreichen. Zwischen
 * zwei Blöcken kommen andere Aufträge (E-Mails, Vorschaubilder) an die Reihe. Jedes geprüfte Bild wird
 * in `optimized_at` vermerkt, ein abgebrochener Lauf setzt deshalb dort fort, wo er aufgehört hat.
 */
class InventoryImageOptimizationService
{
    public const BLOCK_SIZE = 10;

    public const STATUS_IDLE = 'idle';

    public const STATUS_RUNNING = 'running';

    public const STATUS_FINISHED = 'finished';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_FAILED = 'failed';

    private const STATE_KEY = 'inventory:article-image-optimization';

    private const TOTAL_KEY = 'inventory:article-image-optimization:total';

    /**
     * Ohne Lebenszeichen gilt ein Lauf nach dieser Zeit als hängengeblieben und darf neu gestartet werden.
     */
    private const STALLED_AFTER_MINUTES = 15;

    public function __construct(private readonly InventoryArticleImageService $imageService)
    {
    }

    /**
     * @return array{
     *     status: string, run_id: string|null, started_at: string|null, updated_at: string|null,
     *     finished_at: string|null, cursor: int, checked: int, shrunk: int, failed: int, bytes_saved: int,
     *     total: int, remaining: int, stalled: bool, max_dimension: int
     * }
     */
    public function status(): array
    {
        $state = $this->state();

        return $state + [
            'total' => (int) Cache::remember(
                self::TOTAL_KEY,
                60,
                static fn (): int => InventoryArticleImage::withTrashed()->count()
            ),
            'remaining' => InventoryArticleImage::withTrashed()->whereNull('optimized_at')->count(),
            'stalled' => $this->isStalled($state),
            'max_dimension' => InventoryArticleImageService::DOWNSCALE_MAX_DIMENSION,
        ];
    }

    /**
     * Startet den Lauf. Liefert false, wenn bereits einer läuft.
     */
    public function start(): bool
    {
        $lock = Cache::lock(self::STATE_KEY . ':start', 10);

        if (!$lock->get()) {
            return false;
        }

        try {
            $previous = $this->state();

            if ($previous['status'] === self::STATUS_RUNNING && !$this->isStalled($previous)) {
                return false;
            }

            // Nach einem Absturz hinter dem Bild weitermachen, bei dem der Lauf hängen blieb.
            $crashed = in_array($previous['status'], [self::STATUS_FAILED, self::STATUS_RUNNING], true);
            $afterId = $crashed ? $previous['cursor'] : 0;

            $runId = (string) Str::uuid();
            $this->putState([
                'status' => self::STATUS_RUNNING,
                'run_id' => $runId,
                'started_at' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
                'finished_at' => null,
                'cursor' => $afterId,
                'checked' => 0,
                'shrunk' => 0,
                'failed' => 0,
                'bytes_saved' => 0,
            ]);
            Cache::forget(self::TOTAL_KEY);
        } finally {
            $lock->release();
        }

        OptimizeInventoryArticleImages::dispatch($runId, $afterId);

        return true;
    }

    public function cancel(): void
    {
        $state = $this->state();

        if ($state['status'] !== self::STATUS_RUNNING) {
            return;
        }

        $this->putState(['status' => self::STATUS_CANCELLED, 'finished_at' => now()->toIso8601String()] + $state);
    }

    public function markFailed(string $runId): void
    {
        $state = $this->state();

        if ($state['run_id'] !== $runId || $state['status'] !== self::STATUS_RUNNING) {
            return;
        }

        $this->putState(['status' => self::STATUS_FAILED, 'finished_at' => now()->toIso8601String()] + $state);
    }

    /**
     * Verarbeitet einen Block. Liefert die ID, hinter der der nächste Block ansetzt, oder null, wenn der
     * Lauf fertig ist oder beendet wurde.
     */
    public function processBlock(string $runId, int $afterId): ?int
    {
        if (!$this->isCurrentRun($runId)) {
            return null;
        }

        $images = InventoryArticleImage::withTrashed()
            ->whereNull('optimized_at')
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(self::BLOCK_SIZE)
            ->get(['id', 'image']);

        $disk = Storage::disk('public');

        foreach ($images as $image) {
            // Zwischen zwei Bildern prüfen, damit „Abbrechen“ nicht erst nach dem ganzen Block greift.
            if (!$this->isCurrentRun($runId)) {
                return null;
            }

            $this->advance(['cursor' => $image->id]);

            $outcome = $image->image && $disk->exists($image->image)
                ? $this->imageService->downscale($image->image)
                : null;

            // Auch nicht lesbare Bilder gelten als geprüft, sonst bliebe der Lauf nie bei null offenen stehen.
            $this->markChecked($image->id);
            $this->advance([
                'checked' => 1,
                'shrunk' => ($outcome['status'] ?? null) === InventoryArticleImageService::DOWNSCALE_SHRUNK ? 1 : 0,
                'failed' => ($outcome['status'] ?? null) === InventoryArticleImageService::DOWNSCALE_FAILED ? 1 : 0,
                'bytes_saved' => $outcome === null ? 0 : $outcome['bytes_before'] - $outcome['bytes_after'],
            ]);
        }

        if ($images->count() < self::BLOCK_SIZE) {
            $state = $this->state();
            if ($state['run_id'] === $runId && $state['status'] === self::STATUS_RUNNING) {
                $this->putState(
                    ['status' => self::STATUS_FINISHED, 'finished_at' => now()->toIso8601String()] + $state
                );
            }

            return null;
        }

        return (int) $images->last()->id;
    }

    /**
     * Beispielbilder aus dem eigenen Bestand für den Vergleich vor dem Start: Original und Verkleinerung.
     *
     * @return array<int, array{
     *     original_url: string, preview: string, width: int, height: int, bytes_before: int, bytes_after: int
     * }>
     */
    public function samples(int $limit = 3): array
    {
        $query = InventoryArticleImage::query()->whereNull('optimized_at');
        $maxId = (int) $query->clone()->max('id');
        $minId = (int) $query->clone()->min('id');

        if ($maxId === 0) {
            return [];
        }

        // Zufälliger Einstieg über die ID statt ORDER BY RAND(): bleibt auch bei großem Bestand schnell.
        $candidates = $query->clone()
            ->where('id', '>=', random_int($minId, $maxId))
            ->orderBy('id')
            ->limit(40)
            ->get(['id', 'image']);
        if ($candidates->count() < 40) {
            $candidates = $candidates->concat(
                $query->clone()->orderBy('id')->limit(40 - $candidates->count())->get(['id', 'image'])
            )->unique('id');
        }

        $samples = [];
        foreach ($candidates->unique('image') as $candidate) {
            $preview = $candidate->image ? $this->imageService->downscalePreview($candidate->image) : null;
            if ($preview === null) {
                continue;
            }

            $samples[] = [
                'original_url' => Storage::disk('public')->url($candidate->image),
                'preview' => 'data:' . $preview['mime'] . ';base64,' . $preview['data'],
                'width' => $preview['width'],
                'height' => $preview['height'],
                'bytes_before' => $preview['bytes_before'],
                'bytes_after' => $preview['bytes_after'],
            ];

            if (count($samples) >= $limit) {
                break;
            }
        }

        return $samples;
    }

    private function markChecked(int $imageId): void
    {
        InventoryArticleImage::withTrashed()->whereKey($imageId)->toBase()->update(['optimized_at' => now()]);
    }

    private function isCurrentRun(string $runId): bool
    {
        $state = $this->state();

        return $state['run_id'] === $runId && $state['status'] === self::STATUS_RUNNING;
    }

    /**
     * @param array<string, int> $changes `cursor` wird gesetzt, alle übrigen Zähler werden addiert.
     */
    private function advance(array $changes): void
    {
        $state = $this->state();

        foreach ($changes as $key => $value) {
            $state[$key] = $key === 'cursor' ? $value : $state[$key] + $value;
        }

        $state['updated_at'] = now()->toIso8601String();
        $this->putState($state);
    }

    /**
     * @param array<string, mixed> $state
     */
    private function isStalled(array $state): bool
    {
        return $state['status'] === self::STATUS_RUNNING
            && $state['updated_at'] !== null
            && Carbon::parse($state['updated_at'])->lt(now()->subMinutes(self::STALLED_AFTER_MINUTES));
    }

    /**
     * @return array{
     *     status: string, run_id: string|null, started_at: string|null, updated_at: string|null,
     *     finished_at: string|null, cursor: int, checked: int, shrunk: int, failed: int, bytes_saved: int
     * }
     */
    private function state(): array
    {
        return (array) Cache::get(self::STATE_KEY, []) + [
            'status' => self::STATUS_IDLE,
            'run_id' => null,
            'started_at' => null,
            'updated_at' => null,
            'finished_at' => null,
            'cursor' => 0,
            'checked' => 0,
            'shrunk' => 0,
            'failed' => 0,
            'bytes_saved' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function putState(array $state): void
    {
        Cache::forever(self::STATE_KEY, $state);
    }
}
