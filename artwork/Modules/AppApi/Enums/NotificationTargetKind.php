<?php

namespace Artwork\Modules\AppApi\Enums;

use Artwork\Modules\Notification\Enums\NotificationEnum;

/**
 * What an app notification opens. Which stored id a type may use follows the writers of each type
 * (NotificationService keeps ids between notifications, so only keys a type's writers set count),
 * in order of preference.
 */
enum NotificationTargetKind: string
{
    case Project = 'project';
    case Event = 'event';
    case Shift = 'shift';
    case Task = 'task';

    /**
     * @return list<array{0: self, 1: string}> kind and the `data` key holding its id
     */
    public static function candidatesFor(NotificationEnum $type): array
    {
        return match ($type) {
            NotificationEnum::NOTIFICATION_ROOM_REQUEST,
            NotificationEnum::NOTIFICATION_CONFLICT => [[self::Event, 'eventId']],
            NotificationEnum::NOTIFICATION_UPSERT_ROOM_REQUEST,
            NotificationEnum::NOTIFICATION_ROOM_ANSWER,
            NotificationEnum::NOTIFICATION_EVENT_CHANGED => [[self::Event, 'eventId'], [self::Project, 'projectId']],
            NotificationEnum::NOTIFICATION_PROJECT,
            NotificationEnum::NOTIFICATION_PUBLIC_RELEVANT,
            NotificationEnum::NOTIFICATION_NEW_TASK,
            NotificationEnum::NOTIFICATION_BUDGET_STATE_CHANGED,
            NotificationEnum::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED,
            NotificationEnum::NOTIFICATION_CONTRACTS_DOCUMENT_CHANGED,
            NotificationEnum::NOTIFICATION_SHIFT_OPEN_DEMAND,
            NotificationEnum::NOTIFICATION_EXTERNAL_TAB_COMPONENT_UPDATED => [[self::Project, 'projectId']],
            NotificationEnum::NOTIFICATION_TASK_REMINDER,
            NotificationEnum::NOTIFICATION_TASK_CHANGED => [[self::Task, 'taskId']],
            NotificationEnum::NOTIFICATION_SHIFT_CHANGED => [[self::Shift, 'shiftId'], [self::Project, 'projectId']],
            NotificationEnum::NOTIFICATION_SHIFT_INFRINGEMENT,
            NotificationEnum::NOTIFICATION_SHIFT_CONFLICT,
            NotificationEnum::NOTIFICATION_SHIFT_WORKER_CONFIRMATION => [[self::Shift, 'shiftId']],
            default => [],
        };
    }
}
