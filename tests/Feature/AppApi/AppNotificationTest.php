<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Event\Models\Event as EventModel;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\User\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Notifications in the app: the unread ones as text, archived with "Erledigt" like in the web. */
final class AppNotificationTest extends TestCase
{
    #[Test]
    public function unreadNotificationsComeAsTextNewestFirst(): void
    {
        $user = $this->actingAsApiUserWith();
        $this->notify($user, 'Termin geändert', [
            ['type' => 'link', 'title' => 'Raum A', 'href' => 'https://example.org/rooms/1'],
            ['type' => 'string', 'title' => '08.07.2026 17:00 - 23:00', 'href' => null],
        ], createdAt: '2026-11-30 10:00:00');
        $this->notify($user, 'Neue Aufgabe', [], createdAt: '2026-12-01 09:00:00');
        $this->notify($user, 'Gelesen', [], readAt: '2026-12-01 09:30:00');
        $this->notify(User::factory()->create(), 'Fremd', []);

        $this->getJson(route('app.v1.notifications'))
            ->assertOk()
            ->assertJsonPath('unread', 2)
            ->assertJsonCount(2, 'notifications')
            ->assertJsonPath('notifications.0.title', 'Neue Aufgabe')
            ->assertJsonPath('notifications.1.title', 'Termin geändert')
            ->assertJsonPath('notifications.1.lines', ['Raum A', '08.07.2026 17:00 - 23:00'])
            ->assertJsonPath('notifications.1.group', 'EVENTS')
            ->assertJsonPath('notifications.1.can_archive', true);
    }

    #[Test]
    public function archivingFollowsTheWebAndOnlyTouchesOwnNotifications(): void
    {
        $user = $this->actingAsApiUserWith();
        $plain = $this->notify($user, 'Termin geändert', []);
        // A button outside DatabaseNotificationService::ARCHIVABLE_BUTTONS needs an answer in the web
        $decision = $this->notify($user, 'Freigabe', [], buttons: ['approve_in_web']);
        $foreign = $this->notify(User::factory()->create(), 'Fremd', []);

        $this->postJson(route('app.v1.notifications.archive', $plain->id))->assertNoContent();
        $this->assertNotNull($plain->fresh()->read_at);

        // Someone else's notification does not exist here
        $this->postJson(route('app.v1.notifications.archive', $decision->id))->assertNotFound();
        $this->postJson(route('app.v1.notifications.archive', $foreign->id))->assertNotFound();
        $this->assertNull($decision->fresh()->read_at);
        $this->assertNull($foreign->fresh()->read_at);

        $this->getJson(route('app.v1.notifications'))
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('notifications.0.can_archive', false);
        // The dashboard counts the same unread ones, not only today's
        $this->getJson(route('app.v1.dashboard'))->assertJsonPath('unread_notifications', 1);
    }

    #[Test]
    public function notificationsLinkToWhatTheirTypeIsAbout(): void
    {
        $user = $this->actingAsApiUserWith();
        $project = Project::factory()->create();
        $event = EventModel::factory()->create(['project_id' => $project->id]);
        $shift = Shift::factory()->create(['project_id' => $project->id]);
        $task = Task::factory()->create(['checklist_id' => Checklist::factory()->create(['project_id' => null])->id]);
        $gone = EventModel::factory()->create(['project_id' => $project->id]);
        $gone->delete();

        $cases = [
            'room request' => [NotificationEnum::NOTIFICATION_ROOM_REQUEST, ['eventId' => $event->id],
                ['kind' => 'event', 'id' => $event->id, 'project_id' => $project->id]],
            // A stale project id from an earlier notification does not count for room requests
            'room request, event gone' => [
                NotificationEnum::NOTIFICATION_ROOM_REQUEST,
                ['eventId' => $gone->id, 'projectId' => $project->id],
                null,
            ],
            'answer to a deleted date' => [
                NotificationEnum::NOTIFICATION_ROOM_ANSWER,
                ['eventId' => $gone->id, 'projectId' => $project->id],
                ['kind' => 'project', 'id' => $project->id, 'project_id' => $project->id],
            ],
            'project' => [
                NotificationEnum::NOTIFICATION_PROJECT,
                ['projectId' => $project->id, 'eventId' => $event->id],
                ['kind' => 'project', 'id' => $project->id, 'project_id' => $project->id],
            ],
            'shift' => [NotificationEnum::NOTIFICATION_SHIFT_CHANGED, ['shiftId' => $shift->id],
                ['kind' => 'shift', 'id' => $shift->id, 'project_id' => $project->id]],
            'task' => [NotificationEnum::NOTIFICATION_TASK_REMINDER, ['taskId' => $task->id],
                ['kind' => 'task', 'id' => $task->id, 'project_id' => null]],
            'team' => [NotificationEnum::NOTIFICATION_TEAM, ['projectId' => $project->id], null],
        ];
        foreach ($cases as $title => [$type, $ids]) {
            $this->notify($user, $title, [], data: ['type' => $type->value, ...$ids]);
        }

        $targets = collect($this->getJson(route('app.v1.notifications'))->assertOk()->json('notifications'))
            ->pluck('target', 'title');
        foreach ($cases as $title => [, , $target]) {
            $this->assertSame($target, $targets[$title], $title);
        }
    }

    /**
     * @param list<array{type: string, title: string, href: string|null}> $description
     * @param array<string, mixed> $data
     * @param list<string> $buttons
     */
    private function notify(
        User $user,
        string $title,
        array $description,
        array $buttons = ['show_project'],
        ?string $createdAt = null,
        ?string $readAt = null,
        array $data = [],
    ): DatabaseNotification {
        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'Tests\\AppNotification',
            'data' => [
                'groupType' => 'EVENTS',
                'title' => $title,
                'description' => $description,
                'buttons' => $buttons,
                ...$data,
            ],
            'read_at' => $readAt,
        ]);
        if ($createdAt !== null) {
            $notification->forceFill(['created_at' => $createdAt])->save();
        }

        return $notification;
    }
}
