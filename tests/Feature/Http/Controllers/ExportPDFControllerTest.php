<?php

namespace Tests\Feature\Http\Controllers;

use Artwork\Modules\Calendar\Services\EventExportDisplaySettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Enums\UserFilterTypes;
use Artwork\Modules\User\Models\User;
use Barryvdh\Snappy\PdfWrapper;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class ExportPDFControllerTest extends FeatureTestCase
{
    #[Test]
    public function guest_cannot_create_pdf(): void
    {
        // Smoke-only: ExportPDF generates binary content; verify auth gate.
        $this->post(route('calendar.export.pdf'))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function guest_cannot_create_monthly_pdf(): void
    {
        $this->post(route('calendar.export.monthly-pdf'))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function guest_cannot_create_shift_plan_pdf(): void
    {
        $this->post(route('shift.plan.export.pdf'))
            ->assertRedirect(route('login'));
    }

    /**
     * Replace the wkhtmltopdf wrapper so no binary is required; captures the view data.
     *
     * @param array<string, mixed>|null $capturedViewData
     */
    private function mockSnappyPdf(?array &$capturedViewData): void
    {
        $pdf = Mockery::mock(PdfWrapper::class);
        $pdf->shouldReceive('loadView')
            ->andReturnUsing(function (string $view, array $data) use (&$capturedViewData, $pdf) {
                $capturedViewData = $data;

                return $pdf;
            });
        $pdf->shouldReceive('setPaper')->andReturnSelf();
        $pdf->shouldReceive('setOption')->andReturnSelf();
        $pdf->shouldReceive('save')->andReturnSelf();

        $this->app->instance(PdfWrapper::class, $pdf);
    }

    #[Test]
    public function shift_plan_pdf_applies_request_filters_without_persisting_them(): void
    {
        // shift.plan.export.pdf verlangt seit Block 1a 'can view shift plan'
        $user = $this->actingAsUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        $room = Room::factory()->create(['user_id' => $user->id]);
        $otherRoom = Room::factory()->create(['user_id' => $user->id]);

        $savedFilter = $user->userFilters()->create([
            'filter_type' => UserFilterTypes::SHIFT_FILTER->value,
            'room_ids' => [$otherRoom->id],
            'craft_ids' => [999],
        ]);

        $this->mockSnappyPdf($capturedViewData);

        $this->actingAs($user)
            ->post(route('shift.plan.export.pdf'), [
                'start' => '2026-08-10',
                'end' => '2026-08-16',
                'isInProjectView' => false,
                'isDailyView' => false,
                'room_ids' => [$room->id],
                'craft_ids' => [],
                'hideEmptyRooms' => false,
            ])
            ->assertRedirectContains("download");

        // The export renders exactly the requested room, not the saved filter's room.
        self::assertNotNull($capturedViewData);
        self::assertSame([$room->name], $capturedViewData['activeFilter']['rooms']);
        self::assertSame([], $capturedViewData['activeFilter']['crafts']);
        self::assertSame('10.08.2026', $capturedViewData['startDate']);
        self::assertSame('16.08.2026', $capturedViewData['endDate']);
        self::assertCount(1, $capturedViewData['weeks']);

        // The user's saved shift plan filter must stay untouched by export overrides.
        $savedFilter->refresh();
        self::assertSame([$otherRoom->id], $savedFilter->room_ids);
        self::assertSame([999], $savedFilter->craft_ids);
    }

    #[Test]
    public function shift_plan_pdf_caps_period_at_six_months(): void
    {
        // shift.plan.export.pdf verlangt seit Block 1a 'can view shift plan'
        $user = $this->actingAsUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        Room::factory()->create(['user_id' => $user->id]);

        $this->mockSnappyPdf($capturedViewData);

        $this->actingAs($user)
            ->post(route('shift.plan.export.pdf'), [
                'start' => '2026-01-01',
                'end' => '2027-06-30',
                'isInProjectView' => false,
                'isDailyView' => false,
            ])
            ->assertRedirectContains("download");

        self::assertNotNull($capturedViewData);
        self::assertSame('01.01.2026', $capturedViewData['startDate']);
        self::assertSame('03.07.2026', $capturedViewData['endDate']);
    }

    #[Test]
    public function shift_plan_pdf_can_hide_rooms_without_content(): void
    {
        // shift.plan.export.pdf verlangt seit Block 1a 'can view shift plan'
        $user = $this->actingAsUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        Room::factory()->create(['user_id' => $user->id]);

        $this->mockSnappyPdf($capturedViewData);

        $this->actingAs($user)
            ->post(route('shift.plan.export.pdf'), [
                'start' => '2026-08-10',
                'end' => '2026-08-16',
                'isInProjectView' => false,
                'isDailyView' => false,
                'hideEmptyRooms' => true,
            ])
            ->assertRedirectContains("download");

        self::assertNotNull($capturedViewData);
        self::assertCount(0, $capturedViewData['rooms']);
        self::assertTrue($capturedViewData['hideEmptyRooms']);
    }

    #[Test]
    public function calendar_pdf_without_saved_filter_and_payload_uses_the_default_period(): void
    {
        // Ohne Kalenderfilter und ohne „filter“ im Request gab es vorher einen TypeError (500).
        $user = $this->actingAsAdmin();
        $user->userFilters()->delete();
        $this->mockSnappyPdf($capturedViewData);

        $this->post(route('calendar.export.pdf'))->assertRedirectContains('download');

        self::assertNotNull($capturedViewData);
    }

    #[Test]
    public function calendar_pdf_rejects_unknown_projects_and_invalid_dates(): void
    {
        $this->actingAsAdmin();
        $this->mockSnappyPdf($capturedViewData);

        $this->post(route('calendar.export.pdf'), ['project' => 999999999, 'start' => 'kein-datum'])
            ->assertSessionHasErrors(['project', 'start']);
        $this->post(route('calendar.export.monthly-pdf'), ['project' => 999999999, 'filter' => 'x'])
            ->assertSessionHasErrors(['project', 'filter']);

        self::assertNull($capturedViewData);
    }

    #[Test]
    public function monthly_pdf_with_end_month_before_start_month_exports_the_swapped_range(): void
    {
        // Sentry HAU-ARTWORK-64: Bis-Monat vor Von-Monat ließ die Monatsliste leer → 500
        $this->actingAsAdmin();
        $this->mockSnappyPdf($capturedViewData);

        $this->post(route('calendar.export.monthly-pdf'), [
            'startMonth' => '2026-12',
            'endMonth' => '2026-10',
        ])->assertRedirectContains('download');

        self::assertNotNull($capturedViewData);
        // Fortlaufende Tagesliste: drei Monate, jeweils mit Monatsüberschrift am Ersten
        $monthLabels = array_values(array_filter(array_column($capturedViewData['days'], 'monthLabel')));
        self::assertCount(3, $monthLabels);
        self::assertCount(92, $capturedViewData['days']);
        self::assertSame('Do, 01.10.26', $capturedViewData['days'][0]['display']);
    }

    #[Test]
    public function monthly_overview_shows_identical_type_and_names_only_once(): void
    {
        // Kundenfall: Terminart-Kürzel = Name ("TE TE") und Terminname = Projektname
        $eventTypeAbbreviationOnly = (object) ['abbreviation' => 'TE', 'name' => 'TE', 'hex_code' => '#A7A6B1'];
        $eventTypeDistinct = (object) ['abbreviation' => 'Ab', 'name' => 'Abbau', 'hex_code' => '#A7A6B1'];
        $project = (object) ['name' => 'Love is a Verb #2'];
        $room = (object) ['id' => 1, 'name' => 'HAU1'];

        $html = view('pdf.calendarMonthlyOverview', [
            'title' => 'Monatsübersicht',
            'rooms' => [$room],
            'calendarLookup' => [
                1 => ['01.10.2026' => ['events' => [
                    (object) [
                        'start' => '2026-10-01 10:00:00',
                        'end' => '2026-10-01 20:00:00',
                        'eventType' => $eventTypeAbbreviationOnly,
                        'project' => $project,
                        'eventName' => 'Love is a Verb #2',
                    ],
                    (object) [
                        'start' => '2026-10-01 21:00:00',
                        'end' => '2026-10-01 22:00:00',
                        'eventType' => $eventTypeDistinct,
                        'project' => $project,
                        'eventName' => 'Bühne leeren',
                    ],
                ]]],
            ],
            'days' => [[
                'fullDay' => '01.10.2026',
                'display' => 'Do, 01.10.26',
                'isWeekend' => false,
                'monthLabel' => 'Oktober 2026',
            ]],
            'created_by' => 'Test',
            'created_date' => '27.10.2026',
            'bigLogoBase64' => null,
            'display' => EventExportDisplaySettings::fromRequest(null, null),
            'paperSize' => 'a3',
        ])->render();

        self::assertStringContainsString('10:00-20:00 TE', $html);
        self::assertStringNotContainsString('TE TE', $html);
        // Projektname fett, abweichender Terminname dahinter in normaler Schrift
        self::assertSame(2, substr_count($html, '<span class="evt-strong">Love is a Verb #2</span>'));
        self::assertSame(1, substr_count($html, '<span class="evt-strong">Love is a Verb #2</span>, Bühne leeren'));
        self::assertStringContainsString('21:00-22:00 Ab Abbau', $html);
    }

    /**
     * @param array<string, mixed> $displayOverrides
     * @param array<string, mixed> $viewData
     */
    private function renderMonthlyOverview(array $displayOverrides = [], array $viewData = []): string
    {
        $event = (object) [
            'start' => '2026-10-31 19:30:00',
            'end' => '2026-10-31 21:00:00',
            'eventType' => (object) ['id' => 7, 'abbreviation' => 'V1', 'name' => 'Premiere', 'hex_code' => '#FF0000'],
            'project' => (object) ['name' => 'Hamlet'],
            'eventName' => 'Einführung im Foyer',
            'artistNames' => 'Compagnie Nord',
        ];

        return view('pdf.calendarMonthlyOverview', array_merge([
            'title' => 'Monatsübersicht',
            'rooms' => [(object) ['id' => 1, 'name' => 'HAU1']],
            'calendarLookup' => [1 => ['31.10.2026' => ['events' => [$event]]]],
            'days' => [
                ['fullDay' => '31.10.2026', 'display' => 'Sa, 31.10.26', 'isWeekend' => true, 'monthLabel' => null],
                [
                    'fullDay' => '01.11.2026',
                    'display' => 'So, 01.11.26',
                    'isWeekend' => true,
                    'monthLabel' => 'November 2026',
                ],
            ],
            'created_by' => 'Test',
            'created_date' => '14.12.2026',
            'bigLogoBase64' => null,
            'display' => EventExportDisplaySettings::fromRequest($displayOverrides, null),
            'paperSize' => 'a3',
        ], $viewData))->render();
    }

    #[Test]
    public function monthly_overview_runs_continuously_with_year_in_the_date_column(): void
    {
        $html = $this->renderMonthlyOverview();

        self::assertStringContainsString('Sa, 31.10.26', $html);
        self::assertStringContainsString('So, 01.11.26', $html);
        // Eine einzige Tabelle ohne Seitenumbruch je Monat, Monatswechsel als Zwischenzeile
        self::assertSame(1, substr_count($html, '<table class="monthly">'));
        self::assertStringNotContainsString('page-break-after: always', $html);
        self::assertSame(1, substr_count($html, '<tr class="month-row">'));
        self::assertStringContainsString('November 2026', $html);
    }

    #[Test]
    public function monthly_overview_puts_artists_before_the_project_and_only_those_in_bold(): void
    {
        $html = $this->renderMonthlyOverview(['project_artists' => true]);

        self::assertStringContainsString(
            '<span class="evt-strong">Compagnie Nord, Hamlet</span>, Einführung im Foyer',
            $html
        );
        // Künstler:innen stehen nur in der Titelzeile, nicht noch einmal als Zusatzzeile
        self::assertSame(1, substr_count($html, 'Compagnie Nord'));
        self::assertMatchesRegularExpression('/\.evt-line1 \{[^}]*font-weight: 400;/', $html);
    }

    #[Test]
    public function monthly_overview_hides_the_time_when_the_export_option_is_off(): void
    {
        self::assertStringContainsString('19:30-21:00 V1 Premiere', $this->renderMonthlyOverview());

        $html = $this->renderMonthlyOverview(['show_event_time' => false]);

        self::assertStringNotContainsString('19:30', $html);
        self::assertStringContainsString('V1 Premiere', $html);
    }

    #[Test]
    public function monthly_overview_shows_day_remarks_in_their_own_column(): void
    {
        self::assertStringNotContainsString('class="day-remark ', $this->renderMonthlyOverview());

        $html = $this->renderMonthlyOverview([], [
            'showDayRemarks' => true,
            'dayRemarks' => ['31.10.2026' => 'Haus geschlossen ab 23 Uhr'],
        ]);

        self::assertStringContainsString('Haus geschlossen ab 23 Uhr', $html);
        self::assertSame(2, substr_count($html, 'class="day-remark '));
    }

    #[Test]
    public function monthly_pdf_passes_visible_day_remarks_to_the_view(): void
    {
        $this->actingAsAdmin();
        $calendarSettings = app(\App\Settings\GeneralCalendarSettings::class);
        $calendarSettings->day_remarks_enabled = true;
        $calendarSettings->save();
        \Artwork\Modules\Calendar\Models\DayRemark::query()->create([
            'date' => '2026-10-05',
            'remark' => 'Betriebsversammlung',
        ]);
        $this->mockSnappyPdf($capturedViewData);

        $this->post(route('calendar.export.monthly-pdf'), [
            'startMonth' => '2026-10',
            'endMonth' => '2026-10',
            'displaySettings' => ['show_day_remarks' => true],
        ])->assertRedirectContains('download');

        self::assertTrue($capturedViewData['showDayRemarks']);
        self::assertSame(['05.10.2026' => 'Betriebsversammlung'], $capturedViewData['dayRemarks']);

        $this->post(route('calendar.export.monthly-pdf'), [
            'startMonth' => '2026-10',
            'endMonth' => '2026-10',
            'displaySettings' => ['show_day_remarks' => false],
        ])->assertRedirectContains('download');

        self::assertFalse($capturedViewData['showDayRemarks']);
    }

    #[Test]
    public function only_marked_event_types_keep_their_colour_in_exports(): void
    {
        $marked = \Artwork\Modules\EventType\Models\EventType::factory()->create([
            'hex_code' => '#FF0000',
            'highlight_color' => true,
        ]);
        $other = \Artwork\Modules\EventType\Models\EventType::factory()->create(['hex_code' => '#00FF00']);
        $display = EventExportDisplaySettings::fromRequest(null, null);

        self::assertSame('#FF0000', $display->resolveColor($marked, null, false, null));
        self::assertSame(EventExportDisplaySettings::NEUTRAL_COLOR, $display->resolveColor($other, null, false, null));

        $marked->update(['highlight_color' => false]);
        $unrestricted = EventExportDisplaySettings::fromRequest(null, null);

        self::assertSame('#00FF00', $unrestricted->resolveColor($other, null, false, null));
    }
}
