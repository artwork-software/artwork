<?php

namespace Tests\Feature\Settings;

use App\Settings\EventSettings;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Shift\Models\PresetTimelineTime;
use Artwork\Modules\Shift\Models\ShiftPresetTimeline;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Termin-Einstellungen, Reiter „Standardwerte“ und „Timeline-Vorlagen“: Validierung, Schalter,
 * Rückmeldungen und Rechte.
 */
final class EventStandardAndTimelineSettingsUxTest extends FeatureTestCase
{
    #[Test]
    public function default_values_are_saved_together_and_report_success(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);

        $this->patch(route('event.standard.values.update'), [
            'event_time_length_minutes' => '90',
            'event_start_time' => '10:30',
            'event_all_day_default' => true,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $settings = app(GeneralSettings::class)->refresh();
        $this->assertSame(90, $settings->event_time_length_minutes);
        $this->assertSame('10:30', $settings->event_start_time);
        $this->assertTrue($settings->event_all_day_default);
    }

    #[Test]
    public function duration_accepts_the_limits_of_one_minute_and_one_day(): void
    {
        $this->actingAsAdmin();

        $this->patch(route('event.standard.values.update'), ['event_time_length_minutes' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, app(GeneralSettings::class)->refresh()->event_time_length_minutes);

        $this->patch(route('event.standard.values.update'), ['event_time_length_minutes' => 1440])
            ->assertSessionHasNoErrors();
        $this->assertSame(1440, app(GeneralSettings::class)->refresh()->event_time_length_minutes);
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function invalidDefaultValues(): array
    {
        return [
            'Dauer leer' => ['event_time_length_minutes', ''],
            'Dauer null' => ['event_time_length_minutes', null],
            'Dauer 0' => ['event_time_length_minutes', 0],
            'Dauer negativ' => ['event_time_length_minutes', -15],
            'Dauer über einem Tag' => ['event_time_length_minutes', 1441],
            'Dauer mit Komma' => ['event_time_length_minutes', '60.5'],
            'Dauer als Text' => ['event_time_length_minutes', 'eine Stunde'],
            'Dauer als Liste' => ['event_time_length_minutes', [60]],
            'Startzeit leer' => ['event_start_time', ''],
            'Startzeit ungültige Stunde' => ['event_start_time', '25:00'],
            'Startzeit ungültige Minute' => ['event_start_time', '10:75'],
            'Startzeit als Text' => ['event_start_time', 'morgens'],
            'Startzeit mit Sekunden' => ['event_start_time', '10:30:00'],
            'Ganztägig als Text' => ['event_all_day_default', 'vielleicht'],
            'Einlass als Text' => ['enable_admission', 'vielleicht'],
            'Direktbuchung als Text' => ['always_direct_booking', 'vielleicht'],
        ];
    }

    #[Test]
    #[DataProvider('invalidDefaultValues')]
    public function invalid_values_are_rejected_at_the_field_and_nothing_is_saved(string $field, mixed $value): void
    {
        $this->actingAsAdmin();
        $this->patch(route('event.standard.values.update'), [
            'event_time_length_minutes' => 45,
            'event_start_time' => '08:15',
            'event_all_day_default' => false,
        ])->assertSessionHasNoErrors();

        $payload = [
            'event_time_length_minutes' => 120,
            'event_start_time' => '11:00',
            'event_all_day_default' => true,
        ];
        $payload[$field] = $value;

        $this->patch(route('event.standard.values.update'), $payload)->assertSessionHasErrors($field);

        // Ein ungültiges Feld verhindert das Speichern der übrigen Felder
        $settings = app(GeneralSettings::class)->refresh();
        $this->assertSame(45, $settings->event_time_length_minutes);
        $this->assertSame('08:15', $settings->event_start_time);
        $this->assertFalse($settings->event_all_day_default);
    }

    #[Test]
    public function validation_errors_are_returned_as_field_errors_for_json_requests(): void
    {
        $this->actingAsAdmin();

        $this->patchJson(route('event.standard.values.update'), [
            'event_time_length_minutes' => 0,
            'event_start_time' => '99:99',
        ])->assertUnprocessable()->assertJsonValidationErrors(['event_time_length_minutes', 'event_start_time']);
    }

    #[Test]
    public function admission_switch_is_saved_on_its_own_and_leaves_the_default_values_alone(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $this->patch(route('event.standard.values.update'), [
            'event_time_length_minutes' => 75,
            'event_start_time' => '07:45',
        ])->assertSessionHasNoErrors();

        $this->patch(route('event.standard.values.update'), ['enable_admission' => true])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertTrue(app(EventSettings::class)->refresh()->enable_admission);

        $this->patch(route('event.standard.values.update'), ['enable_admission' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse(app(EventSettings::class)->refresh()->enable_admission);

        $settings = app(GeneralSettings::class)->refresh();
        $this->assertSame(75, $settings->event_time_length_minutes);
        $this->assertSame('07:45', $settings->event_start_time);
    }

    #[Test]
    public function direct_booking_switch_is_saved_on_its_own(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);

        $this->patch(route('event.standard.values.update'), ['always_direct_booking' => true])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertTrue((bool) app(EventSettings::class)->refresh()->always_direct_booking);

        $this->patch(route('event.standard.values.update'), ['always_direct_booking' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse((bool) app(EventSettings::class)->refresh()->always_direct_booking);
    }

    #[Test]
    public function standard_values_require_the_event_settings_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::SHIFT_PLANNER->value]);
        $before = app(GeneralSettings::class)->refresh()->event_time_length_minutes;

        $this->get(route('event.standard.values'))->assertForbidden();
        $this->patch(route('event.standard.values.update'), ['event_time_length_minutes' => $before + 5])
            ->assertForbidden();
        $this->patch(route('event.standard.values.update'), ['enable_admission' => true])->assertForbidden();

        $this->assertSame($before, app(GeneralSettings::class)->refresh()->event_time_length_minutes);
    }

    #[Test]
    public function timeline_preset_page_lists_presets_with_their_times(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $preset = ShiftPresetTimeline::factory()->create(['name' => 'Vorstellung']);
        PresetTimelineTime::factory()->create([
            'preset_timeline_id' => $preset->id,
            'start' => '18:00',
            'end' => '19:00',
            'description' => 'Einlass',
        ]);

        $this->get(route('shifts.timeline-presets.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Settings/TimelinePresetSettings')
                ->where('timelinePresets', function ($presets) use ($preset): bool {
                    $listed = collect($presets)->firstWhere('id', $preset->id);

                    return $listed !== null
                        && $listed['name'] === 'Vorstellung'
                        && $listed['times_count'] === 1
                        && $listed['times'][0]['start'] === '18:00'
                        && $listed['times'][0]['end'] === '19:00'
                        && $listed['times'][0]['description'] === 'Einlass';
                }));
    }

    #[Test]
    public function timeline_preset_can_be_created_with_its_times(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);

        $this->post(route('timeline-presets.store'), [
            'name' => 'Konzertabend',
            'dataset' => [
                ['start' => '16:00', 'end' => '17:30', 'description' => 'Soundcheck'],
                ['start' => '19:00', 'end' => null, 'description' => 'Einlass'],
                ['start' => null, 'end' => '23:00', 'description' => 'Abbau'],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $preset = ShiftPresetTimeline::query()->where('name', 'Konzertabend')->firstOrFail();
        $times = $preset->times()->orderBy('id')->get();
        $this->assertSame(['Soundcheck', 'Einlass', 'Abbau'], $times->pluck('description')->all());
        $this->assertSame('16:00', $times[0]->start);
        $this->assertSame('17:30', $times[0]->end);
        $this->assertNull($times[1]->end);
        $this->assertNull($times[2]->start);
    }

    #[Test]
    public function timeline_preset_needs_a_name_and_valid_times(): void
    {
        $this->actingAsAdmin();
        $validTimes = [['start' => '10:00', 'end' => '11:00', 'description' => 'Probe']];
        $presetsBefore = ShiftPresetTimeline::query()->count();
        $timesBefore = PresetTimelineTime::query()->count();

        $this->post(route('timeline-presets.store'), ['name' => '', 'dataset' => $validTimes])
            ->assertSessionHasErrors('name');
        $this->post(route('timeline-presets.store'), ['name' => '   ', 'dataset' => $validTimes])
            ->assertSessionHasErrors('name');
        $this->post(route('timeline-presets.store'), ['name' => str_repeat('x', 256), 'dataset' => $validTimes])
            ->assertSessionHasErrors('name');
        $this->post(route('timeline-presets.store'), ['name' => 'Ohne Zeiten', 'dataset' => []])
            ->assertSessionHasErrors('dataset');
        $this->post(route('timeline-presets.store'), [
            'name' => 'Kaputte Zeiten',
            'dataset' => [['start' => '25:00', 'end' => 'abends', 'description' => 'Probe']],
        ])->assertSessionHasErrors(['dataset.0.start', 'dataset.0.end']);

        $this->assertSame($presetsBefore, ShiftPresetTimeline::query()->count());
        $this->assertSame($timesBefore, PresetTimelineTime::query()->count());
    }

    #[Test]
    public function timeline_preset_can_be_edited_and_invalid_input_keeps_the_old_state(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $preset = ShiftPresetTimeline::factory()->create(['name' => 'Probe']);
        PresetTimelineTime::factory()->create([
            'preset_timeline_id' => $preset->id,
            'start' => '10:00',
            'end' => '11:00',
            'description' => 'alt',
        ]);

        $this->patch(route('timeline-presets.update', $preset), [
            'name' => 'Hauptprobe',
            'dataset' => [
                ['start' => '14:00', 'end' => '15:00', 'description' => 'Technik'],
                ['start' => '15:00', 'end' => '18:00', 'description' => 'Durchlauf'],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('Hauptprobe', $preset->refresh()->name);
        $this->assertSame(['Technik', 'Durchlauf'], $preset->times()->orderBy('id')->pluck('description')->all());

        $this->patch(route('timeline-presets.update', $preset), [
            'name' => '',
            'dataset' => [['start' => 'kaputt', 'end' => null, 'description' => 'x']],
        ])->assertSessionHasErrors(['name', 'dataset.0.start']);

        $this->assertSame('Hauptprobe', $preset->refresh()->name);
        $this->assertSame(2, $preset->times()->count());
    }

    #[Test]
    public function timeline_preset_is_duplicated_with_all_times_and_the_original_stays(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $preset = ShiftPresetTimeline::factory()->create(['name' => 'Gastspiel']);
        foreach ([['09:00', '12:00', 'Aufbau'], ['19:30', null, 'Vorstellung'], [null, '23:30', 'Abbau']] as $time) {
            PresetTimelineTime::factory()->create([
                'preset_timeline_id' => $preset->id,
                'start' => $time[0],
                'end' => $time[1],
                'description' => $time[2],
            ]);
        }
        $presetsBefore = ShiftPresetTimeline::query()->count();

        $this->post(route('timeline-preset.duplicate', $preset))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $copy = ShiftPresetTimeline::query()
            ->where('name', __(':name (copy)', ['name' => 'Gastspiel']))
            ->firstOrFail();
        $this->assertNotSame($preset->id, $copy->id);

        $copiedTimes = $copy->times()->orderBy('id')->get();
        $this->assertSame(['Aufbau', 'Vorstellung', 'Abbau'], $copiedTimes->pluck('description')->all());
        $this->assertSame(['09:00', '19:30', null], $copiedTimes->pluck('start')->all());
        $this->assertSame(['12:00', null, '23:30'], $copiedTimes->pluck('end')->all());

        $this->assertSame('Gastspiel', $preset->refresh()->name);
        $this->assertSame(3, $preset->times()->count());
        $this->assertSame($presetsBefore + 1, ShiftPresetTimeline::query()->count());
    }

    #[Test]
    public function duplicating_a_preset_with_a_very_long_name_stays_within_the_name_length(): void
    {
        $this->actingAsAdmin();
        $preset = ShiftPresetTimeline::factory()->create(['name' => str_repeat('a', 255)]);

        $this->post(route('timeline-preset.duplicate', $preset))->assertSessionHasNoErrors();

        $copy = ShiftPresetTimeline::query()->where('id', '>', $preset->id)->orderByDesc('id')->firstOrFail();
        $this->assertLessThanOrEqual(255, mb_strlen($copy->name));
        $this->assertStringEndsWith(__(':name (copy)', ['name' => '']), $copy->name);
    }

    #[Test]
    public function timeline_preset_is_deleted_with_its_times_only(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $preset = ShiftPresetTimeline::factory()->create(['name' => 'Weg damit']);
        $time = PresetTimelineTime::factory()->create(['preset_timeline_id' => $preset->id, 'start' => '10:00']);
        $otherPreset = ShiftPresetTimeline::factory()->create(['name' => 'Bleibt']);
        $otherTime = PresetTimelineTime::factory()->create([
            'preset_timeline_id' => $otherPreset->id,
            'start' => '12:00',
        ]);

        $this->delete(route('timeline-preset.destroy', $preset))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('shift_preset_timelines', ['id' => $preset->id]);
        $this->assertDatabaseMissing('preset_timeline_times', ['id' => $time->id]);
        $this->assertDatabaseHas('shift_preset_timelines', ['id' => $otherPreset->id]);
        $this->assertDatabaseHas('preset_timeline_times', ['id' => $otherTime->id]);
    }

    #[Test]
    public function a_single_time_can_be_removed_from_a_preset(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $preset = ShiftPresetTimeline::factory()->create();
        $first = PresetTimelineTime::factory()->create(['preset_timeline_id' => $preset->id, 'start' => '10:00']);
        $second = PresetTimelineTime::factory()->create(['preset_timeline_id' => $preset->id, 'start' => '11:00']);

        $this->delete(route('timeline-preset.time.destroy', $first))->assertSuccessful();

        $this->assertDatabaseMissing('preset_timeline_times', ['id' => $first->id]);
        $this->assertDatabaseHas('preset_timeline_times', ['id' => $second->id]);
    }

    #[Test]
    public function shift_planners_and_shift_settings_users_may_manage_timeline_presets_too(): void
    {
        foreach ([PermissionEnum::SHIFT_PLANNER, PermissionEnum::SHIFT_SETTINGS_VIEW_EDIT] as $permission) {
            $this->actingAsUserWith([$permission->value]);

            $this->get(route('shifts.timeline-presets.index'))->assertOk();
            $this->post(route('timeline-presets.store'), [
                'name' => 'Vorlage ' . $permission->name,
                'dataset' => [['start' => '10:00', 'end' => '11:00', 'description' => 'Probe']],
            ])->assertSessionHasNoErrors();

            $this->assertDatabaseHas('shift_preset_timelines', ['name' => 'Vorlage ' . $permission->name]);
        }
    }

    #[Test]
    public function user_without_a_matching_permission_cannot_touch_timeline_presets(): void
    {
        $this->actingAsUserWith([PermissionEnum::BUDGET_SETTINGS_UPDATE->value]);
        $preset = ShiftPresetTimeline::factory()->create(['name' => 'Geschützt']);
        $time = PresetTimelineTime::factory()->create([
            'preset_timeline_id' => $preset->id,
            'start' => '10:00',
            'end' => '11:00',
            'description' => 'bleibt',
        ]);
        $validTimes = [['start' => '12:00', 'end' => '13:00', 'description' => 'neu']];
        $presetsBefore = ShiftPresetTimeline::query()->count();

        $this->get(route('shifts.timeline-presets.index'))->assertForbidden();
        $this->post(route('timeline-presets.store'), ['name' => 'Fremd', 'dataset' => $validTimes])
            ->assertForbidden();
        $this->patch(route('timeline-presets.update', $preset), ['name' => 'Umbenannt', 'dataset' => $validTimes])
            ->assertForbidden();
        $this->post(route('timeline-preset.duplicate', $preset))->assertForbidden();
        $this->delete(route('timeline-preset.destroy', $preset))->assertForbidden();
        $this->delete(route('timeline-preset.time.destroy', $time))->assertForbidden();

        $this->assertSame($presetsBefore, ShiftPresetTimeline::query()->count());
        $this->assertSame('Geschützt', $preset->refresh()->name);
        $this->assertSame(['bleibt'], $preset->times()->pluck('description')->all());
    }

    #[Test]
    public function guests_are_sent_to_the_login(): void
    {
        $preset = ShiftPresetTimeline::factory()->create();

        $this->patch(route('event.standard.values.update'), ['event_time_length_minutes' => 30])
            ->assertRedirect(route('login'));
        $this->post(route('timeline-preset.duplicate', $preset))->assertRedirect(route('login'));
        $this->delete(route('timeline-preset.destroy', $preset))->assertRedirect(route('login'));

        $this->assertDatabaseHas('shift_preset_timelines', ['id' => $preset->id]);
    }
}
