<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;
use Artwork\Modules\Chat\Models\Chat;
use Artwork\Modules\Chat\Models\ChatMessage;

class MessageRead implements ShouldBroadcastNow
{
    use SerializesModels;

    public $messageId;
    public $readerId;
    public $chatId;
    public $readAt;

    public function __construct(ChatMessage $message, int $readerId, $readAt)
    {
        $this->messageId = $message->id;
        $this->readerId = $readerId;
        $this->chatId = $message->chat_id;
        $this->readAt = $readAt;
    }

    /**
     * An die persönlichen Kanäle der aktuellen Mitglieder (Chat::memberChannels).
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return Chat::memberChannels((int) $this->chatId);
    }

    public function broadcastAs()
    {
        return 'message.read';
    }

    public function broadcastWith()
    {
        return [
            'chat_id' => $this->chatId,
            'message_id' => $this->messageId,
            'reader_id' => $this->readerId,
            'read_at' => $this->readAt,
        ];
    }
}
