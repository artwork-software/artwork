<?php

namespace Tests\Feature;

use Artwork\Modules\Calendar\Services\EventCalendarDays;
use Artwork\Modules\Calendar\Support\CalendarPeriodLimit;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\User\Enums\UserFilterTypes;
use Artwork\Modules\User\Models\User;
use Barryvdh\Snappy\PdfWrapper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event as EventFacade;
use Mockery;
use PHPUnit\Framework\Attributes\Test;

/**
 * Sicherheits-Scan 12/2026, Runde Zeiträume (F16, F17, F33, F41, F56): gemeinsame Obergrenze von fünf Jahren
 * für Kalender-, Dienstplan- und Export-Zeiträume, DPI-Grenzen und Tagesaufspannung nur im angefragten Zeitraum.
 */
final class SecurityScanDateRangeRegressionTest extends FeatureTestCase
{
    // ---------- Helfer ----------

    /**
     * Ersetzt wkhtmltopdf; hält View-Daten und Optionen fest.
     *
     * @param array<string, mixed>|null $capturedViewData
     * @param array<string, mixed> $capturedOptions
     */
    private function mockSnappyPdf(?array &$capturedViewData, array &$capturedOptions = []): void
    {
        $pdf = Mockery::mock(PdfWrapper::class);
        $pdf->shouldReceive('loadView')
            ->andReturnUsing(function (string $view, array $data) use (&$capturedViewData, $pdf) {
                $capturedViewData = $data;

                return $pdf;
            });
        $pdf->shouldReceive('setPaper')->andReturnSelf();
        $pdf->shouldReceive('setOption')
            ->andReturnUsing(function (string $name, mixed $value) use (&$capturedOptions, $pdf) {
                $capturedOptions[$name] = $value;

                return $pdf;
            });
        $pdf->shouldReceive('save')->andReturnSelf();

        $this->app->instance(PdfWrapper::class, $pdf);
    }

    /**
     * Die Monatsübersicht führt eine fortlaufende Tagesliste: der erste Tag jedes Monats trägt dessen
     * Überschrift.
     *
     * @param array<string, mixed> $viewData
     */
    private function exportedMonths(array $viewData): int
    {
        return collect($viewData['days'])->whereNotNull('monthLabel')->count();
    }

    private function actingAsShiftPlanAdmin(): User
    {
        $admin = $this->actingAsAdmin();
        $admin->forceFill(['shift_plan_daily_view' => false, 'calendar_daily_view' => false])->save();

        return $admin;
    }

    /**
     * Letzter echter Tag (ohne Wochen-Trennzeilen) aus einer Perioden-Liste.
     *
     * @param array<int, array<string, mixed>> $days
     */
    private function lastPeriodDate(array $days): ?string
    {
        $realDays = array_values(array_filter($days, static fn (array $day): bool => !($day['isExtraRow'] ?? false)));

        return $realDays === [] ? null : $realDays[count($realDays) - 1]['date'];
    }

    /**
     * @return array<string, mixed>
     */
    private function eventPayload(EventType $eventType, Room $room, array $overrides = []): array
    {
        return array_replace([
            'start' => '2026-05-10 10:00',
            'end' => '2026-05-10 12:00',
            'projectIdMandatory' => false,
            'creatingProject' => false,
            'eventNameMandatory' => false,
            'eventTypeId' => $eventType->id,
            'roomId' => $room->id,
            'title' => 'Zeitraum-Test',
            'isOption' => false,
            'audience' => false,
            'isLoud' => false,
            'allDay' => false,
            'is_series' => false,
            'isPlanning' => false,
            'noNotifications' => true,
        ], $overrides);
    }

    // ---------- F33: Kalender-Daten-API ----------

    #[Test]
    public function events_api_rejects_a_range_longer_than_five_years(): void
    {
        $this->actingAsAdmin();

        $this->getJson(route('events.all', [
            'start_date' => '2020-01-01',
            'end_date' => '2025-01-02',
        ]))->assertStatus(422)->assertJsonValidationErrors(['end_date']);
    }

