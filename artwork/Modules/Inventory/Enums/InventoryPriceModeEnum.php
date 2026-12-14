<?php

namespace Artwork\Modules\Inventory\Enums;

/**
 * Wie ein Verleihpreis gilt: je Tag der Ausleihe oder pauschal je Ausleihe.
 */
enum InventoryPriceModeEnum: string
{
    case PerDay = 'per_day';
    case Flat = 'flat';
}
