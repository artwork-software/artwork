<?php

namespace Artwork\Modules\AiAssistant\DTOs;

use Spatie\LaravelData\Data;

class AiShiftOverviewShiftData extends Data
{
    /**
     * @param AiShiftOverviewQualificationData[] $qualifications
     * @param AiShiftOverviewAssigneeData[] $assignees
     */
    public function __construct(
        public int $id,
        public ?AiRefData $craft,
        public ?AiRefData $room,
        public ?AiRefData $project,
        public ?string $start,
        public ?string $end,
        public bool $committed,
        public array $qualifications,
        public array $assignees,
    ) {
    }
}
