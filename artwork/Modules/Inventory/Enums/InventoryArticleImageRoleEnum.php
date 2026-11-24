<?php

namespace Artwork\Modules\Inventory\Enums;

/**
 * Ansicht, die ein Artikelbild zeigt. Die Reihenfolge der Fälle ist die Reihenfolge der Bilder im Shop.
 */
enum InventoryArticleImageRoleEnum: string
{
    case Front = 'front';
    case Back = 'back';
    case Side = 'side';
    case Detail = 'detail';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
