<?php

namespace Artwork\Modules\AppApi\Support;

use Artwork\Modules\Craft\Models\Craft;

/**
 * A craft as the app's AppCraft schema carries it.
 */
final class CraftPayload
{
    /**
     * @return array{id: int, name: string, abbreviation: string, color: string}
     */
    public static function of(Craft $craft): array
    {
        return [
            'id' => $craft->id,
            'name' => $craft->name,
            'abbreviation' => $craft->abbreviation,
            'color' => $craft->color,
        ];
    }
}
