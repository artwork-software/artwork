<?php

namespace Artwork\Modules\Chat\Events;

use Artwork\Modules\Chat\Models\Chat;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Ein Mitglied hat einen Gruppenchat verlassen. Geht an die persönlichen Kanäle der übrigen Mitglieder,
 * damit sie die Teilnehmerliste ohne Neuladen aktualisieren, und an die austretende Person selbst
 * (andere Tabs schließen den Chat).
 */
class ChatMemberLeft implements ShouldBroadcastNow
{
    public function __construct(
        public int $chatId,
        public int $userId,
    ) {
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return Chat::memberChannels($this->chatId, [$this->userId]);
    }

    public function broadcastAs(): string
    {
        return 'member.left';
    }

    /**
     * @return array{chat_id: int, user_id: int}
     */
    public function broadcastWith(): array
    {
        return [
            'chat_id' => $this->chatId,
            'user_id' => $this->userId,
        ];
    }
}
