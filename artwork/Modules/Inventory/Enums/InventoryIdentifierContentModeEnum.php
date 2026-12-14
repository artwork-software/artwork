<?php

namespace Artwork\Modules\Inventory\Enums;

/**
 * Was ein erzeugter Code enthält: die Adresse des Stücks (öffnet auch über die Handykamera)
 * oder nur die Kennung (lesbar über den Scanner in artwork).
 */
enum InventoryIdentifierContentModeEnum: string
{
    case Url = 'url';
    case Plain = 'plain';
}
