<?php

namespace Tests\Feature\AppApi;

use App\Settings\EventSettings;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventProperty;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Ticketing\Models\TicketingConnection;
use Artwork\Modules\Ticketing\Models\TicketingEventRelease;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AppCalendarTest extends TestCase
{
    use CreatesUserShifts;

    #[Test]
    public function calendarRequiresAuthentication(): void
    {
        $this->getJson(route('app.v1.calendar'))->assertUnauthorized();
    }

    #[Test]
    public function calendarDefaultsToCurrentWeek(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $this->getJson(route('app.v1.calendar'))
            ->assertOk()
            ->assertJsonPath('start', now()->startOfWeek()->toDateString())
            ->assertJsonPath('end', now()->endOfWeek()->toDateString())
            ->assertJsonCount(7, 'days');
    }

    #[Test]
    public function calendarRejectsRangesOverTheCap(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $this->getJson(route('app.v1.calendar', [
            'start' => now()->toDateString(),
            'end' => now()->addDays(90)->toDateString(),
        ]))->assertUnprocessable();
    }

    #[Test]
    public function calendarReturnsEventsWithTypeProjectAndRoom(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $room = Room::factory()->create(['relevant_for_disposition' => true]);
        $date = now()->startOfWeek()->addDay();
        $event = Event::factory()->create([
            'room_id' => $room->id,
            'start_time' => $date->copy()->setTime(19, 30),
            'end_time' => $date->copy()->setTime(22, 0),
            'is_planning' => false,
            'allDay' => false,
        ]);

        $response = $this->getJson(route('app.v1.calendar'))->assertOk();
        $response->assertJsonStructure([
            'start',
            'end',
            'days' => [['date', 'holidays', 'events']],
        ]);

        $day = collect($response->json('days'))->firstWhere('date', $date->toDateString());
        $this->assertNotNull($day);
        $this->assertCount(1, $day['events']);

        $eventPayload = $day['events'][0];
        $this->assertSame($event->id, $eventPayload['id']);
        $this->assertFalse($eventPayload['all_day']);
        $this->assertSame($room->id, $eventPayload['room']['id']);
        $this->assertSame($event->event_type_id, $eventPayload['event_type']['id']);
        $this->assertSame($event->project_id, $eventPayload['project']['id']);
    }

    #[Test]
    public function calendarEmitsMultiDayEventsOnEverySpannedDay(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $room = Room::factory()->create(['relevant_for_disposition' => true]);
        $start = now()->startOfWeek();
        Event::factory()->create([
            'room_id' => $room->id,
            'start_time' => $start->copy()->setTime(10, 0),
            'end_time' => $start->copy()->addDays(2)->setTime(18, 0),
            'is_planning' => false,
        ]);

        $response = $this->getJson(route('app.v1.calendar'))->assertOk();
        $days = collect($response->json('days'));

        foreach (range(0, 2) as $offset) {
            $day = $days->firstWhere('date', $start->copy()->addDays($offset)->toDateString());
            $this->assertCount(1, $day['events'], "expected event on day offset {$offset}");
        }
        $this->assertCount(0, $days->firstWhere('date', $start->copy()->addDays(3)->toDateString())['events']);
    }

    #[Test]
    public function calendarExcludesPlanningEventsAndNonDispositionRooms(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $date = now()->startOfWeek()->addDay();
        Event::factory()->create([
            'room_id' => Room::factory()->create(['relevant_for_disposition' => true])->id,
            'start_time' => $date->copy()->setTime(10, 0),
            'end_time' => $date->copy()->setTime(12, 0),
            'is_planning' => true,
        ]);
        Event::factory()->create([
            'room_id' => Room::factory()->create(['relevant_for_disposition' => false])->id,
            'start_time' => $date->copy()->setTime(10, 0),
            'end_time' => $date->copy()->setTime(12, 0),
            'is_planning' => false,
        ]);

        $response = $this->getJson(route('app.v1.calendar'))->assertOk();
        $day = collect($response->json('days'))->firstWhere('date', $date->toDateString());
        $this->assertCount(0, $day['events']);
    }

    #[Test]
    public function calendarEventCarriesStatusWithoutShiftsOrEditingForPlainUsers(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);
        $status = EventStatus::factory()->create();
        $shift = $this->createShiftForUser(User::factory()->create(), now());
        $event = $shift->event;
        $event->update(['event_status_id' => $status->id, 'is_planning' => false, 'description' => 'Einlass 19 Uhr']);

        $this->getJson(route('app.v1.calendar.event', $event))
            ->assertOk()
            ->assertJsonPath('event.id', $event->id)
            ->assertJsonPath('event.description', 'Einlass 19 Uhr')
            ->assertJsonPath('event.project.id', $event->project_id)
            ->assertJsonPath('status.name', $status->name)
            ->assertJsonPath('shifts', [])
            ->assertJsonPath('can_edit', false);
    }

    #[Test]
    public function calendarEventListsItsShiftsForShiftPlanViewers(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        $date = now()->addDays(2);
        $shift = $this->createShiftForUser(User::factory()->create(), $date);
        $shift->event->update(['is_planning' => false]);

        $this->getJson(route('app.v1.calendar.event', $shift->event))
            ->assertOk()
            ->assertJsonCount(1, 'shifts')
            ->assertJsonPath('shifts.0.id', $shift->id)
            ->assertJsonPath('shifts.0.date', $date->toDateString())
            ->assertJsonPath('shifts.0.assigned_count', 1);
    }

    #[Test]
    public function calendarEventIsEditableForMembersWhoMayEditIt(): void
    {
        $user = User::factory()->create();
        Passport::actingAs($user, ['app']);
        $event = Event::factory()->create(['is_planning' => false, 'user_id' => $user->id]);
        $event->project->users()->attach($user->id);

        $this->getJson(route('app.v1.calendar.event', $event))
            ->assertOk()
            ->assertJsonPath('can_edit', true);
    }

    #[Test]
    public function calendarEventCarriesTheDetailsOfTheWebDialogAndTicketSalesForProjectViewers(): void
    {
        app(EventSettings::class)->enable_admission = true;
        config()->set('services.tickets.url', 'https://tickets.test');
        TicketingConnection::query()->create([
            'tickets_url' => 'https://tickets.test', 'organization_id' => 'org_1', 'organization_slug' => 'theater',
            'dashboard_url' => 'https://tickets.test/dashboard', 'api_key' => 'tk_plain', 'oauth_client_id' => 1,
            'connected_by_user_id' => null,
        ]);
        $dateId = '7a2e3d4c-5b6f-4a71-9b82-0c3d4e5f6a71';
        $project = Project::factory()->create();
        $event = Event::factory()->create([
            'project_id' => $project->id,
            'description' => 'Premiere',
            'admission_time' => '19:00',
            'is_planning' => false,
        ]);
        $event->eventProperties()->attach(EventProperty::factory()->create(['name' => 'Premiere'])->id);
        TicketingEventRelease::query()->create([
            'event_id' => $event->id, 'state' => 'released', 'tickets_date_id' => $dateId, 'classes' => [],
        ]);
        Http::fake([
            'https://tickets.test/api/integration/v1/dates?ids=*' => Http::response([
                ['id' => $dateId, 'status' => 'scheduled', 'capacity' => 200, 'sold' => 142, 'checkedInCount' => 0],
            ]),
        ]);
        $member = User::factory()->create();
        $project->users()->attach($member->id);

        Passport::actingAs($member, ['app']);
        $this->getJson(route('app.v1.calendar.event', $event))
            ->assertOk()
            ->assertJsonPath('details.description', 'Premiere')
            ->assertJsonPath('details.admission_time', '19:00')
            ->assertJsonPath('details.properties.0.name', 'Premiere')
            ->assertJsonPath('details.is_room_request', false)
            ->assertJsonPath(
                'details.ticket_sales',
                ['sold' => 142, 'capacity' => 200, 'cancelled' => false, 'checked_in' => 0],
            );

        // Ticket numbers only for people who see the project, like the web's ticket details
        Passport::actingAs(User::factory()->create(), ['app']);
        $this->getJson(route('app.v1.calendar.event', $event))
            ->assertOk()
            ->assertJsonPath('details.description', 'Premiere')
            ->assertJsonPath('details.ticket_sales', null);
    }

    #[Test]
    public function calendarEventShowsWithoutTicketSalesWhileArtworkTicketsIsUnreachable(): void
    {
        config()->set('services.tickets.url', 'https://tickets.test');
        TicketingConnection::query()->create([
            'tickets_url' => 'https://tickets.test', 'organization_id' => 'org_1', 'organization_slug' => 'theater',
            'dashboard_url' => 'https://tickets.test/dashboard', 'api_key' => 'tk_plain', 'oauth_client_id' => 1,
            'connected_by_user_id' => null,
        ]);
        $project = Project::factory()->create();
        $event = Event::factory()->create(['project_id' => $project->id, 'is_planning' => false]);
        TicketingEventRelease::query()->create([
            'event_id' => $event->id,
            'state' => 'released',
            'tickets_date_id' => '7a2e3d4c-5b6f-4a71-9b82-0c3d4e5f6a71',
            'classes' => [],
        ]);
        Http::fake(['https://tickets.test/*' => Http::response(null, 503)]);
        $member = User::factory()->create();
        $project->users()->attach($member->id);
        Passport::actingAs($member, ['app']);

        $this->getJson(route('app.v1.calendar.event', $event))
            ->assertOk()
            ->assertJsonPath('details.ticket_sales', null);
    }

    #[Test]
    public function planningEventsNeedThePlanningCalendarRight(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);
        $event = Event::factory()->create(['is_planning' => true]);

        $this->getJson(route('app.v1.calendar.event', $event))->assertForbidden();
    }
}