    #[Test]
    public function events_api_rejects_an_end_before_the_start(): void
    {
        $this->actingAsAdmin();

        $this->getJson(route('events.all', [
            'start_date' => '2026-10-31',
            'end_date' => '2026-10-01',
        ]))->assertStatus(422)->assertJsonValidationErrors(['end_date']);
    }

    #[Test]
    public function events_api_still_serves_a_month_and_the_full_five_years(): void
    {
        $this->actingAsAdmin();
        $room = Room::factory()->create();
        $event = Event::factory()->create([
            'room_id' => $room->id,
            'is_planning' => false,
            'project_id' => null,
            'start_time' => '2026-10-24 15:00:00',
            'end_time' => '2026-10-24 18:00:00',
        ]);

        $month = $this->getJson(route('events.all', [
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
        ]))->assertOk();
        $roomContent = collect($month->json('calendar'))->firstWhere('roomId', $room->id)['content'];
        $this->assertSame([$event->id], array_column($roomContent['24.10.2026']['events'], 'id'));

        $this->getJson(route('events.all', [
            'start_date' => '2021-01-01',
            'end_date' => '2026-01-01',
        ]))->assertOk();
    }

    // ---------- F16/F17: Dienstplan-APIs ----------

    #[Test]
    public function shift_plan_meta_clamps_a_range_longer_than_five_years(): void
    {
        $this->actingAsShiftPlanAdmin();

        $response = $this->getJson(route('shift.plan.meta', [
            'start_date' => '2020-01-01',
            'end_date' => '2027-06-30',
        ]))->assertOk();

        $this->assertSame('2025-01-01', $this->lastPeriodDate($response->json('days')));
    }

    #[Test]
    public function shift_plan_rooms_batch_clamps_room_content_to_the_same_range(): void
    {
        $this->actingAsShiftPlanAdmin();
        $room = Room::factory()->create(['relevant_for_disposition' => true]);
        Shift::factory()->create([
            'event_id' => null,
            'project_id' => null,
            'room_id' => $room->id,
            'start_date' => '2020-01-02',
            'end_date' => '2020-01-02',
            'start' => '10:00',
            'end' => '14:00',
        ]);

        $response = $this->getJson(route('shift.plan.rooms.batch', [
            'start_date' => '2020-01-01',
            'end_date' => '2027-06-30',
        ]))->assertOk();

        $roomData = collect($response->json('rooms'))->firstWhere('roomId', $room->id);
        $this->assertNotNull($roomData);
        $dayKeys = array_keys($roomData['content']);
        $this->assertSame('01.01.2025', end($dayKeys));
        $this->assertCount(1, $roomData['content']['02.01.2020']['shiftIds']);
    }

    #[Test]
    public function shift_plan_event_api_clamps_a_range_longer_than_five_years(): void
    {
        $this->actingAsShiftPlanAdmin();

        $response = $this->getJson(route('shift.plan.all', [
            'start_date' => '2020-01-01',
            'end_date' => '2027-06-30',
        ]))->assertOk();

        $this->assertSame('2025-01-01', $this->lastPeriodDate($response->json('days')));
    }

    #[Test]
    public function shift_plan_meta_clamps_a_huge_range_from_the_saved_filter(): void
    {
        $admin = $this->actingAsShiftPlanAdmin();
        $admin->userFilters()->updateOrCreate(
            ['filter_type' => UserFilterTypes::SHIFT_FILTER->value],
            ['start_date' => '2000-01-01', 'end_date' => '2099-12-31']
        );

        $response = $this->getJson(route('shift.plan.meta'))->assertOk();

        $this->assertSame('2005-01-01', $this->lastPeriodDate($response->json('days')));
    }

