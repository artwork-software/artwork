<?php

namespace Artwork\Modules\AiAssistant\DTOs;

use Spatie\LaravelData\Data;

/**
 * Summe einer Hauptposition in der relevanten Spalte. `type`: `cost` oder `earning`.
 * `sub_positions`: Summen der Unterpositionen, nur mit `with_sub_positions=1` (sonst null).
 */
class AiBudgetMainPositionData extends Data
{
    /** @param AiBudgetSubPositionData[] $sub_positions null ohne with_sub_positions */
    public function __construct(
        public ?string $name,
        public string $type,
        public string $sum,
        public ?array $sub_positions = null,
    ) {
    }
}
