<?php

namespace Artwork\Modules\Vacation\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/**
 * Serien von Abwesenheiten und Verfügbarkeiten enden spätestens fünf Jahre nach dem Starttag. Ohne Grenze
 * legte eine tägliche Serie bis z. B. 2100 zehntausende Einträge in einem Request an.
 */
class MaxSeriesLength implements DataAwareRule, ValidationRule
{
    public const MAX_YEARS = 5;

    /** @var array<string, mixed> */
    private array $data = [];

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
        $seriesEndInput = self::normalizeDateInput($value);
        if ($seriesEndInput === null || $seriesEndInput === '') {
            return;
        }

        // Auch eine JSON-Zahl (z. B. 20240101) besteht die date-Regel; ohne Starttag keine Serie.
        $startInput = self::normalizeDateInput($this->data['date'] ?? null);

        try {
            if ($startInput === null || $startInput === '') {
                throw new \InvalidArgumentException('missing start date');
            }
            $latestEnd = Carbon::parse($startInput)->addYears(self::MAX_YEARS);
            $seriesEnd = Carbon::parse($seriesEndInput);
        } catch (Throwable) {
            $fail(__('A series may run for at most :years years.', ['years' => self::MAX_YEARS]));

            return;
        }

        if ($seriesEnd->gt($latestEnd)) {
            $fail(__('A series may run for at most :years years.', ['years' => self::MAX_YEARS]));
        }
    }

    /**
     * Letzter erlaubter Serientag für die Anlage-Schleifen: zweite Sicherung, falls ein Aufrufer ohne
     * diese Regel validiert.
     */
    public static function capSeriesEnd(Carbon $start, Carbon $seriesEnd): Carbon
    {
        $latestEnd = $start->copy()->addYears(self::MAX_YEARS);

        return $seriesEnd->gt($latestEnd) ? $latestEnd : $seriesEnd;
    }

    /**
     * Strings unverändert, Zahlen als String (die date-Regel akzeptiert numerische Werte), alles
     * andere null.
     */
    private static function normalizeDateInput(mixed $value): ?string
    {
        if (is_string($value)) {
            return trim($value);
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return null;
    }
}
