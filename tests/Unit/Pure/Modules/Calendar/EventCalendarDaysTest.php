<?php

namespace Tests\Unit\Pure\Modules\Calendar;

use Artwork\Modules\Calendar\Services\EventCalendarDays;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EventCalendarDaysTest extends TestCase
{
    /**
     * @return array<string, array{string, string, array<int, string>}>
     */
    public static function eventRanges(): array
    {
        return [
            'end time after start time' => [
                '2026-10-24 10:00', '2026-10-26 14:00', ['24.10.2026', '25.10.2026', '26.10.2026'],
            ],
            'end time before start time keeps the last day' => [
                '2026-10-24 15:00', '2026-10-26 14:00', ['24.10.2026', '25.10.2026', '26.10.2026'],
            ],
            'overnight event' => [
                '2026-08-30 22:30', '2026-08-31 02:00', ['30.08.2026', '31.08.2026'],
            ],
            'ending exactly at midnight stays on the start day' => [
                '2026-08-30 22:00', '2026-08-31 00:00', ['30.08.2026'],
            ],
            'multi-day ending at midnight' => [
                '2026-10-24 10:00', '2026-10-26 00:00', ['24.10.2026', '25.10.2026'],
            ],
            'single day' => [
                '2026-10-24 10:00', '2026-10-24 12:00', ['24.10.2026'],
            ],
            'broken legacy data with end before start' => [
                '2026-08-30 22:00', '2026-08-30 00:00', ['30.08.2026'],
            ],
            'zero length at midnight' => [
                '2026-08-30 00:00', '2026-08-30 00:00', ['30.08.2026'],
            ],
        ];
    }

    /**
     * @param array<int, string> $expectedDays
     */
    #[Test]
    #[DataProvider('eventRanges')]
    public function it_returns_every_calendar_day_the_event_touches(
        string $start,
        string $end,
        array $expectedDays
    ): void {
        $days = collect(EventCalendarDays::between($start, $end))
            ->map(fn($day) => $day->format('d.m.Y'))
            ->all();

        $this->assertSame($expectedDays, $days);
    }

    /**
     * @return array<string, array{string, string, string, array<int, string>}>
     */
    public static function overnightRanges(): array
    {
        return [
            'ends before the cutoff' => [
                '2026-08-30 20:00', '2026-08-31 02:00', '04:00', ['30.08.2026'],
            ],
            'ends exactly at the cutoff' => [
                '2026-08-30 20:00', '2026-08-31 04:00', '04:00', ['30.08.2026'],
            ],
            'ends after the cutoff' => [
                '2026-08-30 20:00', '2026-08-31 04:01', '04:00', ['30.08.2026', '31.08.2026'],
            ],
            'multi-day event loses only its last day' => [
                '2026-10-23 20:00', '2026-10-25 03:00', '04:00', ['23.10.2026', '24.10.2026'],
            ],
            'event within the early hours of one day stays' => [
                '2026-08-31 01:00', '2026-08-31 03:00', '04:00', ['31.08.2026'],
            ],
            'ending at midnight still stays on the start day' => [
                '2026-08-30 22:00', '2026-08-31 00:00', '04:00', ['30.08.2026'],
            ],
        ];
    }

    /**
     * @param array<int, string> $expectedDays
     */
    #[Test]
    #[DataProvider('overnightRanges')]
    public function it_keeps_events_ending_before_the_overnight_cutoff_off_the_following_day(
        string $start,
        string $end,
        string $overnightUntil,
        array $expectedDays
    ): void {
        $days = collect(EventCalendarDays::between($start, $end, $overnightUntil))
            ->map(fn($day) => $day->format('d.m.Y'))
            ->all();

        $this->assertSame($expectedDays, $days);
    }

    #[Test]
    public function it_applies_the_overnight_cutoff_within_a_requested_window(): void
    {
        $days = collect(EventCalendarDays::betweenWithin(
            '2026-10-23 20:00',
            '2026-10-25 03:00',
            \Carbon\Carbon::parse('2026-10-24'),
            \Carbon\Carbon::parse('2026-10-31'),
            '04:00'
        ))->map(fn($day) => $day->format('d.m.Y'))->all();

        $this->assertSame(['24.10.2026'], $days);
    }
}
