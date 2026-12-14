<?php

namespace Artwork\Modules\AiAssistant\DTOs;

use Spatie\LaravelData\Data;

/**
 * Ein Tag im Arbeitszeitkonto (`GET /api/v1/ai/people/user/{id}/work-time?with_days=1`), aus
 * `WorkTimeCalculationService::dayBreakdown()` wie in der Arbeitszeitenansicht.
 *
 * `target_minutes` null ohne gueltiges Arbeitszeitmuster; `balance_minutes` = Ist − Soll des Tages
 * (null mit unbekanntem Soll oder vor Beginn des Zeitkontos). `is_booked`: der Tag ist per
 * Tagesbuchung festgeschrieben (Werte = gebuchte Werte). `absence`: sick, vacation oder null.
 */
class AiWorkTimeDayData extends Data
{
    public function __construct(
        public string $date,
        public ?int $target_minutes,
        public int $actual_minutes,
        public ?int $balance_minutes,
        public int $shift_minutes,
        public int $individual_minutes,
        public int $nightly_minutes,
        public bool $is_booked,
        public ?string $absence,
        public ?string $special_day,
    ) {
    }
}
