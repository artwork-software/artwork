<?php

namespace Artwork\Modules\Notification\Repositories;

use Artwork\Core\Database\Repository\BaseRepository;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Notifications\DatabaseNotification;

class DatabaseNotificationRepository extends BaseRepository
{
    public function __construct(private readonly DatabaseNotification $databaseNotification)
    {
    }

    public function getNewModelInstance(): DatabaseNotification
    {
        return $this->databaseNotification->newInstance();
    }

    public function getNewModelQuery(): BaseBuilder|Builder
    {
        return $this->databaseNotification->newModelQuery();
    }

    public function deleteByKeyForNotifiable(string $notificationKey, User $notifiable): bool
    {
        $databaseNotification = $this->getNewModelQuery()
            ->where('notifiable_type', $notifiable->getMorphClass())
            ->where('notifiable_id', $notifiable->getKey())
            ->whereJsonContains('data->notificationKey', $notificationKey)
            ->first();

        return $databaseNotification !== null && (bool) $databaseNotification->delete();
    }

    /**
     * Bulk-deletes up to $chunkSize archived notifications older than the given date in a single
     * DELETE statement (no model hydration). Returns the number of deleted rows so the caller can
     * loop until the table is drained while keeping each transaction small.
     */
    public function deleteArchivedOlderThan(Carbon $carbon, int $chunkSize = 2000): int
    {
        return $this->getNewModelQuery()
            ->whereNotNull('read_at')
            ->where('read_at', '<', $carbon)
            ->limit($chunkSize)
            ->delete();
    }

    /**
     * Bulk-deletes up to $chunkSize unread notifications older than the given date in a single
     * DELETE statement. Returns the number of deleted rows.
     */
    public function deleteUnreadOlderThan(Carbon $carbon, int $chunkSize = 2000): int
    {
        return $this->getNewModelQuery()
            ->whereNull('read_at')
            ->where('created_at', '<', $carbon)
            ->limit($chunkSize)
            ->delete();
    }
}
