<?php

namespace Artwork\Modules\Inventory\Enums;

/**
 * Art eines Preisbestandteils oder Rabatts: fester Betrag oder Prozentwert.
 */
enum InventoryPriceAdjustmentTypeEnum: string
{
    case Amount = 'amount';
    case Percent = 'percent';
}
