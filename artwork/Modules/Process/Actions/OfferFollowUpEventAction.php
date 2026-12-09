<?php

namespace Artwork\Modules\Process\Actions;

use Artwork\Modules\Process\Contracts\ProcessAction;
use Artwork\Modules\Process\Enums\ProcessActionMode;
use Artwork\Modules\Process\Support\ParameterSchema;

/**
 * Bietet nach dem Anlegen eines Termins einen vorbelegten Folgetermin an. Mehrere dieser Aktionen in einer
 * Regel bilden die Terminkette. Angelegt wird nichts: die Person bestätigt jeden Folgetermin einzeln.
 */
class OfferFollowUpEventAction implements ProcessAction
{
    public const KEY = 'event.offer_follow_up';

    public const REFERENCE_TRIGGER = 'trigger';
    public const REFERENCE_PREVIOUS = 'previous';

    public const MODE_SAME = 'same';
    public const MODE_SPECIFIC = 'specific';
    public const MODE_NONE = 'none';

    public const TIME_TIMES = 'times';
    public const TIME_ALL_DAY = 'all_day';

    public const AT_FIXED = 'fixed';
    public const AT_OFFSET_START = 'offset_start';
    public const AT_OFFSET_END = 'offset_end';
    public const AT_DURATION = 'duration';

    private const MAX_OFFSET_MINUTES = 7 * 24 * 60;

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Offer a follow-up event';
    }

    public function mode(): ProcessActionMode
    {
        return ProcessActionMode::Suggestion;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function ruleOptionsSchema(): array
    {
        return [
            ParameterSchema::help(
                ParameterSchema::select('reference', 'Reference event', [
                    self::REFERENCE_TRIGGER => 'Initial event',
                    self::REFERENCE_PREVIOUS => 'Previous event',
                ], self::REFERENCE_TRIGGER),
                'Day shift, distances and "same …" refer to this event. Initial event: the event that '
                . 'triggered the rule. Previous event: the event confirmed before, as it was saved.'
            ),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parameterSchema(): array
    {
        $entityModes = fn (string $same, string $specific): array => [
            self::MODE_SAME => $same,
            self::MODE_SPECIFIC => $specific,
            self::MODE_NONE => 'No default',
        ];
        $offsetModes = [self::AT_OFFSET_START, self::AT_OFFSET_END];

        return [
            ParameterSchema::help(
                ParameterSchema::text('label', 'Label', 60),
                'Optional, e.g. "Dismantling". Shown in the chain overview.'
            ),
            ParameterSchema::select(
                'event_type_mode',
                'Event type',
                $entityModes('Same event type', 'A certain event type'),
                self::MODE_SAME
            ),
            ParameterSchema::showIf(
                ParameterSchema::entity('event_type_id', 'Event type', ParameterSchema::ENTITY_EVENT_TYPE),
                'event_type_mode',
                [self::MODE_SPECIFIC]
            ),
            ParameterSchema::select(
                'status_mode',
                'Event status',
                $entityModes('Same status', 'A certain status'),
                self::MODE_NONE
            ),
            ParameterSchema::showIf(
                ParameterSchema::entity('event_status_id', 'Event status', ParameterSchema::ENTITY_EVENT_STATUS),
                'status_mode',
                [self::MODE_SPECIFIC]
            ),
            ParameterSchema::select(
                'room_mode',
                'Room',
                $entityModes('Same room', 'A certain room'),
                self::MODE_SAME
            ),
            ParameterSchema::showIf(
                ParameterSchema::entity('room_id', 'Room', ParameterSchema::ENTITY_ROOM),
                'room_mode',
                [self::MODE_SPECIFIC]
            ),
            ParameterSchema::help(
                ParameterSchema::integer('day_offset', 'Day shift', 0, -365, 365),
                '0 = same day, 1 = the day after, -1 = the day before.'
            ),
            ParameterSchema::select('time_mode', 'Time', [
                self::TIME_TIMES => 'Start and end',
                self::TIME_ALL_DAY => 'All day',
                self::MODE_NONE => 'No default',
            ], self::TIME_TIMES),
            ParameterSchema::showIf(ParameterSchema::select('start_mode', 'Start', [
                self::AT_FIXED => 'Fixed time',
                self::AT_OFFSET_START => 'Distance to the start {reference}',
                self::AT_OFFSET_END => 'Distance to the end {reference}',
            ], self::AT_OFFSET_END), 'time_mode', [self::TIME_TIMES]),
            ParameterSchema::showIf(
                ParameterSchema::time('start_time', 'Start time', '09:00'),
                'start_mode',
                [self::AT_FIXED]
            ),
            ParameterSchema::showIf(
                ParameterSchema::duration('start_offset', 'Distance', 0, true, self::MAX_OFFSET_MINUTES),
                'start_mode',
                $offsetModes
            ),
            ParameterSchema::showIf(ParameterSchema::select('end_mode', 'End', [
                self::AT_DURATION => 'Fixed duration',
                self::AT_FIXED => 'Fixed time',
                self::AT_OFFSET_START => 'Distance to the start {reference}',
                self::AT_OFFSET_END => 'Distance to the end {reference}',
            ], self::AT_DURATION), 'time_mode', [self::TIME_TIMES]),
            ParameterSchema::showIf(
                ParameterSchema::duration('duration', 'Duration', 120, false, self::MAX_OFFSET_MINUTES),
                'end_mode',
                [self::AT_DURATION]
            ),
            ParameterSchema::showIf(
                ParameterSchema::time('end_time', 'End time', '17:00'),
                'end_mode',
                [self::AT_FIXED]
            ),
            ParameterSchema::showIf(
                ParameterSchema::duration('end_offset', 'Distance', 0, true, self::MAX_OFFSET_MINUTES),
                'end_mode',
                $offsetModes
            ),
            ParameterSchema::boolean('copy_name', 'Take over event name', true),
            ParameterSchema::help(
                ParameterSchema::text('name_pattern', 'Own event name', 120),
                'Optional, replaces the taken-over name. {name} stands for the name of the initial event, '
                . 'e.g. "Setup: {name}".'
            ),
            ParameterSchema::boolean('copy_project', 'Take over project', true),
            ParameterSchema::boolean('copy_description', 'Take over description', false),
            ParameterSchema::boolean('copy_properties', 'Take over event properties', false),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, array<int, int>>
     */
    public function referencedEntities(array $params): array
    {
        $references = [];
        $map = [
            'event_type_mode' => ['event_type_id', ParameterSchema::ENTITY_EVENT_TYPE],
            'status_mode' => ['event_status_id', ParameterSchema::ENTITY_EVENT_STATUS],
            'room_mode' => ['room_id', ParameterSchema::ENTITY_ROOM],
        ];
        foreach ($map as $modeKey => [$idKey, $entity]) {
            if (($params[$modeKey] ?? null) === self::MODE_SPECIFIC && !empty($params[$idKey])) {
                $references[$entity] = [(int) $params[$idKey]];
            }
        }

        return $references;
    }
}
