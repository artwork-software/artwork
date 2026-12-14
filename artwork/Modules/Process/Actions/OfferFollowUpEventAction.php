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

        $entityHint = 'Same: taken over from the reference event. A certain one: always the value chosen here. '
            . 'No default: nothing is pre-filled, you choose when confirming the follow-up event.';
        $offsetHint = '0 hours and 0 minutes means exactly at that moment. "before" moves the time earlier, '
            . '"after" moves it later.';

        return [
            ParameterSchema::help(
                ParameterSchema::text('label', 'Label', 60),
                'Optional, e.g. "Dismantling". Shown in the chain overview.'
            ),
            ...ParameterSchema::group(
                'target',
                'What kind of event?',
                'Event type, status and room of the follow-up event.',
                [
                    ParameterSchema::hint(ParameterSchema::select(
                        'event_type_mode',
                        'Event type',
                        $entityModes('Same event type', 'A certain event type'),
                        self::MODE_SAME
                    ), $entityHint),
                    ParameterSchema::showIf(
                        ParameterSchema::entity('event_type_id', 'Event type', ParameterSchema::ENTITY_EVENT_TYPE),
                        'event_type_mode',
                        [self::MODE_SPECIFIC]
                    ),
                    ParameterSchema::hint(ParameterSchema::select(
                        'status_mode',
                        'Event status',
                        $entityModes('Same status', 'A certain status'),
                        self::MODE_NONE
                    ), $entityHint),
                    ParameterSchema::showIf(
                        ParameterSchema::entity(
                            'event_status_id',
                            'Event status',
                            ParameterSchema::ENTITY_EVENT_STATUS
                        ),
                        'status_mode',
                        [self::MODE_SPECIFIC]
                    ),
                    ParameterSchema::hint(ParameterSchema::select(
                        'room_mode',
                        'Room',
                        $entityModes('Same room', 'A certain room'),
                        self::MODE_SAME
                    ), $entityHint),
                    ParameterSchema::showIf(
                        ParameterSchema::entity('room_id', 'Room', ParameterSchema::ENTITY_ROOM),
                        'room_mode',
                        [self::MODE_SPECIFIC]
                    ),
                ]
            ),
            ...ParameterSchema::group(
                'timing',
                'When does it take place?',
                'Day, start and length are calculated from the reference event chosen above.',
                [
                    ParameterSchema::help(
                        ParameterSchema::integer('day_offset', 'Day shift', 0, -365, 365),
                        '0 = same day, 1 = the day after, -1 = the day before.'
                    ),
                    ParameterSchema::hint(ParameterSchema::select('time_mode', 'Time of the follow-up event', [
                        self::TIME_TIMES => 'Set time of day',
                        self::TIME_ALL_DAY => 'All day',
                        self::MODE_NONE => 'No default',
                    ], self::TIME_TIMES), 'Set time of day: below you define when the follow-up event starts and how '
                        . 'long it lasts. All day: it is created as an all-day event. No default: the times stay '
                        . 'empty and are entered when confirming.'),
                    ParameterSchema::showIf(ParameterSchema::hint(
                        ParameterSchema::select('start_mode', 'Start of the follow-up event', [
                            self::AT_FIXED => 'Fixed time',
                            self::AT_OFFSET_START => 'Distance to the start {reference}',
                            self::AT_OFFSET_END => 'Distance to the end {reference}',
                        ], self::AT_OFFSET_END),
                        'Fixed time: always starts at the same time, e.g. 09:00. Distance: calculated from the start '
                        . 'or end of the reference event, e.g. 30 minutes after its end.'
                    ), 'time_mode', [self::TIME_TIMES]),
                    ParameterSchema::showIf(
                        ParameterSchema::time('start_time', 'Start time', '09:00'),
                        'start_mode',
                        [self::AT_FIXED]
                    ),
                    ParameterSchema::showIf(
                        ParameterSchema::hint(
                            ParameterSchema::duration('start_offset', 'Distance', 0, true, self::MAX_OFFSET_MINUTES),
                            $offsetHint
                        ),
                        'start_mode',
                        $offsetModes
                    ),
                    ParameterSchema::showIf(ParameterSchema::hint(
                        ParameterSchema::select('end_mode', 'End of the follow-up event', [
                            self::AT_DURATION => 'Fixed event length',
                            self::AT_FIXED => 'Fixed time',
                            self::AT_OFFSET_START => 'Distance to the start {reference}',
                            self::AT_OFFSET_END => 'Distance to the end {reference}',
                        ], self::AT_DURATION),
                        'Fixed event length: the follow-up event ends a set time after its own start, e.g. after 2 '
                        . 'hours. Fixed time: always ends at the same time. Distance: calculated from the start or '
                        . 'end of the reference event.'
                    ), 'time_mode', [self::TIME_TIMES]),
                    ParameterSchema::showIf(
                        ParameterSchema::duration('duration', 'Event length', 120, false, self::MAX_OFFSET_MINUTES),
                        'end_mode',
                        [self::AT_DURATION]
                    ),
                    ParameterSchema::showIf(
                        ParameterSchema::time('end_time', 'End time', '17:00'),
                        'end_mode',
                        [self::AT_FIXED]
                    ),
                    ParameterSchema::showIf(
                        ParameterSchema::hint(
                            ParameterSchema::duration('end_offset', 'Distance', 0, true, self::MAX_OFFSET_MINUTES),
                            $offsetHint
                        ),
                        'end_mode',
                        $offsetModes
                    ),
                ]
            ),
            ...ParameterSchema::group(
                'content',
                'What is taken over?',
                'Name, project and further details that the follow-up event takes over.',
                [
                    ParameterSchema::hint(
                        ParameterSchema::boolean('copy_name', 'Take over event name', true),
                        'The follow-up event gets the name of the initial event. An own event name below replaces it.'
                    ),
                    ParameterSchema::boolean('copy_project', 'Take over project', true),
                    ParameterSchema::boolean('copy_description', 'Take over description', false),
                    ParameterSchema::boolean('copy_properties', 'Take over event properties', false),
                    ParameterSchema::help(
                        ParameterSchema::text('name_pattern', 'Own event name', 120),
                        'Optional, replaces the taken-over name. {name} stands for the name of the initial event, '
                        . 'e.g. "Setup: {name}".'
                    ),
                ]
            ),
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
