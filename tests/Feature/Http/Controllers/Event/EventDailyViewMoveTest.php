<?php

namespace Tests\Feature\Http\Controllers\Event;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Tagesansicht: Termine per Drag & Drop auf eine andere Uhrzeit, einen anderen Tag oder in einen anderen
 * Raum ziehen. Die Dauer bleibt, die Rechte entsprechen denen des Terminfensters.
 */
final class EventDailyViewMoveTest extends FeatureTestCase
{
    private function event(array $attributes = []): Event
    {
        return Event::factory()->create(array_replace([
            'room_id' => Room::factory()->create(['everyone_can_book' => false])->id,
            'user_id' => User::factory()->create()->id,
            'is_planning' => false,
            'occupancy_option' => false,
            'allDay' => false,
            'is_series' => false,
            'start_time' => Carbon::parse('2027-03-10 10:00:00'),
            'end_time' => Carbon::parse('2027-03-10 12:30:00'),
        ], $attributes));
    }

    private function assertTimes(Event $event, string $start, string $end): void
    {
        $event->refresh();
        $this->assertSame($start, Carbon::parse($event->start_time)->format('Y-m-d H:i'));
        $this->assertSame($end, Carbon::parse($event->end_time)->format('Y-m-d H:i'));
    }

    #[Test]
    public function guests_cannot_move_events(): void
    {
        $event = $this->event();

        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-10 14:00'])
            ->assertUnauthorized();
    }

    #[Test]
    public function moving_to_another_time_keeps_the_duration(): void
    {
        $this->actingAsAdmin();
        $event = $this->event();

        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-10 14:15'])
            ->assertOk()
            ->assertJson(['moved' => true, 'became_room_request' => false]);

        $this->assertTimes($event, '2027-03-10 14:15', '2027-03-10 16:45');
    }

    #[Test]
    public function an_event_without_room_moves_in_time_and_stays_without_room(): void
    {
        $this->actingAsAdmin();
        $event = $this->event(['room_id' => null]);

        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-10 14:15'])
            ->assertOk()
            ->assertJson(['moved' => true]);

        $this->assertTimes($event, '2027-03-10 14:15', '2027-03-10 16:45');
        $this->assertNull($event->room_id);
    }

    #[Test]
    public function an_event_without_room_can_be_dragged_into_a_room(): void
    {
        $this->actingAsAdmin();
        $event = $this->event(['room_id' => null]);
        $room = Room::factory()->create();

        $this->patchJson(route('events.daily-view.move', $event), [
            'start' => '2027-03-10 10:00',
            'room_id' => $room->id,
        ])->assertOk()->assertJson(['moved' => true]);

        $this->assertSame($room->id, $event->refresh()->room_id);
    }

    #[Test]
    public function moving_to_another_room_and_day_changes_both(): void
    {
        $this->actingAsAdmin();
        $event = $this->event();
        $otherRoom = Room::factory()->create();

        $this->patchJson(route('events.daily-view.move', $event), [
            'start' => '2027-03-11 09:00',
            'room_id' => $otherRoom->id,
        ])->assertOk()->assertJson(['moved' => true]);

        $this->assertTimes($event, '2027-03-11 09:00', '2027-03-11 11:30');
        $this->assertSame($otherRoom->id, $event->room_id);
    }

    #[Test]
    public function dropping_at_the_same_place_changes_nothing(): void
    {
        $this->actingAsAdmin();
        $event = $this->event();
        $updatedAt = $event->updated_at;

        $this->travel(5)->minutes();
        $this->patchJson(route('events.daily-view.move', $event), [
            'start' => '2027-03-10 10:00',
            'room_id' => $event->room_id,
        ])->assertOk()->assertJson(['moved' => false]);

        $this->assertTrue($updatedAt->equalTo($event->fresh()->updated_at));
    }

    #[Test]
    public function start_and_room_are_validated(): void
    {
        $this->actingAsAdmin();
        $event = $this->event();

        $this->patchJson(route('events.daily-view.move', $event), [])
            ->assertUnprocessable()->assertJsonValidationErrors(['start']);
        $this->patchJson(route('events.daily-view.move', $event), ['start' => '10.03.2027 14:00'])
            ->assertUnprocessable()->assertJsonValidationErrors(['start']);
        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-10 14:00', 'room_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors(['room_id']);
    }

