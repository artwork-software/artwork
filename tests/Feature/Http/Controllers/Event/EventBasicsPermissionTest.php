<?php

namespace Tests\Feature\Http\Controllers\Event;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Recht „Name, Termintyp und Uhrzeit von Terminen ändern“: kleine Anpassungen an fremden Terminen ohne das
 * volle Bearbeiten-Recht. Alles außer Terminname, Termintyp und Uhrzeit bleibt unverändert.
 */
final class EventBasicsPermissionTest extends FeatureTestCase
{
    private function foreignEvent(array $attributes = []): Event
    {
        return Event::factory()->create(array_replace([
            'room_id' => Room::factory()->create(['everyone_can_book' => false])->id,
            'user_id' => User::factory()->create()->id,
            'is_planning' => false,
            'occupancy_option' => false,
            'allDay' => false,
            'eventName' => 'Probe',
            'description' => 'Ursprüngliche Beschreibung',
            'start_time' => Carbon::parse('2027-03-10 10:00:00'),
            'end_time' => Carbon::parse('2027-03-10 14:00:00'),
        ], $attributes));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(Event $event, array $overrides = []): array
    {
        return array_replace([
            'start' => Carbon::parse($event->start_time)->format('Y-m-d H:i'),
            'end' => Carbon::parse($event->end_time)->format('Y-m-d H:i'),
            'projectIdMandatory' => false,
            'creatingProject' => false,
            'eventNameMandatory' => false,
            'eventTypeId' => $event->event_type_id,
            'roomId' => $event->room_id,
            'title' => $event->name,
            'eventName' => $event->eventName,
            'description' => $event->description,
            'isOption' => false,
            'allDay' => false,
            'noNotifications' => true,
        ], $overrides);
    }

    #[Test]
    public function userWithoutAnyEditRightCannotUpdateAForeignEvent(): void
    {
        $event = $this->foreignEvent();
        $this->actingAsUserWith([PermissionEnum::EVENT_REQUEST]);

        $this->putJson(route('events.update', $event), $this->payload($event, ['eventName' => 'Neu']))
            ->assertForbidden();

        $this->assertSame('Probe', $event->fresh()->eventName);
    }

    #[Test]
    public function basicsPermissionChangesNameTypeAndTimeOfAForeignEvent(): void
    {
        $event = $this->foreignEvent();
        $newType = EventType::factory()->create();
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);

        $this->putJson(route('events.update', $event), $this->payload($event, [
            'eventName' => 'Generalprobe',
            'eventTypeId' => $newType->id,
            'start' => '2027-03-10 11:00',
            'end' => '2027-03-10 13:30',
        ]))->assertSuccessful();

        $event->refresh();
        $this->assertSame('Generalprobe', $event->eventName);
        $this->assertSame($newType->id, $event->event_type_id);
        $this->assertSame('2027-03-10 11:00:00', Carbon::parse($event->start_time)->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-10 13:30:00', Carbon::parse($event->end_time)->format('Y-m-d H:i:s'));
        // Kürzen innerhalb der bestätigten Belegung bleibt fest gebucht
        $this->assertFalse((bool) $event->occupancy_option);
    }

    #[Test]
    public function basicsPermissionIgnoresEveryOtherFieldOfTheRequest(): void
    {
        $event = $this->foreignEvent();
        $otherRoom = Room::factory()->create(['everyone_can_book' => true]);
        $project = Project::factory()->create();
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);

        $this->putJson(route('events.update', $event), $this->payload($event, [
            'eventName' => 'Nur der Name',
            'roomId' => $otherRoom->id,
            'projectId' => $project->id,
            'description' => 'Fremde Beschreibung',
            'isLoud' => true,
            'audience' => true,
            'is_series' => true,
            'seriesFrequency' => 1,
            'seriesEndDate' => '2027-04-10',
            'seriesScope' => 'all',
        ]))->assertSuccessful();

        $fresh = $event->fresh();
        $this->assertSame('Nur der Name', $fresh->eventName);
        $this->assertSame($event->room_id, $fresh->room_id);
        $this->assertSame($event->project_id, $fresh->project_id);
        $this->assertSame('Ursprüngliche Beschreibung', $fresh->description);
        $this->assertSame((bool) $event->is_loud, (bool) $fresh->is_loud);
        $this->assertSame((bool) $event->audience, (bool) $fresh->audience);
        $this->assertFalse((bool) $fresh->is_series);
    }

    #[Test]
    public function basicsPermissionIgnoresFieldsSentInTheQueryString(): void
    {
        $event = $this->foreignEvent();
        $otherRoom = Room::factory()->create(['everyone_can_book' => true]);
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);

        $this->putJson(
            route('events.update', ['event' => $event, 'roomId' => $otherRoom->id, 'description' => 'Per Query']),
            $this->payload($event, ['eventName' => 'Mit Query'])
        )->assertSuccessful();

