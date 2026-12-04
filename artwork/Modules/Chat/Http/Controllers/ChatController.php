<?php

namespace Artwork\Modules\Chat\Http\Controllers;

use App\Events\MessageRead;
use App\Events\NewChatMessage;
use App\Events\ChatCreated;
use App\Http\Controllers\Controller;
use Artwork\Modules\Chat\Events\ChatMemberLeft;
use Artwork\Modules\Chat\Http\Requests\StoreChatRequest;
use Artwork\Modules\Chat\Http\Requests\UpdateChatRequest;
use Artwork\Modules\Chat\Models\Chat;
use Artwork\Modules\Chat\Models\ChatMessage;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\Request;
use Illuminate\Auth\AuthManager;
use Inertia\Inertia;
use Illuminate\Support\Facades\Crypt;
use Artwork\Modules\Shift\Support\SafeBroadcast;

class ChatController extends Controller
{
    public function __construct(
        private readonly AuthManager $auth,
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): void
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): void
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function storeChat(StoreChatRequest $request): \Illuminate\Http\JsonResponse
    {
        $currentUserId = $this->auth->id();

        // Akzeptiere Array aus reinen IDs
        $userIds = collect($request->input('users'))
            ->push($currentUserId)
            ->unique()
            ->sort()
            ->values();

        // Suche existierenden Chat mit exakt diesen Teilnehmern
        $existingChat = Chat::whereHas('users', function ($q) use ($userIds): void {
            $q->whereIn('users.id', $userIds);
        }, '=', $userIds->count())
            // eine auf zwei Personen geschrumpfte Gruppe ist kein Direktchat dieser beiden
            ->where('is_group', $userIds->count() > 2)
            ->with('users') // wichtig für .users->pluck() später
            ->withCount('users')
            ->get()
            ->filter(function ($chat) use ($userIds) {
                return $chat->users_count === $userIds->count() &&
                    $chat->users->pluck('id')->sort()->values()->toArray() === $userIds->toArray();
            })
            ->first();

        if ($existingChat) {
            return response()->json(['chat' => $existingChat]);
        }

        $chat = Chat::create([
            'name' => $request->name ?? 'Kein Name',
            'created_by' => $currentUserId,
        ]);

        $chat->users()->attach($userIds);

        if ($userIds->count() === 2) {
            // Einzelchat (1 anderer + currentUser)
            $otherUser = User::find($userIds->first() === $currentUserId ? $userIds[1] : $userIds[0]);
            $chat->update([
                'name' => $otherUser?->name ?? 'Privater Chat',
                'is_group' => false,
            ]);
        } else {
            $chat->update(['is_group' => true]);
        }

        // NEU: Nutzer laden und Broadcast senden
        $chat->load('users');
        SafeBroadcast::send(new ChatCreated($chat));

        return response()->json(['chat' => $chat]);
    }


    /**
     * Display the specified resource.
     */
    public function show(Chat $chat): void
    {
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Chat $chat): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateChatRequest $request, Chat $chat)
    {
        // Authorization and validation are now handled by UpdateChatRequest
        $chat->update([
            'name' => $request->validated()['name'],
        ]);

        // Reload the chat with relationships
        $chat->load('users');

        return response()->json([
            'message' => 'Group chat renamed successfully',
            'chat' => $chat,
        ]);
    }

    /**
     * Löscht einen Gruppenchat samt Verlauf für alle. Nur durch die anlegende Person, siehe
     * Chat::canBeDeletedBy(). Alle anderen Mitglieder können den Chat nur verlassen.
     */
    public function destroy(Chat $chat): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $this->auth->user();

        if (!$chat->hasMember($user)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        // Only allow deleting group chats
        if (!$chat->is_group) {
            return response()->json(['error' => 'Can only delete group chats'], 400);
        }

        if (!$chat->canBeDeletedBy($user)) {
            return response()->json(['error' => 'Only the creator can delete this group chat'], 403);
        }

        $chatId = $chat->id;
        $this->deleteChatWithHistory($chat);

        return response()->json([
            'message' => 'Group chat deleted successfully',
            'chat_id' => $chatId,
        ]);
    }

    /**
     * Entfernt die eigene Mitgliedschaft aus einem Gruppenchat. Der Verlauf bleibt für die übrigen
     * Mitglieder erhalten. Verlässt das letzte Mitglied den Chat, wird er samt Verlauf gelöscht.
     */
    public function leave(Chat $chat): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $this->auth->user();

        $chat->abortUnlessMember($user);

        if (!$chat->is_group) {
            return response()->json(['error' => 'Can only leave group chats'], 400);
        }

        $chatId = $chat->id;
        $chat->users()->detach($user->id);

        $chatDeleted = !$chat->users()->exists();
        if ($chatDeleted) {
            $this->deleteChatWithHistory($chat);
        } else {
            SafeBroadcast::send(new ChatMemberLeft($chatId, $user->id));
        }

        return response()->json([
            'message' => 'Group chat left successfully',
            'chat_id' => $chatId,
            'chat_deleted' => $chatDeleted,
        ]);
    }

    /**
     * Löscht Lesebestätigungen, Nachrichten, Mitgliedschaften und den Chat selbst.
     */
    private function deleteChatWithHistory(Chat $chat): void
    {
        $chatId = $chat->id;

        \DB::transaction(function () use ($chat, $chatId): void {
            \DB::table('chat_message_reads')
                ->whereIn('message_id', function ($query) use ($chatId): void {
                    $query->select('id')
                        ->from('chat_messages')
                        ->where('chat_id', $chatId);
                })
                ->delete();

            $chat->messages()->delete();
            $chat->users()->detach();
            $chat->delete();
        });
    }

    public function getChats()
    {
        /** @var User $user */
        $user = $this->auth->user();

        $chats = $user->chats()
            ->with(['users', 'messages' => function ($q): void {
                $q->latest()->limit(1);
            }])
            ->withCount(['messages as unread_count' => function ($q) use ($user): void {
                $q->whereDoesntHave('reads', fn($sub) => $sub->where('user_id', $user->id))
                    ->where('sender_id', '!=', $user->id);
            }])
            ->orderByDesc('updated_at')
            ->get();

        // KORREKT: letzte Nachricht entschlüsseln, als Relation setzen und messages-Relation entfernen
        foreach ($chats as $chat) {
            $last = $chat->messages->first();
            if ($last) {
                $last->setAttribute('message', $this->decryptMessage($last->message));
                $chat->setRelation('last_message', $last);
            } else {
                $chat->setRelation('last_message', null);
            }
            $chat->unsetRelation('messages');
        }

        return response()->json([
            'chats' => $chats,
        ]);
    }

    public function getChatMessages(Chat $chat, Request $request)
    {
        /** @var User $user */
        $user = $this->auth->user();
        $chat->abortUnlessMember($user);

        $messagesPaginator = $chat->messages()
            ->with(['sender', 'reads.user'])
            ->orderByDesc('created_at')
            ->paginate(15);

        // Gelesen markieren (aber NUR was geladen wurde!)
        foreach ($messagesPaginator->items() as $message) {
            if ($message->sender_id !== $user->id && !$message->reads->where('user_id', $user->id)->first()) {
                $message->reads()->create([
                    'user_id' => $user->id,
                    'read_at' => now(),
                ]);
            }
        }

        // Chat ohne große Messages laden
        $chat->load('users');

        // Entschlüsselte Inhalte für die aktuelle Seite bereitstellen
        $messagesPaginator->getCollection()->transform(function ($message) {
            $message->message = $this->decryptMessage($message->message);
            return $message;
        });

        return response()->json([
            'chat' => $chat,
            'messages' => $messagesPaginator,
        ]);
    }

    public function sendMessage(Chat $chat, Request $request)
    {
        $chat->abortUnlessMember($this->auth->user());
        $request->validate(['message' => ['required', 'string', 'max:10000']]);
        // Rohtext; Umbrüche rendert das Frontend per white-space: pre-line.
        $plain = (string) $request->get('message');

        /** @var ChatMessage $message */
        $message = $chat->messages()->create([
            'sender_id' => auth()->id(),
            // Verschlüsselt ablegen
            'message' => $this->encryptMessage($plain),
        ]);

        // Nur die Vorschau laden: die Historie holt das Frontend seitenweise über getChatMessages.
        $chat->load('lastMessage.sender');

        // updated_at aktualisieren, damit Sortierung stimmt
        $chat->touch();

        // Für Broadcast/Response Klartext in-memory setzen (DB bleibt verschlüsselt)
        $message->setAttribute('message', $plain);

        SafeBroadcast::send(new NewChatMessage($message), true);

        return response()->json([
            'message' => $message,
            'chat' => $chat,
        ]);
    }

    public function markAsRead(ChatMessage $message)
    {
        /** @var User $user */
        $user = $this->auth->user();
        abort_unless($message->chat?->hasMember($user) ?? false, 403);

        if (!$message->reads()->where('user_id', $user->id)->exists() && $message->sender_id !== $user->id) {
            $read = $message->reads()->create([
                'user_id' => $user->id,
                'read_at' => now(),
            ]);

            SafeBroadcast::send(new MessageRead($message, $user->id, $read->read_at));
        }

        return response()->noContent();
    }

    public function markMultipleAsRead(Request $request)
    {
        /** @var User $user */
        $user = $this->auth->user();

        $messageIds = $request->input('message_ids', []);
        $readAt = now();

        $messages = ChatMessage::whereIn('id', $messageIds)
            ->where('sender_id', '!=', $user->id)
            // Nur Nachrichten aus Chats, in denen der User Mitglied ist.
            ->whereHas('chat.users', fn ($q) => $q->where('users.id', $user->id))
            ->with('reads')
            ->get();

        foreach ($messages as $message) {
            $alreadyRead = $message->reads->firstWhere('user_id', $user->id);
            if (!$alreadyRead) {
                $read = $message->reads()->create([
                    'user_id' => $user->id,
                    'read_at' => $readAt,
                ]);

                // Wie markAsRead den übersetzten Anzeige-String senden (Cast am Model), nicht den
                // ISO-Zeitstempel – das Frontend zeigt read_at unverändert an
                SafeBroadcast::send(new MessageRead($message, $user->id, $read->read_at));
            }
        }

        return response()->noContent();
    }


    // --- Verschlüsselungs-Helfer ---
    private function encryptMessage(?string $text): string
    {
        return Crypt::encryptString($text ?? '');
    }

    private function decryptMessage(?string $ciphertext): string
    {
        if ($ciphertext === null) {
            return '';
        }
        try {
            return Crypt::decryptString($ciphertext);
        } catch (\Throwable $e) {
            // Fallback für Altbestände (bereits Klartext)
            return $ciphertext;
        }
    }

    public function disableOrEnableChatNotifications(Request $request): void
    {
        /** @var User $user */
        $user = $this->auth->user();

        $enable = $request->boolean('enabled', true);
        $user->update(['chat_push_notification' => $enable]);
    }
}