    #[Test]
    public function shift_plan_apis_reject_unparseable_dates_with_422(): void
    {
        $this->actingAsShiftPlanAdmin();

        $this->getJson(route('shift.plan.meta', ['start_date' => 'kein-datum', 'end_date' => '2026-01-07']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_date']);
        $this->getJson(route('shift.plan.all', ['start_date' => '2026-01-01', 'end_date' => 'kein-datum']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_date']);
    }

    #[Test]
    public function shift_plan_meta_keeps_a_normal_week_unchanged(): void
    {
        $this->actingAsShiftPlanAdmin();

        $response = $this->getJson(route('shift.plan.meta', [
            'start_date' => '2026-09-07',
            'end_date' => '2026-09-13',
        ]))->assertOk();

        $realDays = array_values(array_filter(
            $response->json('days'),
            static fn (array $day): bool => !($day['isExtraRow'] ?? false)
        ));
        $this->assertCount(7, $realDays);
        $this->assertSame('2026-09-13', $realDays[6]['date']);
    }

    // ---------- F41: PDF-Exporte ----------

    #[Test]
    public function calendar_pdf_rejects_a_range_longer_than_five_years(): void
    {
        $this->actingAsAdmin();
        $this->mockSnappyPdf($capturedViewData);

        $this->postJson(route('calendar.export.pdf'), [
            'start' => '2020-01-01',
            'end' => '2026-01-01',
            'paperSize' => 'a4',
            'paperOrientation' => 'landscape',
            'dpi' => 72,
        ])->assertStatus(422)->assertJsonValidationErrors(['end']);

        $this->assertNull($capturedViewData);
    }

    #[Test]
    public function calendar_pdf_limits_dpi_and_still_exports_a_normal_range(): void
    {
        $this->actingAsAdmin();
        $capturedOptions = [];
        $this->mockSnappyPdf($capturedViewData, $capturedOptions);

        $this->post(route('calendar.export.pdf'), [
            'start' => '2026-09-07',
            'end' => '2026-09-13',
            'paperSize' => 'a4',
            'paperOrientation' => 'landscape',
            'dpi' => 2000,
            'daysPerPage' => -5,
        ])->assertRedirect();

        $this->assertSame(300, $capturedOptions['dpi']);
        $this->assertSame(1, $capturedViewData['DAYS_PER_PAGE']);

        $capturedOptions = [];
        $this->post(route('calendar.export.pdf'), [
            'start' => '2026-09-07',
            'end' => '2026-09-13',
            'paperSize' => 'a4',
            'paperOrientation' => 'landscape',
            'dpi' => 150,
        ])->assertRedirect();

        $this->assertSame(150, $capturedOptions['dpi']);
        $this->assertSame(7, $capturedViewData['DAYS_PER_PAGE']);
    }

    #[Test]
    public function monthly_pdf_rejects_more_than_sixty_months(): void
    {
        $this->actingAsAdmin();
        $this->mockSnappyPdf($capturedViewData);

        $this->postJson(route('calendar.export.monthly-pdf'), [
            'startMonth' => '2020-01',
            'endMonth' => '2025-01',
        ])->assertStatus(422)->assertJsonValidationErrors(['endMonth']);

        $this->assertNull($capturedViewData);
    }

    #[Test]
    public function monthly_pdf_exports_sixty_months_and_clamps_dpi(): void
    {
        $this->actingAsAdmin();
        $capturedOptions = [];
        $this->mockSnappyPdf($capturedViewData, $capturedOptions);

        $this->post(route('calendar.export.monthly-pdf'), [
            'startMonth' => '2020-01',
            'endMonth' => '2024-12',
            'dpi' => 5,
        ])->assertRedirect();

        $this->assertSame(60, $this->exportedMonths($capturedViewData));
        $this->assertSame(72, $capturedOptions['dpi']);
    }

    #[Test]
    public function monthly_pdf_clamps_a_project_range_longer_than_five_years(): void
    {
        $this->actingAsAdmin();
        $this->mockSnappyPdf($capturedViewData);
        $project = Project::factory()->create();
        Event::factory()->create([
            'project_id' => $project->id,
            'start_time' => '2019-03-01 10:00:00',
            'end_time' => '2019-03-01 12:00:00',
        ]);
        Event::factory()->create([
            'project_id' => $project->id,
            'start_time' => '2030-06-01 10:00:00',
            'end_time' => '2030-06-01 12:00:00',
        ]);

        $this->post(route('calendar.export.monthly-pdf'), ['project' => $project->id])->assertRedirect();

        $this->assertSame(CalendarPeriodLimit::MAX_MONTHS, $this->exportedMonths($capturedViewData));
    }

    #[Test]
    public function user_shift_plan_pdf_rejects_more_than_sixty_months(): void
    {
        $this->actingAsAdmin();
        $this->mockSnappyPdf($capturedViewData);
        $worker = User::factory()->create();

        $this->postJson(route('user.shiftplan.export.monthly-pdf', $worker->id), [
            'type' => 'user',
            'model_id' => $worker->id,
            'startMonth' => '2000-01',
            'endMonth' => '2099-12',
        ])->assertStatus(422)->assertJsonValidationErrors(['endMonth']);

        $this->assertNull($capturedViewData);
    }

    #[Test]
    public function user_shift_plan_pdf_still_exports_a_year_with_bounded_dpi(): void
    {
        $this->actingAsAdmin();
        $capturedOptions = [];
        $this->mockSnappyPdf($capturedViewData, $capturedOptions);
        $worker = User::factory()->create();

        $this->post(route('user.shiftplan.export.monthly-pdf', $worker->id), [
            'type' => 'user',
            'model_id' => $worker->id,
            'startMonth' => '2026-01',
            'endMonth' => '2026-12',
            'dpi' => 9999,
        ])->assertRedirect();

        $this->assertNotNull($capturedViewData);
        $this->assertSame(300, $capturedOptions['dpi']);
    }

    // ---------- F56: Tagesaufspannung langer Termine und Höchstdauer ----------

    #[Test]
    public function event_days_are_limited_to_the_requested_window(): void
    {
        $days = EventCalendarDays::betweenWithin(
            '1971-01-01 10:00',
            '2037-12-31 12:00',
            Carbon::parse('2026-10-30'),
            Carbon::parse('2026-11-02')
        );

        $this->assertSame(
            ['30.10.2026', '31.10.2026', '01.11.2026', '02.11.2026'],
            array_map(static fn (Carbon $day): string => $day->format('d.m.Y'), $days)
        );
        $this->assertSame(
            [],
            EventCalendarDays::betweenWithin('2026-01-01 10:00', '2026-01-02 12:00', Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'))
        );
        // Ende um Mitternacht belegt den Folgetag weiterhin nicht
        $this->assertSame(
            ['24.10.2026'],
            array_map(
                static fn (Carbon $day): string => $day->format('d.m.Y'),
                EventCalendarDays::betweenWithin('2026-10-24 22:00', '2026-10-25 00:00', Carbon::parse('2026-10-20'), Carbon::parse('2026-10-31'))
            )
        );
    }

    #[Test]
    public function a_decades_long_event_shows_on_every_day_of_the_requested_month(): void
    {
        $this->actingAsAdmin();
        $room = Room::factory()->create();
        $event = Event::factory()->create([
            'room_id' => $room->id,
            'is_planning' => false,
            'project_id' => null,
            'start_time' => '1971-01-01 10:00:00',
            'end_time' => '2037-12-31 12:00:00',
        ]);

        $response = $this->getJson(route('events.all', [
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
        ]))->assertOk();

        $content = collect($response->json('calendar'))->firstWhere('roomId', $room->id)['content'];
        $this->assertCount(31, $content);
        foreach ($content as $day => $bucket) {
            $this->assertContains($event->id, array_column($bucket['events'], 'id'), $day);
        }
    }

    #[Test]
    public function a_millennia_long_shift_shows_on_every_day_of_the_requested_shift_plan_week(): void
    {
        $this->actingAsShiftPlanAdmin();
        $room = Room::factory()->create(['relevant_for_disposition' => true]);
        $shift = Shift::factory()->create([
            'event_id' => null,
            'project_id' => null,
            'room_id' => $room->id,
            'start_date' => '1000-01-01',
            'end_date' => '9999-12-31',
            'start' => '10:00',
            'end' => '14:00',
        ]);

        $response = $this->getJson(route('shift.plan.rooms.batch', [
            'start_date' => '2026-09-07',
            'end_date' => '2026-09-13',
        ]))->assertOk();

        $content = collect($response->json('rooms'))->firstWhere('roomId', $room->id)['content'];
        $this->assertCount(7, $content);
        foreach ($content as $day => $bucket) {
            $this->assertSame([$shift->id], $bucket['shiftIds'], $day);
        }
    }

    #[Test]
    public function storing_an_event_longer_than_five_years_is_rejected(): void
    {
        $this->actingAsAdmin();
        $eventType = EventType::factory()->create();
        $room = Room::factory()->create();

        $this->postJson(route('events.store'), $this->eventPayload($eventType, $room, [
            'start' => '2026-01-01 10:00',
            'end' => '2031-01-02 10:00',
        ]))->assertStatus(422)->assertJsonValidationErrors(['end']);

        $this->assertDatabaseMissing('events', ['room_id' => $room->id]);
    }

    #[Test]
    public function storing_a_long_but_allowed_event_still_works(): void
    {
        $this->actingAsAdmin();
        $eventType = EventType::factory()->create();
        $room = Room::factory()->create();

        $this->postJson(route('events.store'), $this->eventPayload($eventType, $room, [
            'start' => '2026-01-01 10:00',
            'end' => '2027-12-31 10:00',
        ]))->assertSuccessful();

        $this->assertDatabaseHas('events', ['room_id' => $room->id, 'name' => 'Zeitraum-Test']);
    }

    #[Test]
    public function an_existing_overlong_event_stays_editable_while_its_period_is_unchanged(): void
    {
        EventFacade::fake();
        $this->actingAsAdmin();
        $room = Room::factory()->create();
        $event = Event::factory()->create([
            'room_id' => $room->id,
            'is_planning' => false,
            'project_id' => null,
            'start_time' => '2020-01-01 10:00:00',
            'end_time' => '2030-01-01 10:00:00',
        ]);
        $payload = [
            'start' => '2020-01-01 10:00',
            'end' => '2030-01-01 10:00',
            'projectIdMandatory' => false,
            'creatingProject' => false,
            'eventNameMandatory' => false,
            'eventTypeId' => $event->event_type_id,
            'roomId' => $room->id,
            'title' => 'Umbenannt',
            'isOption' => false,
            'audience' => false,
            'isLoud' => false,
            'allDay' => false,
            'noNotifications' => true,
        ];

        $this->putJson(route('events.update', $event), $payload)->assertSuccessful();
        $this->assertSame('Umbenannt', $event->fresh()->name);

        $this->putJson(route('events.update', $event), array_replace($payload, ['end' => '2031-01-01 10:00']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end']);
        $this->assertSame('2030-01-01 10:00', $event->fresh()->end_time->format('Y-m-d H:i'));
    }

    #[Test]
    public function app_api_rejects_an_event_longer_than_five_years(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsApiUserWith(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
        $project->users()->attach($user->id);
        $eventTypeId = EventType::factory()->create()->id;

        $this->postJson(route('app.v1.projects.events.store', $project), [
            'name' => 'Dauerprobe',
            'start' => '2026-01-01T10:00:00+01:00',
            'end' => '2032-01-01T10:00:00+01:00',
            'all_day' => false,
            'room_id' => null,
            'event_type_id' => $eventTypeId,
        ])->assertStatus(422)->assertJsonValidationErrors(['end']);

        $this->postJson(route('app.v1.projects.events.store', $project), [
            'name' => 'Bauprobe',
            'start' => '2026-01-01T10:00:00+01:00',
            'end' => '2026-01-01T12:00:00+01:00',
            'all_day' => false,
            'room_id' => null,
            'event_type_id' => $eventTypeId,
        ])->assertCreated();
    }
}