        $fresh = $event->fresh();
        $this->assertSame('Mit Query', $fresh->eventName);
        $this->assertSame($event->room_id, $fresh->room_id);
        $this->assertSame('Ursprüngliche Beschreibung', $fresh->description);
    }

    #[Test]
    public function basicsPermissionCannotChangeTheDate(): void
    {
        $event = $this->foreignEvent();
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);

        $this->putJson(route('events.update', $event), $this->payload($event, [
            'start' => '2027-03-11 10:00',
            'end' => '2027-03-11 14:00',
        ]))->assertUnprocessable()->assertJsonValidationErrors('start');

        // Auch nur das Ende auf einen anderen Tag zu legen, ändert das Datum
        $this->putJson(route('events.update', $event), $this->payload($event, [
            'end' => '2027-03-11 01:00',
        ]))->assertUnprocessable()->assertJsonValidationErrors('start');

        $fresh = $event->fresh();
        $this->assertSame('2027-03-10 10:00:00', Carbon::parse($fresh->start_time)->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-10 14:00:00', Carbon::parse($fresh->end_time)->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function basicsPermissionKeepsTheTimesOfAFullDayEvent(): void
    {
        $event = $this->foreignEvent([
            'allDay' => true,
            'start_time' => Carbon::parse('2027-03-10 00:00:00'),
            'end_time' => Carbon::parse('2027-03-10 23:59:00'),
        ]);
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);

        $this->putJson(route('events.update', $event), $this->payload($event, [
            'eventName' => 'Ganztägig umbenannt',
            'start' => '2027-03-10 09:00',
            'end' => '2027-03-10 12:00',
            'allDay' => false,
        ]))->assertSuccessful();

        $fresh = $event->fresh();
        $this->assertSame('Ganztägig umbenannt', $fresh->eventName);
        $this->assertTrue((bool) $fresh->allDay);
        $this->assertSame('2027-03-10 00:00:00', Carbon::parse($fresh->start_time)->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-10 23:59:00', Carbon::parse($fresh->end_time)->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function longerTimeOfDayAppliesDirectlyWithoutARoomRequest(): void
    {
        $event = $this->foreignEvent();
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);

        $this->putJson(route('events.update', $event), $this->payload($event, [
            'start' => '2027-03-10 08:00',
            'end' => '2027-03-10 18:00',
        ]))->assertSuccessful()->assertJsonPath('room_request', 'none');

        $fresh = $event->fresh();
        $this->assertSame('2027-03-10 08:00:00', Carbon::parse($fresh->start_time)->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-10 18:00:00', Carbon::parse($fresh->end_time)->format('Y-m-d H:i:s'));
        $this->assertFalse((bool) $fresh->occupancy_option);
        $this->assertNull($fresh->approved_start_time);
    }

    #[Test]
    public function ownEventWithThePermissionChangesTheTimeOfDayDirectly(): void
    {
        $user = $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);
        $event = $this->foreignEvent(['user_id' => $user->id]);

        $this->putJson(route('events.update', $event), $this->payload($event, [
            'end' => '2027-03-10 18:00',
        ]))->assertSuccessful()->assertJsonPath('room_request', 'none');

        $this->assertFalse((bool) $event->fresh()->occupancy_option);
    }

    #[Test]
    public function ownEventWithoutThePermissionStillRequestsALongerTime(): void
    {
        $user = $this->actingAsUserWith([]);
        $event = $this->foreignEvent(['user_id' => $user->id]);

        $this->putJson(route('events.update', $event), $this->payload($event, [
            'end' => '2027-03-10 18:00',
        ]))->assertSuccessful()->assertJsonPath('room_request', 'created');

        $this->assertTrue((bool) $event->fresh()->occupancy_option);
    }

    #[Test]
    public function ownEventWithThePermissionStillRequestsAnotherDay(): void
    {
        $user = $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);
        $event = $this->foreignEvent(['user_id' => $user->id]);

        $this->putJson(route('events.update', $event), $this->payload($event, [
            'start' => '2027-03-11 10:00',
            'end' => '2027-03-11 14:00',
        ]))->assertSuccessful()->assertJsonPath('room_request', 'created');

        $this->assertTrue((bool) $event->fresh()->occupancy_option);
    }

    #[Test]
    public function dialogLearnsThatOnlyTheBasicsAreEditable(): void
    {
        $event = $this->foreignEvent();
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);

        $this->getJson(route('events.description', $event))
            ->assertOk()
            ->assertJsonPath('can_update', false)
            ->assertJsonPath('can_update_basics', true)
            ->assertJsonPath('can_delete', false);

        $this->actingAsUserWith([PermissionEnum::EVENT_REQUEST]);
        $this->getJson(route('events.description', $event))
            ->assertOk()
            ->assertJsonPath('can_update', false)
            ->assertJsonPath('can_update_basics', false);
    }

    #[Test]
    public function basicsPermissionDoesNotAllowDeleting(): void
    {
        $event = $this->foreignEvent();
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);

        $this->deleteJson(route('events.delete', $event))->assertForbidden();
        $this->assertNotNull($event->fresh());
    }

    #[Test]
    public function plannedEventsAdditionallyNeedThePlanningCalendar(): void
    {
        $event = $this->foreignEvent(['is_planning' => true]);
        $user = $this->actingAsUserWith([PermissionEnum::CAN_EDIT_EVENT_BASICS]);

        $this->putJson(route('events.update', $event), $this->payload($event, ['eventName' => 'Geplant neu']))
            ->assertForbidden();

        $this->actingAsUserWith([PermissionEnum::CAN_SEE_PLANNING_CALENDAR], $user);
        $this->putJson(route('events.update', $event), $this->payload($event, ['eventName' => 'Geplant neu']))
            ->assertSuccessful();

        $this->assertSame('Geplant neu', $event->fresh()->eventName);
    }

    #[Test]
    public function fullEditRightIsNotRestrictedByTheBasicsPermission(): void
    {
        $event = $this->foreignEvent();
        $this->actingAsUserWith([
            PermissionEnum::CAN_EDIT_EVENT_BASICS,
            PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST,
        ]);

        $this->putJson(route('events.update', $event), $this->payload($event, [
            'description' => 'Neue Beschreibung',
            'start' => '2027-03-12 10:00',
            'end' => '2027-03-12 14:00',
        ]))->assertSuccessful();

        $fresh = $event->fresh();
        $this->assertSame('Neue Beschreibung', $fresh->description);
        $this->assertSame('2027-03-12 10:00:00', Carbon::parse($fresh->start_time)->format('Y-m-d H:i:s'));
    }
}
