<?php

namespace Artwork\Modules\AiAssistant\DTOs;

use Spatie\LaravelData\Data;

/**
 * Ein Vertrag (ai-scenarios-4 S15). `last_edited` als `Y-m-d` = Tag der letzten Bearbeitung
 * (gesetzt beim Anlegen und bei jedem Datei-Upload). Vertraege haben keinen Stichtag mehr:
 * `deadline` ist immer `null`, `overdue` immer `false`; beide bleiben nur fuer bestehende Clients.
 * `amount` als String mit Punkt und 2 Nachkommastellen, `currency` = Name der Waehrung.
 */
class AiContractData extends Data
{
    public function __construct(
        public int $id,
        public ?string $name,
        public ?string $contract_state,
        public ?string $deadline,
        public bool $overdue,
        public ?string $last_edited,
        public ?string $amount,
        public ?string $currency,
        public ?AiRefData $project,
    ) {
    }
}
