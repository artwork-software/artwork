<?php

namespace Tests\Feature\Settings;

use App\Settings\HolidaySettings;
use Artwork\Modules\Holidays\Models\Holiday;
use Artwork\Modules\Holidays\Models\Subdivision;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class HolidaySettingsUxTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Die Test-DB kann geseedete Einträge enthalten; die Zahlen der Vorschau brauchen einen leeren Bestand
        DB::table('holidays_subdivisions')->delete();
        Holiday::query()->delete();
    }

    #[Test]
    public function the_page_gets_the_complete_list_with_plain_dates_and_regions(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        config(['app.country' => 'ch']);
        $hamburg = $this->subdivision('Hamburg', 'HH');
        $summer = $this->holiday('Sommerferien', '2026-07-06', [
            'end_date' => '2026-08-14',
            'type' => Holiday::TYPE_SCHOOL,
            'from_api' => true,
        ], [$hamburg]);
        foreach (range(1, 12) as $day) {
            $this->holiday('Eintrag ' . $day, sprintf('2027-01-%02d', $day));
        }

        $this->get(route('holiday.management'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Holidays/Index')
                ->where('instanceCountry', 'CH')
                // Keine Seitenaufteilung mehr: alle 13 Einträge kommen auf einmal
                ->has('holidays', 13)
                ->where('holidays.0.id', $summer->id)
                ->where('holidays.0.date', '2026-07-06')
                ->where('holidays.0.end_date', '2026-08-14')
                ->where('holidays.0.type', Holiday::TYPE_SCHOOL)
                ->where('holidays.0.from_api', true)
                ->where('holidays.0.treatAsSpecialDay', false)
                ->where('holidays.0.subdivisions.0.id', $hamburg->id)
                ->where('holidays.0.subdivisions.0.country_code', 'DE')
                ->where('subdivisions', fn ($rows) => $rows->contains(
                    fn ($row) => $row['id'] === $hamburg->id && $row['country_code'] === 'DE'
                )));
    }

    #[Test]
    public function the_preview_counts_new_updated_and_removed_entries_without_changing_anything(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $hamburg = $this->subdivision('Hamburg', 'HH');
        $newYear = $this->holiday('Neujahr', '2026-01-01', ['from_api' => true], [$hamburg]);
        $outdated = $this->holiday('Alter Feiertag', '2026-05-05', ['from_api' => true], [$hamburg]);
        $own = $this->holiday('Hausfeiertag', '2026-06-01');

        Http::fake(fn () => Http::response([
            $this->apiHoliday('p-1', 'Neujahr', 'Public', '2026-01-01', '2026-01-01', 'DE-HH'),
            $this->apiHoliday('p-2', 'Tag der Arbeit', 'Public', '2026-05-01', '2026-05-01', 'DE-HH'),
        ]));

        $this->postJson(route('holiday.api.preview'), $this->importPayload([$hamburg]))
            ->assertOk()
            ->assertExactJson(['created' => 1, 'updated' => 1, 'removed' => 1]);

        $this->assertDatabaseMissing('holidays', ['name' => 'Tag der Arbeit']);
        $this->assertDatabaseHas('holidays', ['id' => $outdated->id]);
        $this->assertDatabaseHas('holidays', ['id' => $newYear->id, 'remote_identifier' => null]);
        $this->assertDatabaseHas('holidays', ['id' => $own->id]);
    }

    #[Test]
    public function the_import_keeps_the_special_day_ticks_of_existing_entries(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $hamburg = $this->subdivision('Hamburg', 'HH');
        // Beide Haken weichen bewusst vom Vorgabewert ihres Typs ab
        $newYear = $this->holiday('Neujahr', '2026-01-01', [
            'from_api' => true,
            'type' => Holiday::TYPE_PUBLIC,
            'treatAsSpecialDay' => false,
            'color' => '#111111',
        ], [$hamburg]);
        $summer = $this->holiday('Sommerferien', '2026-07-06', [
            'end_date' => '2026-08-14',
            'from_api' => true,
            'type' => Holiday::TYPE_SCHOOL,
            'treatAsSpecialDay' => true,
        ], [$hamburg]);

        Http::fake(function (ClientRequest $request) {
            if (str_contains($request->url(), 'SchoolHolidays')) {
                return Http::response([
                    $this->apiHoliday('s-1', 'Sommerferien', 'School', '2026-07-06', '2026-08-19', 'DE-HH'),
                ]);
            }

            return Http::response([
                $this->apiHoliday('p-1', 'Neujahr', 'Public', '2026-01-01', '2026-01-01', 'DE-HH'),
                $this->apiHoliday('p-2', 'Tag der Arbeit', 'Public', '2026-05-01', '2026-05-01', 'DE-HH'),
            ]);
        });

        $this->postJson(route('holiday.api.call'), $this->importPayload([$hamburg], true, true, '#abcdef'))
            ->assertOk()
            ->assertExactJson(['created' => 1, 'updated' => 2, 'removed' => 0]);

        // Gleiche Einträge (gleiche ID), Haken unverändert, übrige Daten von der Schnittstelle
        $this->assertDatabaseHas('holidays', [
            'id' => $newYear->id,
            'treatAsSpecialDay' => false,
            'remote_identifier' => 'p-1',
            'color' => '#abcdef',
            'from_api' => true,
        ]);
        $this->assertDatabaseHas('holidays', [
            'id' => $summer->id,
            'treatAsSpecialDay' => true,
            'remote_identifier' => 's-1',
            'type' => Holiday::TYPE_SCHOOL,
        ]);
        $this->assertSame('2026-08-19', $summer->fresh()->end_date->toDateString());
        // Neue Einträge bekommen den Vorgabewert ihres Typs
        $this->assertDatabaseHas('holidays', [
            'name' => 'Tag der Arbeit',
            'treatAsSpecialDay' => true,
            'type' => Holiday::TYPE_PUBLIC,
            'from_api' => true,
            'color' => '#abcdef',
        ]);
        $this->assertSame(1, Holiday::query()->where('name', 'Neujahr')->count());
        $this->assertSame(3, Holiday::query()->count());

        $settings = app(HolidaySettings::class);
        $this->assertSame([$hamburg->id], array_map('intval', $settings->subdivisions));
        $this->assertTrue($settings->public_holidays);
        $this->assertTrue($settings->school_holidays);
    }

    #[Test]
    public function the_import_assigns_ticks_by_name_date_and_region(): void
    {
        $this->actingAsAdmin();
        $hamburg = $this->subdivision('Hamburg', 'HH');
        $bavaria = $this->subdivision('Bayern', 'BY');
        $attributes = ['from_api' => true, 'type' => Holiday::TYPE_SCHOOL, 'end_date' => '2026-08-14'];
        $summerHamburg = $this->holiday('Sommerferien', '2026-07-06', $attributes + ['treatAsSpecialDay' => true], [
            $hamburg,
        ]);
        $summerBavaria = $this->holiday('Sommerferien', '2026-07-06', $attributes + ['treatAsSpecialDay' => false], [
            $bavaria,
        ]);

        // Bayern kommt zuerst zurück: die Reihenfolge darf die Zuordnung nicht bestimmen
        Http::fake(fn (ClientRequest $request) => Http::response(
            str_contains(urldecode($request->url()), 'subdivisionCode=DE-BY')
                ? [$this->apiHoliday('s-by', 'Sommerferien', 'School', '2026-07-06', '2026-09-07', 'DE-BY')]
                : [$this->apiHoliday('s-hh', 'Sommerferien', 'School', '2026-07-06', '2026-08-14', 'DE-HH')]
        ));

        $this->postJson(route('holiday.api.call'), $this->importPayload([$bavaria, $hamburg], false, true))
            ->assertOk()
            ->assertExactJson(['created' => 0, 'updated' => 2, 'removed' => 0]);

        $this->assertDatabaseHas('holidays', [
            'id' => $summerHamburg->id,
            'treatAsSpecialDay' => true,
            'remote_identifier' => 's-hh',
        ]);
        $this->assertDatabaseHas('holidays', [
            'id' => $summerBavaria->id,
            'treatAsSpecialDay' => false,
            'remote_identifier' => 's-by',
        ]);
        $this->assertSame('2026-09-07', $summerBavaria->fresh()->end_date->toDateString());
    }

    #[Test]
    public function the_import_keeps_the_tick_when_more_regions_are_selected_than_before(): void
    {
        $this->actingAsAdmin();
        $hamburg = $this->subdivision('Hamburg', 'HH');
        $bavaria = $this->subdivision('Bayern', 'BY');
        $reformation = $this->holiday('Reformationstag', '2026-10-31', [
            'from_api' => true,
            'type' => Holiday::TYPE_PUBLIC,
            'treatAsSpecialDay' => false,
        ], [$hamburg]);

        Http::fake(fn () => Http::response([[
            ...$this->apiHoliday('p-ref', 'Reformationstag', 'Public', '2026-10-31', '2026-10-31', 'DE-HH'),
            'subdivisions' => [
                ['code' => 'DE-HH', 'shortName' => 'HH'],
                ['code' => 'DE-BY', 'shortName' => 'BY'],
            ],
        ]]));

        $this->postJson(route('holiday.api.call'), $this->importPayload([$hamburg, $bavaria]))
            ->assertOk()
            ->assertExactJson(['created' => 0, 'updated' => 1, 'removed' => 0]);

        $fresh = $reformation->fresh();
        $this->assertFalse($fresh->treatAsSpecialDay);
        $this->assertEqualsCanonicalizing(
            [$hamburg->id, $bavaria->id],
            $fresh->subdivisions->pluck('id')->all()
        );
    }

    #[Test]
    public function the_import_removes_outdated_imported_entries_and_keeps_own_entries(): void
    {
        $this->actingAsAdmin();
        $hamburg = $this->subdivision('Hamburg', 'HH');
        $outdated = $this->holiday('Alter Feiertag', '2026-05-05', ['from_api' => true], [$hamburg]);
        $own = $this->holiday('Neujahr', '2026-01-01', ['treatAsSpecialDay' => false]);

        Http::fake(fn () => Http::response([
            $this->apiHoliday('p-1', 'Neujahr', 'Public', '2026-01-01', '2026-01-01', 'DE-HH'),
        ]));

        $this->postJson(route('holiday.api.call'), $this->importPayload([$hamburg]))
            ->assertOk()
            ->assertExactJson(['created' => 1, 'updated' => 0, 'removed' => 1]);

        $this->assertDatabaseMissing('holidays', ['id' => $outdated->id]);
        $this->assertDatabaseMissing('holidays_subdivisions', ['holiday_id' => $outdated->id]);
        // Der eigene Eintrag mit gleichem Namen und Datum wird nicht vom Import übernommen
        $this->assertDatabaseHas('holidays', [
            'id' => $own->id,
            'from_api' => false,
            'treatAsSpecialDay' => false,
            'remote_identifier' => null,
        ]);
        $this->assertDatabaseHas('holidays', ['name' => 'Neujahr', 'from_api' => true, 'remote_identifier' => 'p-1']);
    }

    #[Test]
    public function regions_with_the_same_code_in_two_countries_are_not_mixed_up(): void
    {
        $this->actingAsAdmin();
        $berlin = $this->subdivision('Berlin', 'BE', 'DE');
        $bern = $this->subdivision('Bern', 'BE', 'CH');

        Http::fake(fn () => Http::response([
            $this->apiHoliday('ch-1', 'Berchtoldstag', 'Public', '2027-01-02', '2027-01-02', 'CH-BE'),
        ]));

        $this->postJson(route('holiday.api.call'), $this->importPayload([$bern]))->assertOk();

        $holiday = Holiday::query()->where('remote_identifier', 'ch-1')->firstOrFail();
        $this->assertSame([$bern->id], $holiday->subdivisions->pluck('id')->all());
        $this->assertSame('CH', $holiday->country);
        $this->assertNotContains($berlin->id, $holiday->subdivisions->pluck('id')->all());
    }

    #[Test]
    public function the_import_needs_a_region_and_at_least_one_kind_of_entry(): void
    {
        $this->actingAsAdmin();
        $hamburg = $this->subdivision('Hamburg', 'HH');
        $imported = $this->holiday('Neujahr', '2026-01-01', ['from_api' => true], [$hamburg]);
        Http::fake();

        foreach (['holiday.api.preview', 'holiday.api.call'] as $routeName) {
            $this->postJson(route($routeName), $this->importPayload([]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('selectedSubdivisions');
            $this->postJson(route($routeName), $this->importPayload([$hamburg], false, false))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('public_holidays');
            $this->postJson(route($routeName), ['selectedSubdivisions' => [['id' => 0]], 'public_holidays' => true])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('selectedSubdivisions.0.id');
            $this->postJson(route($routeName), $this->importPayload([$hamburg], true, false, 'red; url(x)'))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('color');
        }

        // Früher löschte ein Import ohne Auswahl alle importierten Einträge
        $this->assertDatabaseHas('holidays', ['id' => $imported->id]);
        Http::assertNothingSent();
    }

    #[Test]
    public function a_failing_interface_is_reported_and_changes_nothing(): void
    {
        $this->actingAsAdmin();
        $hamburg = $this->subdivision('Hamburg', 'HH');
        $imported = $this->holiday('Neujahr', '2026-01-01', ['from_api' => true], [$hamburg]);
        Http::fake(fn () => Http::response('down', 503));

        foreach (['holiday.api.preview', 'holiday.api.call'] as $routeName) {
            $this->postJson(route($routeName), $this->importPayload([$hamburg]))
                ->assertStatus(502)
                ->assertJsonStructure(['message']);
        }

        $this->assertDatabaseHas('holidays', ['id' => $imported->id, 'from_api' => true]);
        $this->assertSame(1, Holiday::query()->count());
    }

    #[Test]
    public function shift_planners_can_neither_preview_nor_import(): void
    {
        $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);
        $hamburg = $this->subdivision('Hamburg', 'HH');
        Http::fake();

        $this->postJson(route('holiday.api.preview'), $this->importPayload([$hamburg]))->assertForbidden();
        $this->postJson(route('holiday.api.call'), $this->importPayload([$hamburg]))->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(0, Holiday::query()->count());
    }

    #[Test]
    public function shift_planners_toggle_the_special_day_tick_without_the_settings_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);
        $holiday = $this->holiday('Sommerferien', '2026-07-06', ['type' => Holiday::TYPE_SCHOOL]);

        $this->patchJson(route('holiday.special-day.update', $holiday), ['treatAsSpecialDay' => true])
            ->assertOk()
            ->assertExactJson(['id' => $holiday->id, 'treatAsSpecialDay' => true]);
        $this->assertTrue($holiday->fresh()->treatAsSpecialDay);

        // Die Sammelroute bleibt der Verwaltung vorbehalten
        $this->postJson(route('holiday.batch-update'), ['holidays' => [$holiday->id => false]])->assertForbidden();
        $this->assertTrue($holiday->fresh()->treatAsSpecialDay);
    }

    /**
     * Unverändert: die Einzelroute gehört der Dienstplanung, die Verwaltung speichert über die
     * Sammelroute. Die Seite wählt die Route nach dem Recht.
     */
    #[Test]
    public function the_settings_permission_alone_saves_the_tick_through_the_batch_route(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $holiday = $this->holiday('Neujahr', '2026-01-01', ['treatAsSpecialDay' => true]);
        $other = $this->holiday('Sommerferien', '2026-07-06');

        $this->patchJson(route('holiday.special-day.update', $holiday), ['treatAsSpecialDay' => false])
            ->assertForbidden();
        $this->assertTrue($holiday->fresh()->treatAsSpecialDay);

        $this->postJson(route('holiday.batch-update'), ['holidays' => [$holiday->id => false, $other->id => true]])
            ->assertOk();
        $this->assertFalse($holiday->fresh()->treatAsSpecialDay);
        $this->assertTrue($other->fresh()->treatAsSpecialDay);
    }

    #[Test]
    public function users_without_either_permission_cannot_change_the_tick(): void
    {
        $this->actingAsUserWith([]);
        $holiday = $this->holiday('Neujahr', '2026-01-01');

        $this->patchJson(route('holiday.special-day.update', $holiday), ['treatAsSpecialDay' => true])
            ->assertForbidden();
        $this->postJson(route('holiday.batch-update'), ['holidays' => [$holiday->id => true]])->assertForbidden();

        $this->assertFalse($holiday->fresh()->treatAsSpecialDay);
    }

    #[Test]
    public function the_special_day_routes_reject_invalid_values(): void
    {
        $this->actingAsAdmin();
        $holiday = $this->holiday('Neujahr', '2026-01-01');

        $this->patchJson(route('holiday.special-day.update', $holiday), ['treatAsSpecialDay' => 'vielleicht'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('treatAsSpecialDay');
        $this->postJson(route('holiday.batch-update'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('holidays');
        $this->postJson(route('holiday.batch-update'), ['holidays' => [$holiday->id => 'vielleicht']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('holidays.' . $holiday->id);

        $this->assertFalse($holiday->fresh()->treatAsSpecialDay);
    }

    #[Test]
    public function saving_a_holiday_reports_validation_errors_per_field(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $holiday = $this->holiday('Hausfeiertag', '2026-06-01');
        $invalid = [
            'name' => '',
            'date' => '2026-07-10',
            'end_date' => '2026-07-01',
            'yearly' => false,
            'color' => 'red',
            'type' => 'bogus',
            'selectedSubdivisions' => [['id' => 0]],
        ];
        $fields = ['name', 'end_date', 'color', 'type', 'selectedSubdivisions.0.id'];

        $this->postJson(route('holiday.store'), $invalid)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($fields);
        $this->patchJson(route('holiday.update', $holiday), $invalid)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($fields);
        $this->postJson(route('holiday.store'), ['name' => 'Ohne Datum', 'yearly' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->assertSame(1, Holiday::query()->count());
        $this->assertSame('Hausfeiertag', $holiday->fresh()->name);
    }

    #[Test]
    public function a_period_may_end_on_its_first_day_or_have_no_end_date(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $hamburg = $this->subdivision('Hamburg', 'HH');

        $this->postJson(route('holiday.store'), [
            'name' => 'Betriebsferien',
            'date' => '2026-07-10',
            'end_date' => '2026-07-10',
            'yearly' => true,
            'color' => '#abcdef',
            'type' => Holiday::TYPE_CUSTOM,
            'selectedSubdivisions' => [['id' => $hamburg->id]],
        ])->assertOk();
        $this->postJson(route('holiday.store'), [
            'name' => 'Brückentag',
            'date' => '2026-05-15',
            'end_date' => null,
            'yearly' => false,
            'selectedSubdivisions' => [],
        ])->assertOk();

        $this->assertDatabaseHas('holidays', ['name' => 'Betriebsferien', 'yearly' => true, 'from_api' => false]);
        $bridgeDay = Holiday::query()->where('name', 'Brückentag')->firstOrFail();
        $this->assertSame('2026-05-15', $bridgeDay->end_date->toDateString());
    }

    #[Test]
    public function deleting_a_holiday_needs_the_settings_permission(): void
    {
        $holiday = $this->holiday('Hausfeiertag', '2026-06-01', [], [$this->subdivision('Hamburg', 'HH')]);

        $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);
        $this->deleteJson(route('holiday.delete', $holiday))->assertForbidden();
        $this->assertDatabaseHas('holidays', ['id' => $holiday->id]);

        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $this->deleteJson(route('holiday.delete', $holiday))->assertOk();
        $this->assertDatabaseMissing('holidays', ['id' => $holiday->id]);
        $this->assertDatabaseMissing('holidays_subdivisions', ['holiday_id' => $holiday->id]);
    }

    private function subdivision(string $name, string $code, string $country = 'DE'): Subdivision
    {
        return Subdivision::create(['name' => $name, 'code' => $code, 'country_code' => $country]);
    }

    /**
     * @param array<string, mixed> $attributes
     * @param array<int, Subdivision> $subdivisions
     */
    private function holiday(string $name, string $date, array $attributes = [], array $subdivisions = []): Holiday
    {
        $holiday = Holiday::query()->forceCreate($attributes + [
            'name' => $name,
            'date' => $date,
            'end_date' => $date,
            'yearly' => false,
            'color' => '#abcdef',
            'country' => 'DE',
            'from_api' => false,
            'treatAsSpecialDay' => false,
            'type' => Holiday::TYPE_CUSTOM,
        ]);
        $holiday->subdivisions()->attach(
            array_map(static fn (Subdivision $subdivision): int => $subdivision->id, $subdivisions)
        );

        return $holiday;
    }

    /**
     * @param array<int, Subdivision> $subdivisions
     * @return array<string, mixed>
     */
    private function importPayload(
        array $subdivisions,
        bool $publicHolidays = true,
        bool $schoolHolidays = false,
        string $color = '#abcdef'
    ): array {
        return [
            'selectedSubdivisions' => array_map(
                static fn (Subdivision $subdivision): array => ['id' => $subdivision->id, 'code' => $subdivision->code],
                $subdivisions
            ),
            'public_holidays' => $publicHolidays,
            'school_holidays' => $schoolHolidays,
            'color' => $color,
        ];
    }

    /**
     * Eintrag im Format der OpenHolidays-Schnittstelle; `$subdivisionCode` wie "DE-HH".
     *
     * @return array<string, mixed>
     */
    private function apiHoliday(
        string $id,
        string $name,
        string $type,
        string $start,
        string $end,
        string $subdivisionCode
    ): array {
        return [
            'id' => $id,
            'startDate' => $start,
            'endDate' => $end,
            'type' => $type,
            'name' => [['language' => 'DE', 'text' => $name]],
            'regionalScope' => 'Regional',
            'temporalScope' => 'FullDay',
            'nationwide' => false,
            'subdivisions' => [['code' => $subdivisionCode, 'shortName' => explode('-', $subdivisionCode)[1]]],
        ];
    }
}
