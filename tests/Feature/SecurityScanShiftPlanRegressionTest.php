<?php

namespace Tests\Feature;

use App\Settings\ShiftSettings;
use Artwork\Modules\Availability\Models\Availability;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\IndividualTimes\Http\Requests\StoreIndividualTimeSeriesRequest;
use Artwork\Modules\IndividualTimes\Models\IndividualTime;
use Artwork\Modules\IndividualTimes\Models\IndividualTimeSeries;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Shift\Models\ShiftPlanRequest;
use Artwork\Modules\Shift\Models\ShiftQualification;
use Artwork\Modules\Shift\Models\ShiftsQualifications;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Vacation\Https\Requests\CreateVacationRequest;
use Artwork\Modules\Vacation\Models\Vacation;
use Artwork\Modules\Vacation\Rules\MaxSeriesLength;
use Artwork\Modules\Vacation\Services\VacationService;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;

/**
 * Sicherheits-Scan 02.12.2026, Runde B3: Dienstplan, Verfügbarkeiten, Urlaub und Schichten
 * (F6, F7, F35, F36, F42, F43, F47, F57, F59, F60, F76).
 */
final class SecurityScanShiftPlanRegressionTest extends FeatureTestCase
{
    // ---------------------------------------------------------------------------------------
    // F6: Sammel-Festschreiben (update.shift.commitment)
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function bulk_commit_is_refused_while_the_approval_workflow_is_active(): void
    {
        $this->setWorkflowEnabled(true);
        $craft = Craft::factory()->create(['assignable_by_all' => true]);
        $shift = Shift::factory()->create(['craft_id' => $craft->id, 'is_committed' => false]);
        $approver = User::factory()->create();
        $this->actingAsUserWith([PermissionEnum::CAN_COMMIT_SHIFTS->value, PermissionEnum::SHIFT_PLANNER->value]);

        $this->patchJson(route('update.shift.commitment'), [
            'shifts' => [$shift->id],
            'is_committed' => true,
            'committing_user_id' => $approver->id,
        ])->assertStatus(422);

        $this->assertFalse((bool) $shift->fresh()->is_committed);
        $this->assertNull($shift->fresh()->committing_user_id);
    }

    #[Test]
    public function bulk_release_stays_possible_while_the_approval_workflow_is_active(): void
    {
        $this->setWorkflowEnabled(true);
        $craft = Craft::factory()->create(['assignable_by_all' => true]);
        $other = User::factory()->create();
        $shift = Shift::factory()->create(['craft_id' => $craft->id]);
        $shift->forceFill(['is_committed' => true, 'committing_user_id' => $other->id])->save();
        $this->actingAsUserWith([PermissionEnum::CAN_COMMIT_SHIFTS->value]);

        $this->patch(route('update.shift.commitment'), [
            'project_id' => Project::factory()->create()->id,
            'shifts' => [$shift->id],
            'is_committed' => false,
            'committing_user_id' => $other->id,
        ])->assertRedirect();

        $this->assertFalse((bool) $shift->fresh()->is_committed);
        $this->assertNull($shift->fresh()->committing_user_id);
    }

    #[Test]
    public function bulk_commit_always_records_the_acting_person_as_committer(): void
    {
        $this->setWorkflowEnabled(false);
        $craft = Craft::factory()->create(['assignable_by_all' => true]);
        $shift = Shift::factory()->create(['craft_id' => $craft->id, 'is_committed' => false]);
        $somebodyElse = User::factory()->create();
        $actor = $this->actingAsUserWith([PermissionEnum::CAN_COMMIT_SHIFTS->value]);

        $this->patch(route('update.shift.commitment'), [
            'project_id' => Project::factory()->create()->id,
            'shifts' => [$shift->id],
            'is_committed' => true,
            'committing_user_id' => $somebodyElse->id,
        ])->assertRedirect();

        $this->assertTrue((bool) $shift->fresh()->is_committed);
        $this->assertSame($actor->id, (int) $shift->fresh()->committing_user_id);
    }

