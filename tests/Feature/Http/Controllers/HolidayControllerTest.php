<?php

namespace Tests\Feature\Http\Controllers;

use Artwork\Modules\Holidays\Models\Holiday;
use Artwork\Modules\Holidays\Models\Subdivision;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class HolidayControllerTest extends FeatureTestCase
{
    #[Test]
    public function guest_cannot_view_index(): void
    {
        $this->get(route('holidays.index'))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function admin_can_view_index(): void
    {
        $this->actingAsAdmin();

        $this->get(route('holidays.index'))->assertOk();
    }

    #[Test]
    public function admin_can_view_management(): void
    {
        $this->actingAsAdmin();

        $this->get(route('holiday.management'))->assertOk();
    }

    #[Test]
    public function guest_cannot_store(): void
    {
        $this->post(route('holidays.store'), ['name' => 'X'])
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function admin_can_store_holiday(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('holidays.store'), [
            'name' => 'New Year',
            'date' => '2026-01-01',
            'end_date' => '2026-01-01',
            'yearly' => true,
            'color' => '#abcdef',
            'treatAsSpecialDay' => false,
            'selectedSubdivisions' => [],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('holidays', ['name' => 'New Year']);
    }

    #[Test]
    public function admin_can_show_holiday(): void
    {
        $this->actingAsAdmin();
        $holiday = Holiday::query()->forceCreate([
            'name' => 'X',
            'date' => '2026-01-01',
            'end_date' => '2026-01-01',
            'yearly' => false,
            'color' => '#abcdef',
        ]);

        $this->get(route('holidays.show', $holiday))->assertOk();
    }

    #[Test]
    public function admin_can_update_holiday(): void
    {
        $this->actingAsAdmin();
        $holiday = Holiday::query()->forceCreate([
            'name' => 'X',
            'date' => '2026-01-01',
            'end_date' => '2026-01-01',
            'yearly' => false,
            'color' => '#abcdef',
        ]);

        $response = $this->patch(route('holidays.update', $holiday), [
            'name' => 'Updated',
            'date' => '2026-02-01',
            'end_date' => '2026-02-01',
            'yearly' => true,
            'color' => '#aabbcc',
            'treatAsSpecialDay' => false,
            'selectedSubdivisions' => [],
        ]);

        $response->assertOk();
        $this->assertSame('Updated', $holiday->fresh()->name);
    }

    #[Test]
    public function update_without_end_date_ends_the_holiday_on_its_start_day(): void
    {
        $this->actingAsAdmin();
        $holiday = Holiday::query()->forceCreate([
            'name' => 'X',
            'date' => '2026-01-01',
            'end_date' => '2026-01-03',
            'yearly' => false,
            'color' => '#abcdef',
        ]);

        $this->patch(route('holidays.update', $holiday), [
            'name' => 'X',
            'date' => '2026-02-01',
            'end_date' => null,
            'yearly' => false,
            'color' => '#abcdef',
            'selectedSubdivisions' => [],
        ])->assertOk();

        $this->assertSame('2026-02-01', $holiday->fresh()->end_date->toDateString());
        // Kalender bleibt erreichbar (vorher 500 durch end_date = null)
        $this->get(route('events'))->assertOk();
    }

    #[Test]
    public function migration_backfills_missing_end_dates_with_the_start_date(): void
    {
        $id = (int) DB::table('holidays')->insertGetId([
            'name' => 'Altbestand',
            'date' => '2026-03-05',
            'end_date' => null,
            'from_api' => false,
            'yearly' => false,
            'treatAsSpecialDay' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_10_01_100000_backfill_missing_holiday_end_dates.php');
        $migration->up();

        $this->assertSame('2026-03-05', DB::table('holidays')->where('id', $id)->value('end_date'));
    }

    #[Test]
    public function admin_can_destroy_holiday(): void
    {
        $this->actingAsAdmin();
        $holiday = Holiday::query()->forceCreate([
            'name' => 'X',
            'date' => '2026-01-01',
            'end_date' => '2026-01-01',
            'yearly' => false,
            'color' => '#abcdef',
        ]);

        $response = $this->delete(route('holidays.destroy', $holiday));

        $response->assertOk();
        $this->assertDatabaseMissing('holidays', ['id' => $holiday->id]);
    }

    /**
     * DP-04: Import setzt treatAsSpecialDay nur für gesetzliche Feiertage (type "Public"),
     * Schulferien ("School") bleiben ohne Flag.
     */
    #[Test]
    public function api_import_flags_only_public_holidays_as_special_days(): void
    {
        $this->actingAsAdmin();
        $subdivision = Subdivision::create([
            'name' => 'Hessen',
            'code' => 'HE',
            'country_code' => 'DE',
        ]);

        $holiday = static fn (string $id, string $name, string $type, string $start, string $end): array => [
            'id' => $id,
            'startDate' => $start,
            'endDate' => $end,
            'type' => $type,
            'name' => [['language' => 'DE', 'text' => $name]],
            'regionalScope' => 'Regional',
            'temporalScope' => 'FullDay',
            'nationwide' => false,
            'subdivisions' => [['code' => 'DE-HE', 'shortName' => 'HE']],
        ];

        Http::fake(function ($request) use ($holiday) {
            if (str_contains($request->url(), 'SchoolHolidays')) {
                return Http::response([
                    $holiday('school-1', 'Sommerferien', 'School', '2026-07-06', '2026-08-14'),
                ]);
            }

            return Http::response([
                $holiday('public-1', 'Tag der Deutschen Einheit', 'Public', '2026-10-03', '2026-10-03'),
            ]);
        });

        $response = $this->post(route('holiday.api.call'), [
            'selectedSubdivisions' => [['id' => $subdivision->id, 'code' => 'HE']],
            'public_holidays' => true,
            'school_holidays' => true,
            'color' => '#abcdef',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('holidays', [
            'remote_identifier' => 'public-1',
            'treatAsSpecialDay' => true,
            'from_api' => true,
            'type' => Holiday::TYPE_PUBLIC,
        ]);
        $this->assertDatabaseHas('holidays', [
            'remote_identifier' => 'school-1',
            'treatAsSpecialDay' => false,
            'from_api' => true,
            'type' => Holiday::TYPE_SCHOOL,
        ]);
    }

    private function holiday(string $name = 'X', bool $special = false, string $type = Holiday::TYPE_CUSTOM): Holiday
    {
        return Holiday::query()->forceCreate([
            'name' => $name,
            'date' => '2026-01-01',
            'end_date' => '2026-01-01',
            'yearly' => false,
            'color' => '#abcdef',
            'treatAsSpecialDay' => $special,
            'type' => $type,
        ]);
    }

    /**
     * Manuell angelegte Einträge speichern den gewählten Typ; ohne explizites Häkchen gilt der
     * Typ-Default (nur gesetzliche Feiertage sind Sondertage).
     */
    #[Test]
    public function store_persists_the_type_and_defaults_the_special_day_flag_by_type(): void
    {
        $this->actingAsAdmin();

        $this->post(route('holiday.store'), [
            'name' => 'Hausfeiertag',
            'date' => '2026-03-01',
            'end_date' => '2026-03-01',
            'yearly' => false,
            'color' => '#abcdef',
            'type' => Holiday::TYPE_PUBLIC,
            'selectedSubdivisions' => [],
        ])->assertOk();

        $this->assertDatabaseHas('holidays', [
            'name' => 'Hausfeiertag',
            'type' => Holiday::TYPE_PUBLIC,
            'treatAsSpecialDay' => true,
            'from_api' => false,
        ]);

        $this->post(route('holiday.store'), [
            'name' => 'Hausferien',
            'date' => '2026-03-02',
            'end_date' => '2026-03-06',
            'yearly' => false,
            'color' => '#abcdef',
            'type' => Holiday::TYPE_SCHOOL,
            'selectedSubdivisions' => [],
        ])->assertOk();

        $this->assertDatabaseHas('holidays', [
            'name' => 'Hausferien',
            'type' => Holiday::TYPE_SCHOOL,
            'treatAsSpecialDay' => false,
        ]);

        // Unbekannter Typ -> custom
        $this->post(route('holiday.store'), [
            'name' => 'Sonstiges',
            'date' => '2026-03-07',
            'end_date' => '2026-03-07',
            'yearly' => false,
            'color' => '#abcdef',
            'type' => 'bogus',
            'selectedSubdivisions' => [],
        ])->assertSessionHasErrors('type');
    }

    #[Test]
    public function management_page_is_forbidden_without_event_settings_or_shift_planning_permission(): void
    {
        $this->actingAsUserWith([]);

        $this->get(route('holiday.management'))->assertForbidden();
    }

    #[Test]
    public function shift_planner_can_view_management_page_read_only(): void
    {
        $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $this->holiday('Neujahr', true, Holiday::TYPE_PUBLIC);

        $this->get(route('holiday.management'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Holidays/Index')
                ->where('typeFilter', null)
                // Test-DB kann weitere (geseedete) Einträge enthalten: nur den eigenen prüfen
                ->where('holidays', fn ($data) => $data->contains(
                    fn ($row) => $row['name'] === 'Neujahr' && $row['type'] === Holiday::TYPE_PUBLIC
                )));
    }

    #[Test]
    public function event_settings_permission_can_view_management_page(): void
    {
        $this->actingAsUserWith(PermissionEnum::EVENT_SETTINGS_UPDATE->value);

        $this->get(route('holiday.management'))->assertOk();
    }

    /**
     * Der Typ aus der Adresse ist nur noch die Vorauswahl des Filters: die Liste kommt vollständig,
     * Suche und Filter laufen im Browser.
     */
    #[Test]
    public function management_page_passes_the_type_filter_and_the_complete_list(): void
    {
        $this->actingAsAdmin();
        $this->holiday('Neujahr', true, Holiday::TYPE_PUBLIC);
        $this->holiday('Sommerferien', false, Holiday::TYPE_SCHOOL);

        $this->get(route('holiday.management', ['type' => Holiday::TYPE_SCHOOL]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('typeFilter', Holiday::TYPE_SCHOOL)
                ->where('holidays', fn ($data) => $data->contains(fn ($row) => $row['name'] === 'Sommerferien')
                    && $data->contains(fn ($row) => $row['name'] === 'Neujahr')));

        // Unbekannter Typ -> kein Filter
        $this->get(route('holiday.management', ['type' => 'bogus']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('typeFilter', null));
    }

    /**
     * Dienstplaner:innen dürfen NUR das Sondertag-Flag ändern – alles andere bleibt unberührt.
     */
    #[Test]
    public function shift_planner_can_toggle_only_the_special_day_flag(): void
    {
        $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $holiday = $this->holiday('Sommerferien', false, Holiday::TYPE_SCHOOL);

        $this->patchJson(route('holiday.special-day.update', $holiday), [
            'treatAsSpecialDay' => true,
            'name' => 'Umbenannt',
            'type' => Holiday::TYPE_PUBLIC,
        ])
            ->assertOk()
            ->assertJson(['id' => $holiday->id, 'treatAsSpecialDay' => true]);

        $fresh = $holiday->fresh();
        $this->assertTrue($fresh->treatAsSpecialDay);
        $this->assertSame('Sommerferien', $fresh->name);
        $this->assertSame(Holiday::TYPE_SCHOOL, $fresh->type);

        $this->patchJson(route('holiday.special-day.update', $holiday), ['treatAsSpecialDay' => false])
            ->assertOk();
        $this->assertFalse($holiday->fresh()->treatAsSpecialDay);
    }

    #[Test]
    public function special_day_endpoint_validates_the_flag(): void
    {
        $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $holiday = $this->holiday();

        $this->patchJson(route('holiday.special-day.update', $holiday), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('treatAsSpecialDay');
    }

    #[Test]
    public function special_day_endpoint_is_forbidden_without_shift_planning_permission(): void
    {
        $this->actingAsUserWith([]);
        $holiday = $this->holiday('X', false);

        $this->patchJson(route('holiday.special-day.update', $holiday), ['treatAsSpecialDay' => true])
            ->assertForbidden();

        $this->assertFalse($holiday->fresh()->treatAsSpecialDay);
    }

    #[Test]
    public function shift_planner_cannot_use_batch_update_store_update_or_delete(): void
    {
        $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $holiday = $this->holiday('X', false);

        $this->post(route('holiday.batch-update'), ['holidays' => [$holiday->id => true]])
            ->assertForbidden();
        $this->assertFalse($holiday->fresh()->treatAsSpecialDay);

        $this->post(route('holiday.store'), [
            'name' => 'Neu',
            'date' => '2026-03-01',
            'end_date' => '2026-03-01',
            'yearly' => false,
            'selectedSubdivisions' => [],
        ])->assertForbidden();

        $this->patch(route('holiday.update', $holiday), [
            'name' => 'Umbenannt',
            'date' => '2026-01-01',
            'end_date' => '2026-01-01',
            'yearly' => false,
            'selectedSubdivisions' => [],
        ])->assertForbidden();
        $this->patch(route('holidays.update', $holiday), [
            'name' => 'Umbenannt',
            'date' => '2026-01-01',
            'end_date' => '2026-01-01',
            'yearly' => false,
            'selectedSubdivisions' => [],
        ])->assertForbidden();

        $this->delete(route('holiday.delete', $holiday))->assertForbidden();
        $this->assertDatabaseHas('holidays', ['id' => $holiday->id, 'name' => 'X']);
    }

    #[Test]
    public function holidays_take_the_country_of_their_region_instead_of_a_fixed_de(): void
    {
        $this->actingAsAdmin();
        config(['app.instance_locale' => 'fr']);
        $geneva = Subdivision::create(['name' => 'Genf', 'code' => 'GE', 'country_code' => 'CH']);
        Http::fake(fn () => Http::response([[
            'id' => 'ch-1',
            'startDate' => '2026-08-01',
            'endDate' => '2026-08-01',
            'type' => 'Public',
            'name' => [['language' => 'FR', 'text' => 'Fête nationale']],
            'regionalScope' => 'National',
            'temporalScope' => 'FullDay',
            'nationwide' => true,
            'subdivisions' => [['code' => 'CH-GE', 'shortName' => 'GE']],
        ]]));

        $this->post(route('holiday.api.call'), [
            'selectedSubdivisions' => [['id' => $geneva->id, 'code' => 'GE']],
            'public_holidays' => true,
            'school_holidays' => false,
            'color' => '#abcdef',
        ])->assertOk();
        $this->post(route('holiday.store'), [
            'name' => 'Escalade',
            'date' => '2026-12-12',
            'yearly' => true,
            'color' => '#abcdef',
            'selectedSubdivisions' => [['id' => $geneva->id]],
        ])->assertOk();

        $this->assertDatabaseHas('holidays', ['remote_identifier' => 'ch-1', 'country' => 'CH']);
        $this->assertDatabaseHas('holidays', ['name' => 'Escalade', 'country' => 'CH']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'countryIsoCode=CH')
            && str_contains($request->url(), 'languageIsoCode=FR'));
    }

    #[Test]
    public function holidays_without_region_fall_back_to_the_instance_country(): void
    {
        $this->actingAsAdmin();
        config(['app.country' => 'AT']);

        $this->post(route('holiday.store'), [
            'name' => 'Hausfeiertag',
            'date' => '2026-03-01',
            'yearly' => false,
            'color' => '#abcdef',
            'selectedSubdivisions' => [],
        ])->assertOk();

        $this->assertDatabaseHas('holidays', ['name' => 'Hausfeiertag', 'country' => 'AT']);
    }
}
