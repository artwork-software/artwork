<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Shift\Models\ShiftQualification;
use Artwork\Modules\User\Models\User;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AppShiftListTest extends TestCase
{
    use CreatesUserShifts;

    #[Test]
    public function shiftListRequiresAuthentication(): void
    {
        $this->getJson(route('app.v1.shift-list'))->assertUnauthorized();
    }

    #[Test]
    public function shiftListWithoutShiftPlanPermissionReturns403(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $this->getJson(route('app.v1.shift-list'))->assertForbidden();
    }

    #[Test]
    public function shiftListDefaultsToCurrentWeek(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);

        $this->getJson(route('app.v1.shift-list'))
            ->assertOk()
            ->assertJsonPath('start', now()->startOfWeek()->toDateString())
            ->assertJsonPath('end', now()->endOfWeek()->toDateString());
    }

    #[Test]
    public function shiftListGroupsShiftsByDayAndRoomWithStaffingCounts(): void
    {
        $planner = $this->actingAsApiUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        $worker = User::factory()->create();

        $room = Room::factory()->create();
        $date = now()->startOfWeek()->addDay();
        $shift = $this->createShiftForUser($worker, $date, ['room_id' => $room->id]);
        $shift->shiftsQualifications()->create([
            'shift_qualification_id' => ShiftQualification::factory()->create()->id,
            'value' => 2,
        ]);

        $response = $this->getJson(route('app.v1.shift-list'))->assertOk();
        $response->assertJsonStructure([
            'start',
            'end',
            'days' => [['date', 'holidays', 'rooms' => [['id', 'name', 'shifts']]]],
        ]);

        $day = collect($response->json('days'))->firstWhere('date', $date->toDateString());
        $this->assertNotNull($day);
        $this->assertCount(1, $day['rooms']);
        $this->assertSame($room->id, $day['rooms'][0]['id']);

        $shiftPayload = $day['rooms'][0]['shifts'][0];
        $this->assertSame($shift->id, $shiftPayload['id']);
        $this->assertSame('18:00', $shiftPayload['start']);
        $this->assertSame('23:00', $shiftPayload['end']);
        $this->assertSame(2, $shiftPayload['required_count']);
        $this->assertSame(1, $shiftPayload['assigned_count']);
        $this->assertCount(1, $shiftPayload['workers']);
        $this->assertSame('user', $shiftPayload['workers'][0]['type']);
        $this->assertSame($worker->full_name, $shiftPayload['workers'][0]['name']);
        $this->assertFalse($shiftPayload['workers'][0]['is_unavailable']);
        // The planner themself is not assigned — the list shows all workers, unlike
        // the personal shift plan which filters the requesting user out.
        $this->assertNotSame($planner->id, $shiftPayload['workers'][0]['id']);
    }

    #[Test]
    public function shiftDetailWithoutShiftPlanPermissionReturns403(): void
    {
        $shift = $this->createShiftForUser(User::factory()->create(), now());
        Passport::actingAs(User::factory()->create(), ['app']);

        $this->getJson(route('app.v1.shift-list.shift', $shift))->assertForbidden();
    }

    #[Test]
    public function shiftDetailCarriesDateRoomEventAndStaffContacts(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        $worker = User::factory()->create(['phone_number' => '0151 123456']);
        $room = Room::factory()->create();
        $date = now()->addDays(3);
        $shift = $this->createShiftForUser($worker, $date, ['room_id' => $room->id]);

        $response = $this->getJson(route('app.v1.shift-list.shift', $shift))->assertOk();

        $response->assertJsonPath('shift.id', $shift->id)
            ->assertJsonPath('shift.date', $date->toDateString())
            ->assertJsonPath('shift.room.id', $room->id)
            ->assertJsonPath('shift.event.id', $shift->event_id)
            ->assertJsonPath('shift.event.name', $shift->event->eventName ?? '')
            ->assertJsonPath('shift.workers.0.name', $worker->full_name)
            ->assertJsonPath('shift.workers.0.email', $worker->email)
            ->assertJsonPath('shift.workers.0.phone', '0151 123456')
            ->assertJsonPath('can_edit', false);
    }

    #[Test]
    public function shiftDetailHidesPrivateContactData(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        $worker = User::factory()->create([
            'phone_number' => '0151 123456',
            'email_private' => true,
            'phone_private' => true,
        ]);
        $shift = $this->createShiftForUser($worker, now());

        $this->getJson(route('app.v1.shift-list.shift', $shift))
            ->assertOk()
            ->assertJsonPath('shift.workers.0.email', null)
            ->assertJsonPath('shift.workers.0.phone', null);
    }

    #[Test]
    public function shiftDetailIsEditableForShiftPlannersOfTheProject(): void
    {
        $planner = $this->actingAsApiUserWith([
            PermissionEnum::VIEW_SHIFT_PLAN->value,
            PermissionEnum::SHIFT_PLANNER->value,
        ]);
        $project = Project::factory()->create();
        $project->users()->attach($planner->id);
        $shift = $this->createShiftForUser(User::factory()->create(), now(), ['project_id' => $project->id]);

        $this->getJson(route('app.v1.shift-list.shift', $shift))
            ->assertOk()
            ->assertJsonPath('shift.project.id', $project->id)
            ->assertJsonPath('can_edit', true);
    }

    #[Test]
    public function listRowsCarryContactsBehindPrivacyAndWhetherTheEditorTakesThem(): void
    {
        $planner = $this->actingAsApiUserWith([
            PermissionEnum::VIEW_SHIFT_PLAN->value,
            PermissionEnum::SHIFT_PLANNER->value,
        ]);
        $project = Project::factory()->create();
        $project->users()->attach($planner->id);
        $date = now()->startOfWeek()->addDay();
        $room = Room::factory()->create();
        $open = User::factory()->create(['phone_number' => '0151 123456']);
        $private = User::factory()->create(['email_private' => true, 'phone_private' => true]);
        $editable = $this->createShiftForUser($open, $date, ['room_id' => $room->id, 'project_id' => $project->id]);
        $foreign = $this->createShiftForUser($private, $date, [
            'room_id' => $room->id,
            'project_id' => Project::factory()->create()->id,
        ]);

        $shifts = collect($this->getJson(route('app.v1.shift-list'))->assertOk()->json('days'))
            ->flatMap(static fn (array $day): array => $day['rooms'][0]['shifts'])
            ->keyBy('id');

        $this->assertSame($project->id, $shifts[$editable->id]['project']['id']);
        $this->assertTrue($shifts[$editable->id]['can_edit']);
        $this->assertSame($open->email, $shifts[$editable->id]['workers'][0]['email']);
        $this->assertSame('0151 123456', $shifts[$editable->id]['workers'][0]['phone']);
        $this->assertFalse($shifts[$foreign->id]['can_edit']);
        $this->assertNull($shifts[$foreign->id]['workers'][0]['email']);
        $this->assertNull($shifts[$foreign->id]['workers'][0]['phone']);
    }
}
