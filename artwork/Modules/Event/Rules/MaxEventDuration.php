<?php

namespace Artwork\Modules\Event\Rules;

use Artwork\Modules\Calendar\Support\CalendarPeriodLimit;
use Artwork\Modules\Event\Models\Event;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/**
 * Ein Termin dauert höchstens so lange wie die gemeinsame Kalender-Obergrenze (CalendarPeriodLimit::MAX_YEARS).
 * Bestehende längere Termine bleiben speicherbar, solange Start und Ende unverändert bleiben; sie werden
 * nicht migriert.
 */
class MaxEventDuration implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(
        private readonly string $startKey = 'start',
        private readonly ?Event $existingEvent = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * @param Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $rawStart = $this->data[$this->startKey] ?? null;
        if (!is_string($value) || $value === '' || !is_string($rawStart) || $rawStart === '') {
            return;
        }

        try {
            $start = Carbon::parse($rawStart);
            $end = Carbon::parse($value);
        } catch (Throwable) {
            // ungültige Daten meldet bereits die date-Regel
            return;
        }

        if (!CalendarPeriodLimit::exceeds($start, $end)) {
            return;
        }

        if (
            $this->existingEvent !== null
            && $this->existingEvent->start_time !== null
            && $this->existingEvent->end_time !== null
            && $start->equalTo($this->existingEvent->start_time)
            && $end->equalTo($this->existingEvent->end_time)
        ) {
            return;
        }

        $fail(__('An event may last at most :years years.', ['years' => CalendarPeriodLimit::MAX_YEARS]));
    }
}