    // ---------------------------------------------------------------------------------------
    // F43: Festschreibungs-Anfrage nur für planbare Gewerke
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function workflow_request_for_a_craft_outside_the_scope_is_rejected(): void
    {
        $ownCraft = Craft::factory()->create(['assignable_by_all' => false]);
        $foreignCraft = Craft::factory()->create(['assignable_by_all' => false, 'name' => 'Ton']);
        $planner = $this->actingAsUserWith([PermissionEnum::CAN_COMMIT_SHIFTS->value]);
        $ownCraft->craftShiftPlaner()->attach($planner->id);

        $this->from('/')->post(route('commit-shift-workflow-request.store'), [
            'week_number' => 10,
            'year' => 2027,
            'craft_ids' => [$foreignCraft->id],
        ])->assertSessionHasErrors('craft_ids');

        $this->assertFalse(ShiftPlanRequest::query()->where('craft_id', $foreignCraft->id)->exists());
    }

    #[Test]
    public function workflow_request_for_an_own_craft_is_created(): void
    {
        $ownCraft = Craft::factory()->create(['assignable_by_all' => false]);
        $planner = $this->actingAsUserWith([PermissionEnum::CAN_COMMIT_SHIFTS->value]);
        $ownCraft->craftShiftPlaner()->attach($planner->id);

        $this->from('/')->post(route('commit-shift-workflow-request.store'), [
            'week_number' => 10,
            'year' => 2027,
            'craft_id' => $ownCraft->id,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(ShiftPlanRequest::query()
            ->where('craft_id', $ownCraft->id)
            ->where('requested_by_user_id', $planner->id)
            ->exists());
    }

    // ---------------------------------------------------------------------------------------
    // F35: Anfrage-Ansicht über „für alle planbar“ nur mit Dienstplan-Recht
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function open_craft_request_is_not_shown_to_a_user_without_shift_rights(): void
    {
        $craft = Craft::factory()->create(['assignable_by_all' => true]);
        $request = ShiftPlanRequest::factory()->create(['craft_id' => $craft->id, 'week_number' => 28, 'year' => 2026]);
        $this->actingAsUserWith([]);

        $this->get(route('shift-plan-requests.my.show', $request))->assertForbidden();

        $this->get(route('shifts.approvals.requests'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('requests.data', 0));
    }

    #[Test]
    public function open_craft_request_is_shown_to_users_with_shift_rights_and_to_the_requester(): void
    {
        $craft = Craft::factory()->create(['assignable_by_all' => true]);
        $request = ShiftPlanRequest::factory()->create(['craft_id' => $craft->id, 'week_number' => 28, 'year' => 2026]);

        $this->actingAsUserWith([PermissionEnum::VIEW_SHIFT_PLAN->value]);
        $this->get(route('shift-plan-requests.my.show', $request))->assertOk();
        $this->get(route('shifts.approvals.requests'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('requests.data', 1));

        $this->actingAs($request->requestedBy()->first());
        $this->get(route('shift-plan-requests.my.show', $request))->assertOk();
    }

    // ---------------------------------------------------------------------------------------
    // F42: Verfügbarkeitsstatus nimmt nur aus Schichten planbarer Gewerke
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function status_change_only_removes_the_worker_from_shifts_of_plannable_crafts(): void
    {
        $ownCraft = Craft::factory()->create(['assignable_by_all' => false]);
        $foreignCraft = Craft::factory()->create(['assignable_by_all' => false]);
        $planner = $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);
        $ownCraft->craftShiftPlaner()->attach($planner->id);
        $worker = User::factory()->create();
        $ownShift = $this->shiftOnDay($ownCraft, '2027-03-02');
        $foreignShift = $this->shiftOnDay($foreignCraft, '2027-03-02');
        $this->assignWorker($ownShift, $worker);
        $this->assignWorker($foreignShift, $worker);

        $this->patchJson(route('user.check.vacation', ['user' => $worker->id]), [
            'checked' => ['type' => 'NOT_AVAILABLE'],
            'day' => '2027-03-02',
            'vacationTypeBeforeUpdate' => ['type' => 'AVAILABLE'],
        ])->assertSuccessful();

        $this->assertFalse($worker->fresh()->shifts()->where('shifts.id', $ownShift->id)->exists());
        $this->assertTrue($worker->fresh()->shifts()->where('shifts.id', $foreignShift->id)->exists());
    }

    #[Test]
    public function admin_status_change_still_removes_the_worker_from_all_uncommitted_shifts(): void
    {
        $this->actingAsAdmin();
        $worker = User::factory()->create();
        $shiftA = $this->shiftOnDay(Craft::factory()->create(), '2027-03-02');
        $shiftB = $this->shiftOnDay(Craft::factory()->create(), '2027-03-02');
        $this->assignWorker($shiftA, $worker);
        $this->assignWorker($shiftB, $worker);

        $this->patchJson(route('user.check.vacation', ['user' => $worker->id]), [
            'checked' => ['type' => 'NOT_AVAILABLE'],
            'day' => '2027-03-02',
            'vacationTypeBeforeUpdate' => ['type' => 'AVAILABLE'],
        ])->assertSuccessful();

        $this->assertSame(0, $worker->fresh()->shifts()->whereIn('shifts.id', [$shiftA->id, $shiftB->id])->count());
    }

    // ---------------------------------------------------------------------------------------
    // F36: Arbeitsfrei/Frei nicht selbst verschieben oder vervielfältigen
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function owner_cannot_turn_a_planned_day_off_into_a_series(): void
    {
        $owner = $this->actingAsUserWith([]);
        $dayOff = $this->vacationFor($owner, '2027-01-04', 'OFF_WORK');

        $this->patchJson(route('update.vacation.entry', $dayOff), [
            'date' => '2027-01-04',
            'type' => 'vacation',
            'full_day' => true,
            'is_series' => true,
            'series_repeat' => 'daily',
            'series_repeat_until' => '2027-03-31',
        ])->assertForbidden();

        $this->assertSame(1, Vacation::query()->where('vacationer_id', $owner->id)->count());
        $this->assertSame('2027-01-04', Carbon::parse($dayOff->fresh()->date)->toDateString());
    }

    #[Test]
    public function owner_cannot_move_a_planned_free_day_through_the_legacy_update(): void
    {
        $owner = $this->actingAsUserWith([]);
        $freeDay = $this->vacationFor($owner, '2027-01-04', 'FREE_WORK');

        $this->patchJson(route('update.vacation', $freeDay), [
            'id' => $freeDay->id,
            'date' => '2027-02-15',
            'full_day' => true,
            'type' => 'vacation',
            'type_before_update' => 'vacation',
        ])->assertForbidden();

        $this->assertSame('2027-01-04', Carbon::parse($freeDay->fresh()->date)->toDateString());
    }

    #[Test]
    public function owner_can_still_edit_a_self_entered_absence(): void
    {
        $owner = $this->actingAsUserWith([]);
        $absence = $this->vacationFor($owner, '2027-01-04', 'NOT_AVAILABLE');

        $this->patchJson(route('update.vacation.entry', $absence), [
            'date' => '2027-01-05',
            'type' => 'vacation',
            'full_day' => true,
            'is_series' => false,
        ])->assertRedirect();

        $this->assertTrue(Vacation::query()
            ->where('vacationer_id', $owner->id)
            ->whereDate('date', '2027-01-05')
            ->where('type', 'NOT_AVAILABLE')
            ->exists());
    }

    #[Test]
    public function availability_manager_can_move_a_planned_day_off_and_keeps_its_type(): void
    {
        $this->actingAsUserWith([PermissionEnum::AVAILABILITY_MANAGEMENT->value]);
        $worker = User::factory()->create();
        $dayOff = $this->vacationFor($worker, '2027-01-04', 'OFF_WORK');

        $this->patchJson(route('update.vacation.entry', $dayOff), [
            'date' => '2027-01-06',
            'type' => 'vacation',
            'full_day' => true,
            'is_series' => false,
        ])->assertRedirect();

        $this->assertTrue(Vacation::query()
            ->where('vacationer_id', $worker->id)
            ->whereDate('date', '2027-01-06')
            ->where('type', 'OFF_WORK')
            ->exists());
    }

    // ---------------------------------------------------------------------------------------
    // F7 / F57: Serienlänge begrenzt
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function availability_update_rejects_an_overlong_vacation_series(): void
    {
        $owner = $this->actingAsUserWith([]);
        $availability = $this->availabilityFor($owner, '2026-01-01');

        $this->patchJson(route('update.availability', $availability), [
            'id' => $availability->id,
            'date' => '2026-01-01',
            'full_day' => true,
            'type' => 'vacation',
            'type_before_update' => 'available',
            'is_series' => true,
            'series_repeat' => 'daily',
            'series_repeat_until' => '2031-06-30',
        ])->assertStatus(422)->assertJsonValidationErrors('series_repeat_until');

        $this->assertSame(0, Vacation::query()->where('vacationer_id', $owner->id)->count());
    }

    #[Test]
    public function availability_update_still_turns_an_entry_into_a_short_vacation_series(): void
    {
        $owner = $this->actingAsUserWith([]);
        $availability = $this->availabilityFor($owner, '2026-01-01');

        $this->patchJson(route('update.availability', $availability), [
            'id' => $availability->id,
            'date' => '2026-01-01',
            'full_day' => true,
            'type' => 'vacation',
            'type_before_update' => 'available',
            'is_series' => true,
            'series_repeat' => 'daily',
            'series_repeat_until' => '2026-01-03',
        ])->assertRedirect();

        $this->assertSame(3, Vacation::query()->where('vacationer_id', $owner->id)->count());
    }

    #[Test]
    public function numeric_dates_do_not_bypass_the_series_limit(): void
    {
        $owner = $this->actingAsUserWith([]);

        $this->postJson(route('user.vacation.add', $owner), [
            'date' => 20260101,
            'type' => 'vacation',
            'full_day' => true,
            'is_series' => true,
            'series_repeat' => 'daily',
            'series_repeat_until' => '2031-06-30',
        ])->assertStatus(422)->assertJsonValidationErrors('series_repeat_until');

        $this->postJson(route('user.vacation.add', $owner), [
            'date' => '2026-01-01',
            'type' => 'vacation',
            'full_day' => true,
            'is_series' => true,
            'series_repeat' => 'weekly',
            'series_repeat_until' => 20310630,
        ])->assertStatus(422)->assertJsonValidationErrors('series_repeat_until');

        $this->assertSame(0, Vacation::query()->where('vacationer_id', $owner->id)->count());
    }

    #[Test]
    public function a_series_within_five_years_is_still_accepted(): void
    {
        $owner = $this->actingAsUserWith([]);

        $this->postJson(route('user.vacation.add', $owner), [
            'date' => '2026-01-05',
            'type' => 'vacation',
            'full_day' => true,
            'is_series' => true,
            'series_repeat' => 'weekly',
            'series_repeat_until' => '2026-01-26',
        ])->assertSuccessful();

        $this->assertSame(4, Vacation::query()->where('vacationer_id', $owner->id)->count());
    }

    #[Test]
    public function series_creation_never_runs_past_five_years_even_without_validation(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $request = new CreateVacationRequest([
            'date' => '2026-01-05',
            'type' => 'vacation',
            'full_day' => true,
            'is_series' => true,
            'series_repeat' => 'weekly',
            'series_repeat_until' => '2046-01-05',
            'comment' => null,
        ]);

        app(VacationService::class)->create(
            $owner,
            $request,
            app(\Artwork\Modules\Vacation\Services\VacationConflictService::class),
            app(\Artwork\Modules\Vacation\Services\VacationSeriesService::class),
            app(\Artwork\Modules\Change\Services\ChangeService::class),
            app(\Artwork\Modules\Scheduling\Services\SchedulingService::class),
            app(\Artwork\Modules\Notification\Services\NotificationService::class),
        );

        $latest = Vacation::query()->where('vacationer_id', $owner->id)->max('date');
        $this->assertLessThanOrEqual(
            Carbon::parse('2026-01-05')->addYears(MaxSeriesLength::MAX_YEARS)->toDateString(),
            Carbon::parse($latest)->toDateString()
        );
    }

    // ---------------------------------------------------------------------------------------
    // F47: Schicht-Zuweisung holt die planende Person nicht selbst ins fremde Projekt
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function planner_assigning_themselves_does_not_join_a_project_they_cannot_view(): void
    {
        $project = Project::factory()->create();
        $shift = $this->legacyShiftOfProject($project);
        $planner = $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);

        $this->postJson(route('shift.assignUserByType', $shift), [
            'userId' => $planner->id,
            'userType' => 0,
            'shiftQualificationId' => ShiftQualification::factory()->create()->id,
        ])->assertSuccessful();

        $this->assertTrue($shift->users()->where('users.id', $planner->id)->exists());
        $this->assertFalse($project->users()->where('users.id', $planner->id)->exists());
    }

    #[Test]
    public function planner_assigning_a_colleague_still_adds_them_to_the_project_team(): void
    {
        $project = Project::factory()->create();
        $shift = $this->legacyShiftOfProject($project);
        $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);
        $worker = User::factory()->create(['can_work_shifts' => true]);

        $this->postJson(route('shift.assignUserByType', $shift), [
            'userId' => $worker->id,
            'userType' => 0,
            'shiftQualificationId' => ShiftQualification::factory()->create()->id,
        ])->assertSuccessful();

        $this->assertTrue($project->users()->where('users.id', $worker->id)->exists());
    }

    // ---------------------------------------------------------------------------------------
    // F59: verbindliche Projektzuordnung im Personen-Multiedit
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function planner_cannot_bind_themselves_into_a_project_team_they_cannot_view(): void
    {
        $this->enableProjectAssignments();
        $project = $this->projectWithPeriod();
        $planner = $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);

        $this->postJson(route('shift.multi.edit.save'), [
            'userType' => 0,
            'userTypeId' => $planner->id,
            'fullPeriodProjectAssignments' => [$project->id],
        ])->assertSuccessful();

        $this->assertFalse($project->users()->where('users.id', $planner->id)->exists());
    }

