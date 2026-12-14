<?php

namespace Artwork\Modules\Inventory\Enums;

/**
 * Verfahren, mit denen ein Artikel oder Einzelstück gekennzeichnet werden kann. Alle teilen sich
 * dieselbe Kennungstabelle; gebaut ist bisher nur Data Matrix.
 */
enum InventoryIdentifierTypeEnum: string
{
    case DataMatrix = 'data_matrix';
    case QrCode = 'qr_code';
    case Barcode = 'barcode';
    case Rfid = 'rfid';

    public function isImplemented(): bool
    {
        return $this === self::DataMatrix;
    }

    /**
     * Typbezeichnung der Bibliothek tc-lib-barcode; null, wenn sich das Verfahren nicht drucken lässt.
     */
    public function barcodeLibraryType(): ?string
    {
        return match ($this) {
            self::DataMatrix => 'DATAMATRIX',
            self::QrCode => 'QRCODE,M',
            self::Barcode => 'C128',
            self::Rfid => null,
        };
    }

    /**
     * @return array<int, self>
     */
    public static function implemented(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->isImplemented()));
    }
}
