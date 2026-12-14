<?php

namespace Tests\Feature\Http\Controllers\Room;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Collision\Service\CollisionService;
use Artwork\Modules\Room\Models\Room;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Konflikt-Details im Termin-Dialog: die überschneidenden Termine im gewählten Raum (Datum, Zeiten, Name,
 * Terminart, Projekt), nachgeladen erst bei einem Konflikt.
 */
final class RoomCollisionEventsTest extends FeatureTestCase
{
    /**
     * Zeitraum 10–12 Uhr Ortszeit (Europe/Berlin, Winterzeit) als UTC-Zeitstempel wie aus dem Termin-Dialog.
     *
     * @return array<string, mixed>
     */
    private function periodQuery(array $overrides = []): array
    {
        return array_merge([
            'start' => '2027-01-12T09:00:00.000Z',
            'end' => '2027-01-12T11:00:00.000Z',
        ], $overrides);
    }

    #[Test]
    public function guests_get_no_collision_details(): void
    {
        $room = Room::factory()->create();

        $this->getJson(route('collisions.room.events', ['room' => $room->id, ...$this->periodQuery()]))
            ->assertUnauthorized();
    }

    #[Test]
    public function it_lists_the_overlapping_events_of_the_room_with_type_and_project(): void
    {
        $this->actingAsAdmin();
        $room = Room::factory()->create();
        $otherRoom = Room::factory()->create();
        $eventType = EventType::factory()->create(['name' => 'Probe', 'hex_code' => '#ff0000']);
        $project = Project::factory()->create(['name' => 'Faust']);

        Event::factory()->create([
            'room_id' => $room->id,
            'eventName' => 'Hauptprobe',
            'event_type_id' => $eventType->id,
            'project_id' => $project->id,
            'start_time' => '2027-01-12 11:00:00',
            'end_time' => '2027-01-12 13:30:00',
            'allDay' => false,
        ]);
        // anderer Raum, gleicher Zeitraum: kein Konflikt
        Event::factory()->create([
            'room_id' => $otherRoom->id,
            'start_time' => '2027-01-12 10:00:00',
            'end_time' => '2027-01-12 12:00:00',
        ]);
        // gleicher Raum, später: kein Konflikt
        Event::factory()->create([
            'room_id' => $room->id,
            'start_time' => '2027-01-12 12:00:00',
            'end_time' => '2027-01-12 14:00:00',
        ]);

        $this->getJson(route('collisions.room.events', ['room' => $room->id, ...$this->periodQuery()]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('hidden', 0)
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.name', 'Hauptprobe')
            ->assertJsonPath('events.0.start_date', '2027-01-12')
            ->assertJsonPath('events.0.start_time', '11:00')
            ->assertJsonPath('events.0.end_time', '13:30')
            ->assertJsonPath('events.0.event_type.name', 'Probe')
            ->assertJsonPath('events.0.event_type.color', '#ff0000')
            ->assertJsonPath('events.0.project.name', 'Faust');
    }

    #[Test]
    public function the_edited_event_itself_is_not_listed(): void
    {
        $this->actingAsAdmin();
        $room = Room::factory()->create();
        $event = Event::factory()->create([
            'room_id' => $room->id,
            'start_time' => '2027-01-12 10:00:00',
            'end_time' => '2027-01-12 12:00:00',
        ]);

        $this->getJson(route('collisions.room.events', [
            'room' => $room->id,
            ...$this->periodQuery(['currentEventId' => $event->id]),
        ]))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonCount(0, 'events');
    }

    #[Test]
    public function the_list_is_capped_but_the_total_counts_every_conflict(): void
    {
        $this->actingAsAdmin();
        $room = Room::factory()->create();
        Event::factory()->count(CollisionService::MAX_LISTED_COLLISIONS + 2)->create([
            'room_id' => $room->id,
            'start_time' => '2027-01-12 10:30:00',
            'end_time' => '2027-01-12 11:30:00',
        ]);

        $this->getJson(route('collisions.room.events', ['room' => $room->id, ...$this->periodQuery()]))
            ->assertOk()
            ->assertJsonPath('total', CollisionService::MAX_LISTED_COLLISIONS + 2)
            ->assertJsonCount(CollisionService::MAX_LISTED_COLLISIONS, 'events');
    }

    #[Test]
    public function planned_events_are_counted_but_not_shown_without_planning_calendar_right(): void
    {
        $this->actingAsUserWith([]);
        $room = Room::factory()->create();
        Event::factory()->create([
            'room_id' => $room->id,
            'eventName' => 'Geheim geplant',
            'is_planning' => true,
            'start_time' => '2027-01-12 10:00:00',
            'end_time' => '2027-01-12 12:00:00',
        ]);

        $this->getJson(route('collisions.room.events', ['room' => $room->id, ...$this->periodQuery()]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('hidden', 1)
            ->assertJsonCount(0, 'events');
    }

    #[Test]
    public function planned_events_are_shown_with_planning_calendar_right(): void
    {
        $this->actingAsUserWith([PermissionEnum::CAN_SEE_PLANNING_CALENDAR]);
        $room = Room::factory()->create();
        Event::factory()->create([
            'room_id' => $room->id,
            'is_planning' => true,
            'start_time' => '2027-01-12 10:00:00',
            'end_time' => '2027-01-12 12:00:00',
        ]);

        $this->getJson(route('collisions.room.events', ['room' => $room->id, ...$this->periodQuery()]))
            ->assertOk()
            ->assertJsonPath('hidden', 0)
            ->assertJsonPath('events.0.is_planning', true);
    }

    #[Test]
    public function the_period_is_validated(): void
    {
        $this->actingAsAdmin();
        $room = Room::factory()->create();

        $this->getJson(route('collisions.room.events', [
            'room' => $room->id,
            'start' => '2027-01-12T11:00:00.000Z',
            'end' => '2027-01-12T09:00:00.000Z',
        ]))->assertUnprocessable()->assertJsonValidationErrors('end');
    }
}
