<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Barryvdh\Snappy\Facades\SnappyPdf;
use Com\Tecnick\Barcode\Barcode;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class InventoryLabelService
{
    private const SHEET_WIDTH_MM = 210.0;

    private const SHEET_HEIGHT_MM = 297.0;

    public function __construct(
        private readonly InventoryIdentifierService $identifierService,
        private readonly InventoryLendingSettings $settings,
    ) {
    }

    /**
     * Code als SVG-Bild für die Einbettung in HTML und PDF.
     */
    public function codeImageDataUri(InventoryIdentifier $identifier): string
    {
        $libraryType = $identifier->type->barcodeLibraryType();

        if ($libraryType === null) {
            throw new InvalidArgumentException('Identifier type cannot be printed: ' . $identifier->type->value);
        }

        $svg = (new Barcode())
            ->getBarcodeObj($libraryType, $this->identifierService->encodedContent($identifier), -4, -4, 'black')
            ->getSvgCode();

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * @param Collection<int, InventoryIdentifier> $identifiers jeweils mit geladener Relation identifiable
     */
    public function renderPdf(Collection $identifiers, ?string $mode = null): string
    {
        $layout = $this->settings->labelLayout();
        $layout['mode'] = $mode ?? $layout['mode'];
        $isSheet = $layout['mode'] === 'sheet';
        $labels = $identifiers->map(fn (InventoryIdentifier $identifier): array => $this->labelData($identifier));

        $pdf = SnappyPdf::loadView('pdf.inventory_labels', [
            'layout' => $layout,
            'isSheet' => $isSheet,
            'pages' => $isSheet
                ? $labels->chunk(max(1, $layout['columns'] * $layout['rows']))->map->values()
                : $labels->map(fn (array $label): Collection => collect([$label])),
        ]);

        return $pdf
            ->setOption('page-width', ($isSheet ? self::SHEET_WIDTH_MM : $layout['label_width_mm']) . 'mm')
            ->setOption('page-height', ($isSheet ? self::SHEET_HEIGHT_MM : $layout['label_height_mm']) . 'mm')
            ->setOption('margin-top', 0)
            ->setOption('margin-right', 0)
            ->setOption('margin-bottom', 0)
            ->setOption('margin-left', 0)
            ->setOption('disable-smart-shrinking', true)
            ->output();
    }

    /**
     * @return array{image: string, name: string, inventory_number: string, value: string}
     */
    private function labelData(InventoryIdentifier $identifier): array
    {
        $owner = $identifier->identifiable;
        $article = $identifier->article();
        $name = (string) ($article?->name ?? '');

        if ($owner instanceof InventoryDetailedQuantityArticle && $owner->name && $owner->name !== $name) {
            $name = trim($name . ' ' . $owner->name);
        }

        return [
            'image' => $this->codeImageDataUri($identifier),
            'name' => $name,
            'inventory_number' => $this->displayInventoryNumber($owner),
            'value' => $identifier->value,
        ];
    }

    private function displayInventoryNumber(InventoryArticle|InventoryDetailedQuantityArticle|null $owner): string
    {
        return (string) ($owner?->inventory_number ?? '');
    }
}
