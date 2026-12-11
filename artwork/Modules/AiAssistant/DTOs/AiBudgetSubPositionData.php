<?php

namespace Artwork\Modules\AiAssistant\DTOs;

use Spatie\LaravelData\Data;

/**
 * Summe einer Unterposition in der relevanten Spalte (nur mit `with_sub_positions=1`).
 */
class AiBudgetSubPositionData extends Data
{
    public function __construct(
        public ?string $name,
        public string $sum,
    ) {
    }
}