    #[Test]
    public function binding_a_colleague_still_adds_them_to_the_project_team(): void
    {
        $this->enableProjectAssignments();
        $project = $this->projectWithPeriod();
        $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);
        $worker = User::factory()->create(['can_work_shifts' => true]);

        $this->postJson(route('shift.multi.edit.save'), [
            'userType' => 0,
            'userTypeId' => $worker->id,
            'fullPeriodProjectAssignments' => [$project->id],
        ])->assertSuccessful();

        $this->assertTrue($project->users()->where('users.id', $worker->id)->exists());
    }

    // ---------------------------------------------------------------------------------------
    // F60: shift_id im Schichtplatz-Payload
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function shift_id_in_a_slot_payload_cannot_target_a_foreign_shift(): void
    {
        $ownCraft = Craft::factory()->create(['assignable_by_all' => false]);
        $foreignCraft = Craft::factory()->create(['assignable_by_all' => false]);
        $planner = $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);
        $ownCraft->craftShiftPlaner()->attach($planner->id);
        $ownShift = Shift::factory()->create(['craft_id' => $ownCraft->id]);
        $foreignShift = Shift::factory()->create(['craft_id' => $foreignCraft->id]);
        $qualification = ShiftQualification::factory()->create();

        $this->patchJson(route('event.shift.update', $ownShift), [
            'shiftsQualifications' => [[
                'shift_qualification_id' => $qualification->id,
                'value' => 2,
                'overbooked_value' => 5,
                'shift_id' => $foreignShift->id,
            ]],
        ])->assertSuccessful();

        $this->assertFalse(ShiftsQualifications::query()->where('shift_id', $foreignShift->id)->exists());
        $slot = ShiftsQualifications::query()
            ->where('shift_id', $ownShift->id)
            ->where('shift_qualification_id', $qualification->id)
            ->sole();
        $this->assertSame(2, (int) $slot->value);
        $this->assertSame(0, (int) $slot->overbooked_value);
    }

    // ---------------------------------------------------------------------------------------
    // F76: doppelte Personen in der Serien-Bearbeitung
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function duplicate_subjects_in_a_series_update_create_each_day_only_once(): void
    {
        $this->actingAsAdmin();
        $member = User::factory()->create();
        $series = IndividualTimeSeries::factory()->create();
        $subject = ['id' => $member->id, 'type' => 'user'];

        $this->put(route('individual-time-series.update', $series->uuid), [
            'title' => 'Berufsschule',
            'start_date' => '2026-05-04',
            'end_date' => '2026-05-10',
            'start_time' => '08:00',
            'end_time' => '15:00',
            'full_day' => false,
            'break_minutes' => 0,
            'frequency' => 'weekly',
            'interval' => 1,
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'subjects' => [$subject, $subject, $subject],
        ])->assertSuccessful();

        $this->assertSame(7, IndividualTime::query()
            ->where('timeable_type', User::class)
            ->where('timeable_id', $member->id)
            ->count());
    }

    #[Test]
    public function a_series_update_with_too_many_subjects_is_rejected(): void
    {
        $this->actingAsAdmin();
        $series = IndividualTimeSeries::factory()->create();
        $subjects = array_map(
            static fn (int $index): array => ['id' => $index, 'type' => 'user'],
            range(1, StoreIndividualTimeSeriesRequest::MAX_SUBJECTS + 1)
        );

        $this->putJson(route('individual-time-series.update', $series->uuid), [
            'start_date' => '2026-05-04',
            'end_date' => '2026-05-10',
            'full_day' => true,
            'frequency' => 'weekly',
            'interval' => 1,
            'weekdays' => [1],
            'subjects' => $subjects,
        ])->assertStatus(422)->assertJsonValidationErrors('subjects');
    }

    // ---------------------------------------------------------------------------------------
    // Hilfen
    // ---------------------------------------------------------------------------------------

    private function setWorkflowEnabled(bool $enabled): void
    {
        $settings = app(GeneralSettings::class);
        $settings->shift_commit_workflow_enabled = $enabled;
        $settings->save();
    }

    private function enableProjectAssignments(): void
    {
        $settings = app(ShiftSettings::class);
        $settings->project_assignments_enabled = true;
        $settings->save();
    }

    private function shiftOnDay(Craft $craft, string $day): Shift
    {
        return Shift::factory()->create([
            'craft_id' => $craft->id,
            'start_date' => $day,
            'end_date' => $day,
            'event_start_day' => $day,
            'is_committed' => false,
        ]);
    }

    private function assignWorker(Shift $shift, User $worker): void
    {
        $shift->users()->attach($worker->id, [
            'shift_qualification_id' => ShiftQualification::factory()->create()->id,
        ]);
    }

    private function vacationFor(User $user, string $date, string $type): Vacation
    {
        return Vacation::query()->create([
            'vacationer_type' => User::class,
            'vacationer_id' => $user->id,
            'date' => $date,
            'type' => $type,
            'full_day' => true,
            'is_series' => false,
        ]);
    }

    private function availabilityFor(User $user, string $date): Availability
    {
        return Availability::factory()->create([
            'available_type' => User::class,
            'available_id' => $user->id,
            'date' => $date,
            'full_day' => true,
            'is_series' => false,
            'series_id' => null,
        ]);
    }

    /**
     * Altbestand: Schicht mit Terminbezug, deren Termin an einem Projekt hängt. Nur so greift die
     * implizite Teamaufnahme in ShiftWorkerService.
     */
    private function legacyShiftOfProject(Project $project): Shift
    {
        $event = Event::factory()->create(['project_id' => $project->id]);
        $craft = Craft::factory()->create(['assignable_by_all' => true]);

        return Shift::factory()->forLegacyEvent($event)->create(['craft_id' => $craft->id]);
    }

    private function projectWithPeriod(): Project
    {
        $project = Project::factory()->create();
        Event::factory()->create([
            'project_id' => $project->id,
            'event_type_id' => EventType::factory()->create()->id,
            'start_time' => '2027-08-01 10:00:00',
            'end_time' => '2027-08-03 18:00:00',
        ]);

        return $project;
    }
}