    #[Test]
    public function all_day_and_multi_day_events_move_by_whole_days_and_between_rooms(): void
    {
        $this->actingAsAdmin();
        $otherRoom = Room::factory()->create(['everyone_can_book' => true]);
        $allDay = $this->event(['allDay' => true]);
        $multiDay = $this->event(['end_time' => Carbon::parse('2027-03-12 12:00:00')]);

        $this->patchJson(route('events.daily-view.move', $allDay), [
            'start' => '2027-03-11 10:00',
            'room_id' => $otherRoom->id,
        ])->assertOk()->assertJson(['moved' => true]);
        $this->assertSame('2027-03-11', Carbon::parse($allDay->fresh()->start_time)->format('Y-m-d'));
        $this->assertSame($otherRoom->id, $allDay->fresh()->room_id);
        $this->assertTrue((bool) $allDay->fresh()->allDay);

        $this->patchJson(route('events.daily-view.move', $multiDay), ['start' => '2027-03-08 10:00'])
            ->assertOk()->assertJson(['moved' => true]);
        $this->assertTimes($multiDay, '2027-03-08 10:00', '2027-03-10 12:00');
    }

    #[Test]
    public function all_day_and_multi_day_events_keep_their_time_of_day(): void
    {
        $this->actingAsAdmin();
        $allDay = $this->event(['allDay' => true]);
        $multiDay = $this->event(['end_time' => Carbon::parse('2027-03-12 12:00:00')]);

        foreach ([$allDay, $multiDay] as $event) {
            $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-10 14:00'])
                ->assertUnprocessable()->assertJsonValidationErrors(['start']);
            $this->assertSame('2027-03-10 10:00', Carbon::parse($event->fresh()->start_time)->format('Y-m-d H:i'));
        }
    }

    #[Test]
    public function a_user_without_edit_rights_cannot_move_a_foreign_event(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_REQUEST]);
        $event = $this->event();

        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-10 14:00'])
            ->assertForbidden();

        $this->assertTimes($event, '2027-03-10 10:00', '2027-03-10 12:30');
    }

    #[Test]
    public function the_basics_right_moves_the_time_on_the_same_day_only(): void
    {
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);
        $event = $this->event();
        $otherRoom = Room::factory()->create(['everyone_can_book' => true]);

        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-10 11:00'])
            ->assertOk()->assertJson(['moved' => true]);
        $this->assertTimes($event, '2027-03-10 11:00', '2027-03-10 13:30');

        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-11 11:00'])
            ->assertForbidden();
        $this->patchJson(route('events.daily-view.move', $event), [
            'start' => '2027-03-10 11:00',
            'room_id' => $otherRoom->id,
        ])->assertForbidden();

        $this->assertTimes($event, '2027-03-10 11:00', '2027-03-10 13:30');
        $this->assertNotSame($otherRoom->id, $event->room_id);
    }

    #[Test]
    public function the_creator_cannot_drag_an_event_into_a_room_without_booking_rights_there(): void
    {
        $user = $this->actingAsUserWith([]);
        $event = $this->event(['user_id' => $user->id]);
        $closedRoom = Room::factory()->create(['everyone_can_book' => false]);

        $this->patchJson(route('events.daily-view.move', $event), [
            'start' => '2027-03-10 10:00',
            'room_id' => $closedRoom->id,
        ])->assertForbidden();

        $this->assertNotSame($closedRoom->id, $event->fresh()->room_id);
    }

    #[Test]
    public function a_creator_without_direct_booking_right_turns_the_moved_event_into_a_room_request(): void
    {
        $user = $this->actingAsUserWith([PermissionEnum::EVENT_REQUEST]);
        $event = $this->event(['user_id' => $user->id]);

        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-10 15:00'])
            ->assertOk()
            ->assertJson(['moved' => true, 'became_room_request' => true]);

        $this->assertTimes($event, '2027-03-10 15:00', '2027-03-10 17:30');
        $this->assertTrue((bool) $event->occupancy_option);
    }

    #[Test]
    public function a_moved_series_event_is_protected_as_exception(): void
    {
        $this->actingAsAdmin();
        $event = $this->event(['is_series' => true]);

        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-10 16:00'])->assertOk();

        $this->assertTrue((bool) $event->fresh()->is_series_exception);
    }

    /**
     * Schichten sind eigenständig und hängen nicht an Terminen: sie bleiben beim Verschieben stehen.
     */
    #[Test]
    public function shifts_in_the_room_stay_where_they_are(): void
    {
        $this->actingAsAdmin();
        $event = $this->event();
        $shift = Shift::factory()->create([
            'room_id' => $event->room_id,
            'start_date' => '2027-03-10',
            'end_date' => '2027-03-10',
            'start' => '10:00',
            'end' => '12:30',
        ]);
        $before = $shift->fresh()->only(['room_id', 'start_date', 'end_date', 'start', 'end']);

        $this->patchJson(route('events.daily-view.move', $event), ['start' => '2027-03-11 14:00'])->assertOk();

        $this->assertEquals($before, $shift->fresh()->only(['room_id', 'start_date', 'end_date', 'start', 'end']));
    }
}
