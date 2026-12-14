<?php

namespace Artwork\Modules\Inventory\Enums;

enum InventoryShopRequestStatusEnum: string
{
    case Open = 'open';
    case Converted = 'converted';
    case Declined = 'declined';
}
