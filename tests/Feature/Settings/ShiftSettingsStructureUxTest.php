<?php

namespace Tests\Feature\Settings;

use App\Settings\ShiftSettings;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\DayService\Models\DayService;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Shift\Models\ShiftGroup;
use Artwork\Modules\Shift\Models\ShiftPresetGroup;
use Artwork\Modules\Shift\Models\ShiftTimePreset;
use Artwork\Modules\Shift\Models\SingleShiftPreset;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Schicht-Einstellungen nach dem Umbau der Struktur: Unterreiter der Hauptseite, gemeinsamer Reiter
 * „Vorlagen“, Warn-Schalter der Schichtgruppen mit dem Recht seiner Seite, Nutzungszahlen in den
 * Seitendaten und sichtbare Validierungsfehler statt Serverfehlern.
 */
final class ShiftSettingsStructureUxTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->useGranularPermissions(false);
    }

    private function useGranularPermissions(bool $enabled): void
    {
        $settings = app(ShiftSettings::class);
        $settings->granular_permissions_enabled = $enabled;
        $settings->save();
    }

    private function actingAsShiftSettingsUser(string ...$areaPermissions): User
    {
        return $this->actingAsUserWith([PermissionEnum::SHIFT_SETTINGS_VIEW_EDIT->value, ...$areaPermissions]);
    }

    private function setWarning(bool $enabled): void
    {
        $settings = app(GeneralSettings::class);
        $settings->warn_multiple_assignments = $enabled;
        $settings->save();
    }

    private function warningEnabled(): bool
    {
        // refresh(): gespeicherter Stand, nicht der Stand des Objekts im Container
        return (bool) app(GeneralSettings::class)->refresh()->warn_multiple_assignments;
    }

    private function createPreset(array $attributes = []): SingleShiftPreset
    {
        return SingleShiftPreset::factory()->create(array_merge([
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'break_duration' => 30,
            'craft_id' => Craft::factory()->create()->id,
        ], $attributes));
    }

    // --- Warn-Schalter der Schichtgruppen -------------------------------------------------------

    #[Test]
    public function warnSwitchWorksWithTheEditRightOfTheShiftGroupsArea(): void
    {
        $this->useGranularPermissions(true);
        $this->setWarning(false);
        $this->actingAsShiftSettingsUser(PermissionEnum::SHIFT_SETTINGS_SHIFT_GROUPS_EDIT->value);

        $this->patch(route('shift-settings.update-warn-multiple-assignments'), [
            'warn_multiple_assignments' => true,
        ])->assertSuccessful();

        $this->assertTrue($this->warningEnabled());
    }

    #[Test]
    public function warnSwitchIsForbiddenWithOnlyTheEditRightOfTheGeneralArea(): void
    {
        $this->useGranularPermissions(true);
        $this->setWarning(false);
        $this->actingAsShiftSettingsUser(PermissionEnum::SHIFT_SETTINGS_GENERAL_EDIT->value);

        $this->patch(route('shift-settings.update-warn-multiple-assignments'), [
            'warn_multiple_assignments' => true,
        ])->assertForbidden();

        $this->assertFalse($this->warningEnabled());
    }

    #[Test]
    public function warnSwitchIsForbiddenWithOnlyTheViewRightOfTheShiftGroupsArea(): void
    {
        $this->useGranularPermissions(true);
        $this->setWarning(false);
        $this->actingAsShiftSettingsUser(PermissionEnum::SHIFT_SETTINGS_SHIFT_GROUPS_VIEW->value);

        $this->get(route('shift-groups.index'))->assertOk();
        $this->patch(route('shift-settings.update-warn-multiple-assignments'), [
            'warn_multiple_assignments' => true,
        ])->assertForbidden();

        $this->assertFalse($this->warningEnabled());
    }

    #[Test]
    public function warnSwitchWorksInSimpleModeWithTheMasterPermission(): void
    {
        $this->setWarning(true);
        $this->actingAsShiftSettingsUser();

        $this->patch(route('shift-settings.update-warn-multiple-assignments'), [
            'warn_multiple_assignments' => false,
        ])->assertSuccessful();

        $this->assertFalse($this->warningEnabled());
    }

    #[Test]
    public function warnSwitchIsForbiddenWithoutTheMasterPermission(): void
    {
        $this->setWarning(false);
        $this->actingAsUserWith([]);

        $this->patch(route('shift-settings.update-warn-multiple-assignments'), [
            'warn_multiple_assignments' => true,
        ])->assertForbidden();

        $this->assertFalse($this->warningEnabled());
    }

    #[Test]
    public function warnSwitchWithoutAValueSwitchesOffInsteadOfFailing(): void
    {
        $this->setWarning(true);
        $this->actingAsAdmin();

        $this->patch(route('shift-settings.update-warn-multiple-assignments'), [])->assertSuccessful();

        $this->assertFalse($this->warningEnabled());
    }

    // --- Seiten und ihre Daten ------------------------------------------------------------------

    #[Test]
    public function shiftSettingsPageNoLongerDeliversEventTypesOrTimePresets(): void
    {
        $this->actingAsAdmin();
        $craft = Craft::factory()->create();
        Shift::factory()->count(2)->create(['craft_id' => $craft->id]);

        $this->get(route('shift.settings'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/ShiftSettings')
                ->missing('eventTypes')
                ->missing('shiftTimePresets')
                ->has('shiftQualifications')
                ->has('globalQualifications')
                ->has('nightTimes')
                ->where(
                    'crafts',
                    fn ($crafts): bool => (int) collect($crafts)->firstWhere('id', $craft->id)['shifts_count'] === 2
                ));
    }

    #[Test]
    public function shiftSettingsPageStaysReachableWithEverySubTabInTheAddress(): void
    {
        $this->actingAsAdmin();

        foreach (['general', 'crafts', 'qualifications', 'planning', 'release', 'unbekannt'] as $tab) {
            $this->get(route('shift.settings', ['tab' => $tab]))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component('Settings/ShiftSettings'));
        }
    }

    #[Test]
    public function shiftGroupsPageDeliversTheNumberOfShiftsPerGroup(): void
    {
        $this->actingAsAdmin();
        $used = ShiftGroup::factory()->create();
        $unused = ShiftGroup::factory()->create();
        Shift::factory()->count(3)->create(['shift_group_id' => $used->id]);

        $this->get(route('shift-groups.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/ShiftGroups/Index')
                ->where('shiftGroups', function ($groups) use ($used, $unused): bool {
                    $groups = collect($groups)->keyBy('id');

                    return (int) $groups[$used->id]['shifts_count'] === 3
                        && (int) $groups[$unused->id]['shifts_count'] === 0;
                }));
    }

    #[Test]
    public function dayServicePageDeliversTheNumberOfAssignmentsPerDayService(): void
    {
        $this->actingAsAdmin();
        $used = DayService::factory()->create();
        $unused = DayService::factory()->create();
        $user = User::factory()->create();
        foreach (['2026-12-01', '2026-12-02'] as $date) {
            DB::table('day_serviceables')->insert([
                'day_service_id' => $used->id,
                'date' => $date,
                'day_serviceable_type' => $user->getMorphClass(),
                'day_serviceable_id' => $user->id,
            ]);
        }

        $this->get(route('day-service.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/DayServiceIndex')
                ->where('assignmentCounts', function ($counts) use ($used, $unused): bool {
                    $counts = collect($counts);

                    return (int) $counts[$used->id] === 2 && ! $counts->has($unused->id);
                }));
    }

    #[Test]
    public function templatesPageDeliversTimePresetsAndGroupUsagePerTemplate(): void
    {
        $this->actingAsAdmin();
        $grouped = $this->createPreset(['name' => 'Frühdienst']);
        $single = $this->createPreset(['name' => 'Spätdienst']);
        $timePreset = ShiftTimePreset::factory()->create(['name' => 'Vormittag']);
        ShiftPresetGroup::query()->create(['name' => 'Vorstellung'])->presets()->attach($grouped->id);
        ShiftPresetGroup::query()->create(['name' => 'Probe'])->presets()->attach($grouped->id);

        foreach ([[], ['tab' => 'time-presets']] as $query) {
            $this->get(route('single-shift-presets.index', $query))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('Shift/SingleShiftPresetOverview')
                    ->where('presets', fn ($presets): bool => collect($presets)->pluck('id')
                        ->intersect([$grouped->id, $single->id])->count() === 2)
                    ->where(
                        'shiftTimePresets',
                        fn ($presets): bool => collect($presets)->pluck('id')->contains($timePreset->id)
                    )
                    ->where('presetGroupCounts', function ($counts) use ($grouped, $single): bool {
                        $counts = collect($counts);

                        return (int) $counts[$grouped->id] === 2 && ! $counts->has($single->id);
                    }));
        }
    }

    #[Test]
    public function templateGroupsPageStaysReachableOnItsOwnRoute(): void
    {
        $this->actingAsAdmin();
        $preset = $this->createPreset();
        $group = ShiftPresetGroup::query()->create(['name' => 'Vorstellung']);
        $group->presets()->attach($preset->id);

        $this->get(route('shift-preset-groups.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/ShiftPresetGroups')
                ->where('groups', fn ($groups): bool => (int) collect($groups)
                    ->firstWhere('id', $group->id)['presets_count'] === 1)
                ->where('presets', fn ($presets): bool => collect($presets)->pluck('id')->contains($preset->id)));
    }

    #[Test]
    public function templatePagesFollowTheRightOfTheTemplatesArea(): void
    {
        $this->useGranularPermissions(true);
        $this->actingAsShiftSettingsUser(PermissionEnum::SHIFT_SETTINGS_SHIFT_TEMPLATES_VIEW->value);

        $this->get(route('single-shift-presets.index'))->assertOk();
        $this->get(route('shift-preset-groups.index'))->assertOk();
        $this->post(route('shift-preset-groups.store'), ['name' => 'Neu'])->assertForbidden();

        $this->actingAsShiftSettingsUser(PermissionEnum::SHIFT_SETTINGS_GENERAL_VIEW->value);

        $this->get(route('single-shift-presets.index'))->assertForbidden();
        $this->get(route('shift-preset-groups.index'))->assertForbidden();
    }

    #[Test]
    public function timePresetsKeepTheEditRightOfTheGeneralArea(): void
    {
        $this->useGranularPermissions(true);
        $payload = ['name' => 'Vormittag', 'start_time' => '08:00', 'end_time' => '12:00', 'break_time' => 0];

        $this->actingAsShiftSettingsUser(PermissionEnum::SHIFT_SETTINGS_SHIFT_TEMPLATES_EDIT->value);
        $this->post(route('shift-time-preset.store'), $payload)->assertForbidden();
        $this->assertDatabaseMissing('shift_time_presets', ['name' => 'Vormittag']);

        $this->actingAsShiftSettingsUser(PermissionEnum::SHIFT_SETTINGS_GENERAL_EDIT->value);
        $this->post(route('shift-time-preset.store'), $payload)->assertSuccessful();
        $this->assertDatabaseHas('shift_time_presets', ['name' => 'Vormittag', 'break_time' => 0]);
    }

    // --- Validierung: sichtbare Fehler statt Serverfehler ---------------------------------------

    #[Test]
    public function craftReorderRejectsMissingAndInvalidLists(): void
    {
        $this->actingAsAdmin();
        $first = Craft::factory()->create(['position' => 1]);
        $second = Craft::factory()->create(['position' => 2]);

        $this->post(route('craft.reorder'), [])->assertSessionHasErrors(['crafts']);
        $this->post(route('craft.reorder'), ['crafts' => 'kein Feld'])->assertSessionHasErrors(['crafts']);
        $this->post(route('craft.reorder'), ['crafts' => [['position' => 1]]])
            ->assertSessionHasErrors(['crafts.0.id']);
        $this->post(route('craft.reorder'), ['crafts' => [['id' => 999999, 'position' => 1]]])
            ->assertSessionHasErrors(['crafts.0.id']);
        $this->post(route('craft.reorder'), ['crafts' => [['id' => $first->id]]])
            ->assertSessionHasErrors(['crafts.0.position']);
        $this->post(route('craft.reorder'), ['crafts' => [
            ['id' => $first->id, 'position' => 1],
            ['id' => $first->id, 'position' => 2],
        ]])->assertSessionHasErrors(['crafts.0.id']);

        $this->assertSame(1, $first->fresh()->position);
        $this->assertSame(2, $second->fresh()->position);
    }

    #[Test]
    public function craftReorderStoresTheNewOrder(): void
    {
        $this->actingAsAdmin();
        $first = Craft::factory()->create(['position' => 1]);
        $second = Craft::factory()->create(['position' => 2]);

        $this->post(route('craft.reorder'), ['crafts' => [
            ['id' => $second->id, 'position' => 1],
            ['id' => $first->id, 'position' => 2],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(2, $first->fresh()->position);
        $this->assertSame(1, $second->fresh()->position);
    }

    #[Test]
    public function shiftGroupRoutesReportMissingAndInvalidFields(): void
    {
        $this->actingAsAdmin();
        $group = ShiftGroup::factory()->create(['name' => 'Bestand', 'color' => '#112233']);
        $countBefore = ShiftGroup::query()->count();

        $this->post(route('shift-groups.store'), [])->assertSessionHasErrors(['name', 'color']);
        $this->post(route('shift-groups.store'), ['name' => 'Neu', 'color' => 'rot'])
            ->assertSessionHasErrors(['color']);
        $this->post(route('shift-groups.store'), ['name' => str_repeat('a', 256), 'color' => '#112233'])
            ->assertSessionHasErrors(['name']);
        $this->assertSame($countBefore, ShiftGroup::query()->count());

        $this->patch(route('shift-groups.update', $group), ['id' => $group->id, 'name' => '', 'color' => ''])
            ->assertSessionHasErrors(['name', 'color']);
        $this->assertSame('Bestand', $group->fresh()->name);
    }

    #[Test]
    public function dayServiceRoutesReportMissingAndInvalidFields(): void
    {
        $this->actingAsAdmin();
        $dayService = DayService::factory()->create(['name' => 'Bestand']);
        $countBefore = DayService::query()->count();

        $this->post(route('day-service.store'), [])->assertSessionHasErrors(['name', 'icon', 'hex_color']);
        $this->post(route('day-service.store'), [
            'name' => str_repeat('a', 256),
            'icon' => 'IconSpeakerphone',
            'hex_color' => '#000000',
        ])->assertSessionHasErrors(['name']);
        $this->post(route('day-service.store'), [
            'name' => ['kein', 'Text'],
            'icon' => 'IconSpeakerphone',
            'hex_color' => '#000000',
        ])->assertSessionHasErrors(['name']);
        $this->assertSame($countBefore, DayService::query()->count());

        $this->patch(route('day-service.update', $dayService), ['name' => '', 'icon' => '', 'hex_color' => ''])
            ->assertSessionHasErrors(['name', 'icon', 'hex_color']);
        $this->assertSame('Bestand', $dayService->fresh()->name);
    }

    #[Test]
    public function timePresetRoutesReportMissingAndInvalidFields(): void
    {
        $this->actingAsAdmin();
        $preset = ShiftTimePreset::factory()->create(['name' => 'Bestand']);
        $countBefore = ShiftTimePreset::query()->count();
        $valid = ['name' => 'Neu', 'start_time' => '08:00', 'end_time' => '16:00', 'break_time' => 30];

        $this->post(route('shift-time-preset.store'), [])
            ->assertSessionHasErrors(['name', 'start_time', 'end_time', 'break_time']);
        $this->post(route('shift-time-preset.store'), [...$valid, 'start_time' => 'morgens'])
            ->assertSessionHasErrors(['start_time']);
        $this->post(route('shift-time-preset.store'), [...$valid, 'end_time' => '25:00'])
            ->assertSessionHasErrors(['end_time']);
        $this->post(route('shift-time-preset.store'), [...$valid, 'break_time' => -5])
            ->assertSessionHasErrors(['break_time']);
        $this->assertSame($countBefore, ShiftTimePreset::query()->count());

        $this->patch(route('shift-time-preset.update', $preset), [...$valid, 'id' => $preset->id, 'name' => ''])
            ->assertSessionHasErrors(['name']);
        $this->assertSame('Bestand', $preset->fresh()->name);
    }

    #[Test]
    public function timePresetRoutesAcceptTimesWithSeconds(): void
    {
        $this->actingAsAdmin();

        $this->post(route('shift-time-preset.store'), [
            'name' => 'Mit Sekunden',
            'start_time' => '08:00:00',
            'end_time' => '16:30:00',
            'break_time' => 30,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shift_time_presets', ['name' => 'Mit Sekunden']);
    }

    #[Test]
    public function templateGroupRoutesReportMissingAndInvalidFields(): void
    {
        $this->actingAsAdmin();
        $group = ShiftPresetGroup::query()->create(['name' => 'Bestand']);
        $countBefore = ShiftPresetGroup::query()->count();

        $this->post(route('shift-preset-groups.store'), [])->assertSessionHasErrors(['name']);
        $this->post(route('shift-preset-groups.store'), ['name' => 'Neu', 'preset_ids' => [999999]])
            ->assertSessionHasErrors(['preset_ids.0']);
        $this->assertSame($countBefore, ShiftPresetGroup::query()->count());

        $this->patch(route('shift-preset-groups.update', $group), ['name' => ''])
            ->assertSessionHasErrors(['name']);
        $this->assertSame('Bestand', $group->fresh()->name);
    }

    #[Test]
    public function deletingATemplateGroupKeepsItsTemplates(): void
    {
        $this->actingAsAdmin();
        $preset = $this->createPreset();
        $group = ShiftPresetGroup::query()->create(['name' => 'Vorstellung']);
        $group->presets()->attach($preset->id);

        $this->delete(route('shift-preset-groups.destroy', $group))->assertRedirect();

        $this->assertDatabaseMissing('shift_preset_groups', ['id' => $group->id]);
        $this->assertDatabaseHas('single_shift_presets', ['id' => $preset->id]);
    }
}
