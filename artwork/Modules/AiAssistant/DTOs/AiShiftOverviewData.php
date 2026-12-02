<?php

namespace Artwork\Modules\AiAssistant\DTOs;

use Spatie\LaravelData\Data;

/**
 * Antwort von `GET /api/v1/ai/shifts` (ai-shift-planning, Erweiterung 2).
 *
 * Eigenstaendige Schichten eines Zeitraums mit Besetzung, optional eingegrenzt auf Raum, Projekt
 * und Gewerk. Besetzung wie im Dienstplan: Bedarf = `shifts_qualifications.value` > 0, besetzt =
 * regulaere Zuweisungen je Funktion, offen = max(0, Bedarf − besetzt). `fully_staffed` ist wahr,
 * wenn keine Schicht offenen Bedarf hat (auch bei null Schichten).
 */
class AiShiftOverviewData extends Data
{
    /** @param AiShiftOverviewShiftData[] $shifts */
    public function __construct(
        public AiShiftScopeData $scope,
        public ?AiRefData $craft,
        public array $shifts,
        public AiShiftOverviewSummaryData $summary,
        public int $total,
        public int $limit,
        public bool $truncated,
    ) {
    }
}
