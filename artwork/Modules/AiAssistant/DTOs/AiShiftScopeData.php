<?php

namespace Artwork\Modules\AiAssistant\DTOs;

use Spatie\LaravelData\Data;

/**
 * Ausschnitt des Dienstplans: Zeitraum in ganzen Tagen (Y-m-d), optional Raum und Projekt.
 * Schichten haengen nicht an Terminen; sie werden ueber Raum, Zeitraum und Projekt gefunden.
 */
class AiShiftScopeData extends Data
{
    public function __construct(
        public string $from,
        public string $to,
        public ?AiRefData $room,
        public ?AiRefData $project,
    ) {
    }
}
