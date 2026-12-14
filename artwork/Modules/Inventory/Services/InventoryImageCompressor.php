<?php

namespace Artwork\Modules\Inventory\Services;

use Spatie\ImageOptimizer\OptimizerChain;
use Spatie\ImageOptimizer\Optimizers\BaseOptimizer;
use Spatie\ImageOptimizer\Optimizers\Jpegoptim;
use Spatie\ImageOptimizer\Optimizers\Optipng;
use Spatie\ImageOptimizer\Optimizers\Pngquant;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;

/**
 * Verdichtet Artikelbilder mit jpegoptim, pngquant und optipng (spatie/image-optimizer). Die Datei wird an
 * Ort und Stelle überschrieben. Fehlt ein Programm oder scheitert es, bleibt die Datei, wie sie war, und
 * das nächste Programm kommt an die Reihe. Ob die Programme da sind, sagt `isAvailable()`: ohne sie gilt
 * ein Bild nicht als geprüft, damit es nach dem Nachinstallieren noch verdichtet wird.
 */
class InventoryImageCompressor
{
    private const int TIMEOUT_SECONDS = 60;

    /**
     * Metadaten außer dem Farbprofil entfernen. Bewusst kein `--strip-all`/`--keep-icc`: jpegoptim 1.4
     * (Debian) kennt `--keep-icc` nicht, `--strip-all` würde das Farbprofil löschen.
     */
    private const array JPEG_OPTIONS = [
        '--strip-com',
        '--strip-exif',
        '--strip-iptc',
        '--strip-xmp',
        '--all-progressive',
        '--quiet',
    ];

    /**
     * Höchstqualität für verlustbehaftetes Verdichten: jpegoptim kodiert nur neu, wenn die Quelle besser ist.
     */
    private const string JPEG_MAX_QUALITY = '-m85';

    private const array PROGRAMS = ['jpegoptim', 'pngquant', 'optipng'];

    private ?bool $available = null;

    /**
     * @param string|null $binaryPath Verzeichnis der Programme; null sucht sie im PATH.
     */
    public function __construct(private readonly ?string $binaryPath = null)
    {
    }

    /**
     * Sind jpegoptim, pngquant und optipng auf diesem Rechner ausführbar?
     */
    public function isAvailable(): bool
    {
        return $this->available ??= collect(self::PROGRAMS)->every(fn (string $program): bool => $this->binaryPath !== null
            ? is_executable(rtrim($this->binaryPath, '/') . '/' . $program)
            : (new ExecutableFinder())->find($program) !== null);
    }

    public function compressJpeg(string $absolutePath, bool $allowLossy): void
    {
        $options = $allowLossy ? [self::JPEG_MAX_QUALITY, ...self::JPEG_OPTIONS] : self::JPEG_OPTIONS;

        $this->run($absolutePath, new Jpegoptim($options));
    }

    public function compressPng(string $absolutePath): void
    {
        $this->run(
            $absolutePath,
            new Pngquant(['--quality=75-90', '--skip-if-larger', '--force']),
            new Optipng(['-o2', '-quiet'])
        );
    }

    private function run(string $absolutePath, BaseOptimizer ...$optimizers): void
    {
        $chain = (new OptimizerChain())->setTimeout(self::TIMEOUT_SECONDS);

        foreach ($optimizers as $optimizer) {
            if ($this->binaryPath !== null) {
                $optimizer->setBinaryPath($this->binaryPath);
            }
            $chain->addOptimizer($optimizer);
        }

        try {
            $chain->optimize($absolutePath);
        } catch (Throwable) {
            // Datei bleibt unverändert.
        }
    }
}
