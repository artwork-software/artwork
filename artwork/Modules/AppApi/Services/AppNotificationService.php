<?php

namespace Artwork\Modules\AppApi\Services;

use Artwork\Modules\AppApi\Enums\NotificationTargetKind;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\DatabaseNotificationService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The user's unread notifications as plain text. Archiving ("Erledigt") follows the web: only
 * notifications without a decision button can be archived; the others are answered in the web.
 */
class AppNotificationService
{
    /** The app shows the newest ones; older unread ones stay in the web's list. */
    private const LIMIT = 50;

    public function __construct(private readonly DatabaseNotificationService $databaseNotificationService)
    {
    }

    /**
     * @return array{notifications: list<array<string, mixed>>, unread: int}
     */
    public function unread(User $user): array
    {
        $unread = $user->notifications()->whereNull('read_at');
        $notifications = (clone $unread)
            ->reorder('created_at', 'desc')
            ->limit(self::LIMIT)
            ->get(['id', 'data', 'created_at']);
        $targets = $this->targets($notifications);

        return [
            'notifications' => $notifications
                ->map(fn (DatabaseNotification $notification): array => [
                    ...$this->serialize($notification),
                    'target' => $targets[$notification->getKey()] ?? null,
                ])
                ->values()
                ->all(),
            'unread' => $unread->count(),
        ];
    }

    /** Archives one of the user's notifications, like "Erledigt" in the web. */
    public function archive(User $user, string $notificationId): bool
    {
        $notification = $user->notifications()->find($notificationId);
        if (!$notification instanceof DatabaseNotification) {
            return false;
        }
        if (!$this->databaseNotificationService->isArchivable($notification)) {
            return false;
        }

        $notification->markAsRead();

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(DatabaseNotification $notification): array
    {
        $data = $notification->getAttribute('data');

        return [
            'id' => $notification->getKey(),
            'title' => (string) ($data['title'] ?? ''),
            'lines' => $this->lines($data['description'] ?? []),
            'group' => isset($data['groupType']) ? (string) $data['groupType'] : null,
            'created_at' => Carbon::parse($notification->getAttribute('created_at'))->toIso8601String(),
            'can_archive' => $this->databaseNotificationService->isArchivable($notification),
        ];
    }

    /**
     * What each notification opens in the app: the first of its type's candidates
     * (NotificationTargetKind::candidatesFor) that still exists, with the project it belongs to.
     * Rights are not checked here; the screens it opens check them.
     *
     * @param Collection<int, DatabaseNotification> $notifications
     * @return array<string, array{kind: string, id: int, project_id: int|null}>
     */
    private function targets(Collection $notifications): array
    {
        $candidates = $notifications->mapWithKeys(static function (DatabaseNotification $notification): array {
            $data = $notification->getAttribute('data');
            $type = NotificationEnum::tryFrom((string) ($data['type'] ?? ''));
            $ids = [];
            foreach ($type === null ? [] : NotificationTargetKind::candidatesFor($type) as [$kind, $key]) {
                $id = filter_var($data[$key] ?? null, FILTER_VALIDATE_INT);
                if ($id !== false) {
                    $ids[] = [$kind, $id];
                }
            }

            return [$notification->getKey() => $ids];
        });
        $idsOf = static fn (NotificationTargetKind $kind): array => $candidates
            ->flatten(1)
            ->filter(static fn (array $candidate): bool => $candidate[0] === $kind)
            ->map(static fn (array $candidate): int => $candidate[1])
            ->unique()
            ->values()
            ->all();

        // Project of every target that still exists, by kind and id
        $projectOf = [
            NotificationTargetKind::Project->value => Project::query()
                ->whereKey($idsOf(NotificationTargetKind::Project))
                ->pluck('id', 'id'),
            NotificationTargetKind::Event->value => Event::query()
                ->whereKey($idsOf(NotificationTargetKind::Event))
                ->pluck('project_id', 'id'),
            NotificationTargetKind::Shift->value => Shift::query()
                ->whereKey($idsOf(NotificationTargetKind::Shift))
                ->pluck('project_id', 'id'),
            NotificationTargetKind::Task->value => Task::query()
                ->whereKey($idsOf(NotificationTargetKind::Task))
                ->join('checklists', 'checklists.id', '=', 'tasks.checklist_id')
                ->pluck('checklists.project_id', 'tasks.id'),
        ];

        return $candidates
            ->map(static function (array $ids) use ($projectOf): ?array {
                foreach ($ids as [$kind, $id]) {
                    if ($projectOf[$kind->value]->has($id)) {
                        $projectId = $projectOf[$kind->value]->get($id);

                        return [
                            'kind' => $kind->value,
                            'id' => $id,
                            'project_id' => $projectId === null ? null : (int) $projectId,
                        ];
                    }
                }

                return null;
            })
            ->filter()
            ->all();
    }

    /**
     * The description entries' texts in their order; links lose their target, the app has no web pages.
     *
     * @return list<string>
     */
    private function lines(mixed $description): array
    {
        if (!is_array($description)) {
            return [];
        }

        $lines = [];
        foreach ($description as $entry) {
            $text = is_array($entry) ? trim((string) ($entry['title'] ?? '')) : '';
            if ($text !== '') {
                $lines[] = $text;
            }
        }

        return $lines;
    }
}
