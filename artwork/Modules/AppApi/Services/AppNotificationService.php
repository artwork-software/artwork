<?php

namespace Artwork\Modules\AppApi\Services;

use Artwork\Modules\Notification\Services\DatabaseNotificationService;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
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

        return [
            'notifications' => (clone $unread)
                ->reorder('created_at', 'desc')
                ->limit(self::LIMIT)
                ->get(['id', 'data', 'created_at'])
                ->map(fn (DatabaseNotification $notification): array => $this->serialize($notification))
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
