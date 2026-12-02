<?php

namespace App\Events;

use Artwork\Modules\User\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

/**
 * Online-Status einer Person. Gleiche Sichtregel wie GET /api/user-status/{id}: der Sammelkanal
 * `users.status` steht nur Dienstplan-Betrachter:innen offen (routes/channels.php), Chat-Partner:innen
 * bekommen den Status über ihren persönlichen Kanal `user.{id}`.
 */
class UserStatusUpdated implements ShouldBroadcastNow
{
    use SerializesModels;

    public $userId;
    public $status;

    public function __construct($userId, $status)
    {
        $this->userId = $userId;
        $this->status = $status;
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('users.status')];

        foreach ($this->chatPartnerIds() as $partnerId) {
            $channels[] = new PrivateChannel('user.' . $partnerId);
        }

        return $channels;
    }

    /**
     * Aktive Personen, die mit dieser Person einen Chat teilen.
     *
     * @return list<int>
     */
    private function chatPartnerIds(): array
    {
        $userId = (int) $this->userId;

        return User::query()
            ->whereNull('users.deactivated_at')
            ->whereKeyNot($userId)
            ->whereIn('users.id', static fn ($query) => $query->select('partner.user_id')
                ->from('chat_users as partner')
                ->join('chat_users as own', 'own.chat_id', '=', 'partner.chat_id')
                ->where('own.user_id', $userId))
            ->pluck('users.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
