<?php

namespace Artwork\Modules\Shift\RuleChecks;

use Artwork\Modules\Shift\Models\ShiftRule;
use Artwork\Modules\Shift\Support\ShiftRuleConfig;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Checks conflicts between half days off (HFT) and shifts on the same day. By default only granted
 * half compensation days off count; with the config option include_planned, half days off entered
 * as day status "Free" (morning or afternoon) are checked as well.
 *
 * The threshold time T is encoded in $rule->individual_number_value as a decimal hour
 * (14:00 -> 14.0, 14:30 -> 14.5). Per granted half day on a date:
 *   - only morning HFT + shift  -> violation when the shift starts before T (must start >= T)
 *   - only afternoon HFT + shift -> violation when the shift ends after T (must end <= T)
 *   - morning AND afternoon HFT + any shift -> always a violation (whole day off)
 *
 * Shift start/end are the person's EFFECTIVE times (pivot times from shift_workers, else shift times)
 * including individual times on that day.
 */
class HalfDayOffConflictCheck extends AbstractRuleCheck
{
    public function check(ShiftRule $rule, User $user, Carbon $startDate, Carbon $endDate): Collection
    {
        $violations = collect();

        // Decode the decimal-hour threshold (e.g. 14.5 -> 14:30).
        $thresholdHour = (int) floor($rule->individual_number_value);
        $thresholdMinute = (int) round(($rule->individual_number_value - $thresholdHour) * 60);

        // Preload all half days off for the whole range once and group by date (avoids a per-day query).
        $halvesByDate = $this->getHalfDaysOffByDate(
            $user,
            $startDate,
            $endDate,
            (bool) ShiftRuleConfig::get($rule, 'include_planned')
        );

        foreach (CarbonPeriod::create($startDate, $endDate) as $date) {
            $halves = $halvesByDate->get($date->format('Y-m-d')) ?? collect();
            if ($halves->isEmpty()) {
                continue;
            }

            $hasMorning = $halves->contains(fn ($half): bool => $half->half_day_period === 'morning');
            $hasAfternoon = $halves->contains(fn ($half): bool => $half->half_day_period === 'afternoon');

            if (!$hasMorning && !$hasAfternoon) {
                continue;
            }

            $shift = $this->getShiftForUserOnDate($user, $date);
            if (!$shift) {
                continue;
            }

            $threshold = $date->copy()->setTime($thresholdHour, $thresholdMinute);
            $shiftStart = $this->getEarliestShiftStartOfDay($user, $date);
            $shiftEnd = $this->getLatestShiftEndOfDay($user, $date);

            $isViolation = false;
            $reasonCase = null;
            $period = null;

            if ($hasMorning && $hasAfternoon) {
                // Whole day off -> any shift conflicts.
                $isViolation = true;
                $reasonCase = 'c';
                $period = 'both';
            } elseif ($hasMorning) {
                // Morning off -> shift must start at or after the threshold.
                $period = 'morning';
                $reasonCase = 'a';
                $isViolation = $shiftStart && $shiftStart->lt($threshold);
            } elseif ($hasAfternoon) {
                // Afternoon off -> shift must end at or before the threshold.
                $period = 'afternoon';
                $reasonCase = 'b';
                $isViolation = $shiftEnd && $shiftEnd->gt($threshold);
            }

            if ($isViolation) {
                $violations->push($this->createViolation($rule, $shift, $user, $date, [
                    'half_day_period' => $period,
                    'shift_start' => $shiftStart?->format('Y-m-d H:i:s'),
                    'shift_end' => $shiftEnd?->format('Y-m-d H:i:s'),
                    'threshold_hour' => $rule->individual_number_value,
                    'reason_case' => $reasonCase,
                ]));
            }
        }

        return $violations;
    }

    public function getTriggerType(): string
    {
        return 'halfDayOffConflict';
    }
}
