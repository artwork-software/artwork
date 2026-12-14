<?php

namespace Tests\Feature\Settings;

use App\Settings\ShiftSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Shift\Models\GlobalQualification;
use Artwork\Modules\Shift\Models\ShiftRule;
use Artwork\Modules\Shift\Models\ShiftRuleViolation;
use Artwork\Modules\Shift\Services\ShiftRuleService;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Models\UserContract;
use Artwork\Modules\User\Models\UserContractAssign;
use Artwork\Modules\User\Models\UserWorkTime;
use Artwork\Modules\User\Models\UserWorkTimePattern;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesShiftRuleFixtures;
use Tests\Feature\FeatureTestCase;

/**
 * Schicht-Einstellungen, Reiter Arbeitszeitmuster, Verträge und Schichtwarnungen: Nutzungszahlen in
 * den Seitendaten, Löschen mit dem beschriebenen Verhalten, sichtbare Validierungsfehler ohne
 * Serverfehler bei fehlenden Feldern, Regeln ein- und ausschalten.
 */
final class ShiftContractPatternRuleSettingsUxTest extends FeatureTestCase
{
    use CreatesShiftRuleFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useGranularPermissions(false);
    }

    private function useGranularPermissions(bool $enabled): void
    {
        $settings = app(ShiftSettings::class);
        $settings->granular_permissions_enabled = $enabled;
        $settings->work_time_accounting_enabled = true;
        $settings->save();
    }

    private function actingAsShiftSettingsEditor(string ...$extraPermissions): User
    {
        return $this->actingAsUserWith([PermissionEnum::SHIFT_SETTINGS_VIEW_EDIT->value, ...$extraPermissions]);
    }

    private function actingAsRulePlanner(string ...$extraPermissions): User
    {
        return $this->actingAsShiftSettingsEditor(PermissionEnum::SHIFT_PLANNER->value, ...$extraPermissions);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function contractPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Vollzeit Technik',
            'free_full_days_per_week' => 2,
            'free_half_days_per_week' => 0,
            'special_day_rule_active' => true,
            'compensation_period' => 30,
            'description' => null,
            'free_sundays_per_season' => 12,
            'days_off_first_26_weeks' => 1.5,
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function openViolation(ShiftRule $rule, array $overrides = []): ShiftRuleViolation
    {
        return ShiftRuleViolation::factory()->create(array_merge([
            'shift_rule_id' => $rule->id,
            'shift_id' => null,
            'status' => 'active',
            'is_manual' => false,
        ], $overrides));
    }

    // --- Arbeitszeitmuster -------------------------------------------------------------------

    #[Test]
    public function work_time_pattern_list_carries_the_number_of_people_using_each_pattern(): void
    {
        $used = UserWorkTimePattern::factory()->create(['name' => 'Benutzt']);
        $unused = UserWorkTimePattern::factory()->create(['name' => 'Unbenutzt']);
        $person = User::factory()->create();
        // Zwei Zeiträume derselben Person zählen als eine Person
        UserWorkTime::factory()->count(2)->create(['user_id' => $person->id, 'work_time_pattern_id' => $used->id]);
        UserWorkTime::factory()->create(['work_time_pattern_id' => $used->id]);
        $this->actingAsShiftSettingsEditor();

        $this->get(route('shift.work-time-pattern'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('workTimePatterns', function ($patterns) use ($used, $unused): bool {
                    $byId = collect($patterns)->keyBy('id');

                    return (int) $byId[$used->id]['users_count'] === 2
                        && (int) $byId[$unused->id]['users_count'] === 0;
                }));
    }

    #[Test]
    public function deleting_a_work_time_pattern_keeps_the_daily_target_hours_of_its_users(): void
    {
        $pattern = UserWorkTimePattern::factory()->create();
        $workTime = UserWorkTime::factory()->create([
            'work_time_pattern_id' => $pattern->id,
            'monday' => '07:30:00',
            'tuesday' => '06:00:00',
        ]);
        $this->actingAsShiftSettingsEditor();

        $this->delete(route('shift.work-time-pattern.destroy', $pattern))
            ->assertRedirect(route('shift.work-time-pattern'))
            ->assertSessionHas('success');

        $this->assertModelMissing($pattern);
        $workTime->refresh();
        $this->assertNull($workTime->work_time_pattern_id);
        $this->assertSame('07:30', $workTime->monday->format('H:i'));
        $this->assertSame('06:00', $workTime->tuesday->format('H:i'));
    }

    #[Test]
    public function work_time_pattern_needs_a_name_and_the_name_must_be_unique(): void
    {
        UserWorkTimePattern::factory()->create(['name' => '40h-Woche']);
        $this->actingAsShiftSettingsEditor();

        $this->postJson(route('shift.work-time-pattern.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->postJson(route('shift.work-time-pattern.store'), ['name' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->postJson(route('shift.work-time-pattern.store'), ['name' => ' 40h-Woche '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertSame(1, UserWorkTimePattern::query()->where('name', '40h-Woche')->count());
    }

    #[Test]
    public function work_time_pattern_keeps_its_own_name_on_update_but_may_not_take_another_ones(): void
    {
        $pattern = UserWorkTimePattern::factory()->create(['name' => 'Teilzeit']);
        UserWorkTimePattern::factory()->create(['name' => 'Vollzeit']);
        $this->actingAsShiftSettingsEditor();

        $this->patch(route('shift.work-time-pattern.update', $pattern), [
            'id' => $pattern->id,
            'name' => 'Teilzeit',
            'monday' => '04:00',
        ])->assertRedirect(route('shift.work-time-pattern'))->assertSessionHasNoErrors();

        $this->patchJson(route('shift.work-time-pattern.update', $pattern), [
            'id' => $pattern->id,
            'name' => 'Vollzeit',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    #[Test]
    public function emptied_weekdays_are_stored_as_zero_hours_instead_of_failing(): void
    {
        $this->actingAsShiftSettingsEditor();

        $this->post(route('shift.work-time-pattern.store'), [
            'name' => 'Nur Montag',
            'monday' => '08:00:00',
            'tuesday' => null,
            'wednesday' => '',
        ])->assertRedirect(route('shift.work-time-pattern'))->assertSessionHasNoErrors();

        $pattern = UserWorkTimePattern::query()->where('name', 'Nur Montag')->sole();
        $this->assertSame('08:00', $pattern->monday->format('H:i'));
        $this->assertSame('00:00', $pattern->tuesday->format('H:i'));
        $this->assertSame('00:00', $pattern->wednesday->format('H:i'));
    }

    #[Test]
    public function work_time_pattern_rejects_times_beyond_a_day(): void
    {
        $this->actingAsShiftSettingsEditor();

        $this->postJson(route('shift.work-time-pattern.store'), ['name' => 'Zu lang', 'monday' => '24:30'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('monday');

        $this->postJson(route('shift.work-time-pattern.store'), [
            'name' => 'Zu lang',
            'description' => str_repeat('a', 501),
        ])->assertUnprocessable()->assertJsonValidationErrors('description');
    }

    #[Test]
    public function partial_pattern_update_does_not_reset_the_other_days_of_its_users(): void
    {
        $pattern = UserWorkTimePattern::factory()->create(['monday' => '08:00:00', 'tuesday' => '08:00:00']);
        $workTime = UserWorkTime::factory()->create([
            'work_time_pattern_id' => $pattern->id,
            'monday' => '08:00:00',
            'tuesday' => '08:00:00',
        ]);
        $this->actingAsShiftSettingsEditor();

        $this->patch(route('shift.work-time-pattern.update', $pattern), [
            'id' => $pattern->id,
            'name' => $pattern->name,
            'monday' => '06:00',
        ])->assertRedirect(route('shift.work-time-pattern'));

        $workTime->refresh();
        $this->assertSame('06:00', $workTime->monday->format('H:i'));
        $this->assertSame('08:00', $workTime->tuesday->format('H:i'));
    }

    // --- Vertragsvorlagen --------------------------------------------------------------------

    #[Test]
    public function contract_list_carries_people_and_rule_counts(): void
    {
        [$person, $contract] = $this->userWithContract();
        // Zweiter Zeitraum derselben Person zählt nicht doppelt
        UserContractAssign::factory()->create(['user_id' => $person->id, 'user_contract_id' => $contract->id]);
        $this->ruleForContract($contract, 'maxWorkingHoursOnDay', 8.0);
        $unused = UserContract::factory()->create();
        $this->actingAsShiftSettingsEditor();

        $this->get(route('user-contract-settings.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('contracts', function ($contracts) use ($contract, $unused): bool {
                    $byId = collect($contracts)->keyBy('id');

                    return (int) $byId[$contract->id]['users_count'] === 1
                        && (int) $byId[$contract->id]['shift_rules_count'] === 1
                        && (int) $byId[$unused->id]['users_count'] === 0
                        && (int) $byId[$unused->id]['shift_rules_count'] === 0;
                }));
    }

    #[Test]
    public function deleting_a_contract_template_keeps_the_contracts_of_people_and_drops_rule_links(): void
    {
        [$person, $contract] = $this->userWithContract([], ['free_full_days_per_week' => 2]);
        $rule = $this->ruleForContract($contract, 'maxWorkingHoursOnDay', 8.0);
        $assign = UserContractAssign::query()->where('user_id', $person->id)->sole();
        $this->actingAsShiftSettingsEditor();

        $this->delete(route('user-contract-settings.destroy', $contract))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertModelMissing($contract);
        $assign->refresh();
        $this->assertNull($assign->user_contract_id);
        $this->assertSame(2, (int) $assign->free_full_days_per_week);
        $this->assertModelExists($rule);
        $this->assertSame(
            0,
            DB::table('shift_rule_contract_assignments')->where('contract_id', $contract->id)->count()
        );
    }

    #[Test]
    public function contract_template_name_is_required_and_unique(): void
    {
        $existing = UserContract::factory()->create(['name' => 'NV Bühne']);
        $this->actingAsShiftSettingsEditor();

        $this->postJson(route('user-contract-settings.store'), $this->contractPayload(['name' => '']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->postJson(route('user-contract-settings.store'), $this->contractPayload(['name' => 'NV Bühne ']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->patch(
            route('user-contract-settings.update', $existing),
            $this->contractPayload(['id' => $existing->id, 'name' => 'NV Bühne'])
        )->assertRedirect()->assertSessionHasNoErrors();
    }

    #[Test]
    public function contract_template_rejects_values_out_of_range(): void
    {
        $this->actingAsShiftSettingsEditor();

        $this->postJson(route('user-contract-settings.store'), $this->contractPayload([
            'free_full_days_per_week' => 8,
            'free_half_days_per_week' => -1,
            'free_sundays_per_season' => 400,
            'days_off_first_26_weeks' => 200,
            'compensation_period' => 'viele',
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'free_full_days_per_week',
            'free_half_days_per_week',
            'free_sundays_per_season',
            'days_off_first_26_weeks',
            'compensation_period',
        ]);

        $this->assertFalse(UserContract::query()->where('name', 'Vollzeit Technik')->exists());
    }

    #[Test]
    public function contract_template_with_missing_fields_answers_with_validation_errors_not_a_server_error(): void
    {
        $this->actingAsShiftSettingsEditor();

        $this->postJson(route('user-contract-settings.store'), ['name' => 'Nur Name'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['free_full_days_per_week', 'compensation_period']);

        $this->postJson(route('user-contract-settings.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    // --- Globale Qualifikationen -------------------------------------------------------------

    #[Test]
    public function qualification_name_is_required_and_unique(): void
    {
        $existing = GlobalQualification::factory()->create(['name' => 'Ersthelfer']);
        $other = GlobalQualification::factory()->create(['name' => 'Rigger']);
        $this->actingAsShiftSettingsEditor();

        $this->postJson(route('global-qualification.store'), ['name' => '', 'icon' => 'IconStar'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->postJson(route('global-qualification.store'), ['name' => ' Ersthelfer', 'icon' => 'IconStar'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->postJson(route('global-qualification.store'), ['name' => 'Ohne Symbol'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('icon');

        $this->patchJson(route('global-qualification.update', $other), [
            'id' => $other->id,
            'name' => 'Ersthelfer',
            'icon' => 'IconStar',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->patch(route('global-qualification.update', $existing), [
            'id' => $existing->id,
            'name' => 'Ersthelfer',
            'icon' => 'IconHeart',
        ])->assertOk();

        $this->assertSame('IconHeart', $existing->fresh()->icon);
        $this->assertSame(1, GlobalQualification::query()->where('name', 'Ersthelfer')->count());
    }

    // --- Regeln ein- und ausschalten ---------------------------------------------------------

    #[Test]
    public function rule_list_carries_the_violation_counts_for_the_delete_dialog(): void
    {
        $rule = ShiftRule::factory()->create();
        $this->openViolation($rule);
        $this->openViolation($rule);
        $this->openViolation($rule, ['is_manual' => true]);
        $this->openViolation($rule, ['status' => 'resolved']);
        $this->actingAsRulePlanner();

        $this->get(route('shift-rules.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rules', function ($rules) use ($rule): bool {
                    $row = collect($rules)->firstWhere('id', $rule->id);

                    return (int) $row['open_violations_count'] === 3
                        && (int) $row['deletable_violations_count'] === 2
                        && (bool) $row['is_active'] === true;
                }));
    }

    #[Test]
    public function rule_can_be_deactivated_and_activated_again(): void
    {
        $rule = ShiftRule::factory()->create(['is_active' => true]);
        $this->actingAsRulePlanner();

        $this->from(route('shift-rules.index'))
            ->patch(route('shift-rules.active.update', $rule), ['is_active' => false])
            ->assertRedirect(route('shift-rules.index'))
            ->assertSessionHas('success');
        $this->assertFalse($rule->fresh()->is_active);

        $this->from(route('shift-rules.index'))
            ->patch(route('shift-rules.active.update', $rule), ['is_active' => true])
            ->assertRedirect(route('shift-rules.index'))
            ->assertSessionHas('success');
        $this->assertTrue($rule->fresh()->is_active);
    }

    #[Test]
    public function rule_switch_needs_a_value(): void
    {
        $rule = ShiftRule::factory()->create(['is_active' => true]);
        $this->actingAsRulePlanner();

        $this->patchJson(route('shift-rules.active.update', $rule), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->patchJson(route('shift-rules.active.update', $rule), ['is_active' => 'vielleicht'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->assertTrue($rule->fresh()->is_active);
    }

    #[Test]
    public function rule_switch_is_forbidden_without_the_edit_right(): void
    {
        $rule = ShiftRule::factory()->create(['is_active' => true]);

        // Ohne Zugang zu den Schicht-Einstellungen
        $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $this->patch(route('shift-rules.active.update', $rule), ['is_active' => false])->assertForbidden();

        // Ohne Dienstplan-Recht
        $this->actingAsShiftSettingsEditor();
        $this->patch(route('shift-rules.active.update', $rule), ['is_active' => false])->assertForbidden();

        // Feinrechte: Ansehen genügt nicht
        $this->useGranularPermissions(true);
        $this->actingAsRulePlanner(PermissionEnum::SHIFT_SETTINGS_RULES_VIEW->value);
        $this->patch(route('shift-rules.active.update', $rule), ['is_active' => false])->assertForbidden();
        $this->assertTrue($rule->fresh()->is_active);

        $this->actingAsRulePlanner(PermissionEnum::SHIFT_SETTINGS_RULES_EDIT->value);
        $this->patch(route('shift-rules.active.update', $rule), ['is_active' => false])->assertRedirect();
        $this->assertFalse($rule->fresh()->is_active);
    }

    #[Test]
    public function deactivated_rule_creates_no_violation(): void
    {
        [$person, $contract] = $this->userWithContract();
        $inactive = $this->ruleForContract($contract, 'maxWorkingHoursOnDay', 8.0, ['is_active' => false]);
        $day = $this->futureWeekday(Carbon::TUESDAY);
        $this->shiftFor($person, $day, '06:00:00', '18:00:00');

        $violations = app(ShiftRuleService::class)->validateRulesForUser($person, $day->copy(), $day->copy());

        $this->assertCount(0, $violations);
        $this->assertDatabaseMissing('shift_rule_violations', ['shift_rule_id' => $inactive->id]);
    }

    #[Test]
    public function open_violations_of_a_deactivated_rule_stay_and_are_marked_in_the_list(): void
    {
        [$person, $contract] = $this->userWithContract();
        $rule = $this->ruleForContract($contract, 'maxWorkingHoursOnDay', 8.0);
        $day = $this->futureWeekday(Carbon::TUESDAY);
        $this->shiftFor($person, $day, '06:00:00', '18:00:00');
        $service = app(ShiftRuleService::class);

        $service->validateRulesForUser($person, $day->copy(), $day->copy());
        $violation = ShiftRuleViolation::query()->where('shift_rule_id', $rule->id)->sole();

        $this->actingAsRulePlanner();
        $this->patch(route('shift-rules.active.update', $rule), ['is_active' => false])->assertRedirect();

        // Ein späterer Prüflauf räumt den offenen Verstoß der ausgeschalteten Regel nicht ab
        $service->validateRulesForUser($person->fresh(), $day->copy(), $day->copy());
        $this->assertModelExists($violation);
        $this->assertSame('active', $violation->fresh()->status);
        $this->assertSame(1, ShiftRuleViolation::query()->where('shift_rule_id', $rule->id)->count());

        $this->get(route('shift-rules.pending', [
            'date_from' => $day->copy()->subDay()->toDateString(),
            'date_to' => $day->copy()->addDay()->toDateString(),
        ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('violations.data', function ($rows) use ($violation): bool {
                    $row = collect($rows)->firstWhere('id', $violation->id);

                    return $row !== null && $row['rule_inactive'] === true;
                }));
    }

    #[Test]
    public function violations_of_active_rules_are_not_marked_as_deactivated(): void
    {
        $rule = ShiftRule::factory()->create(['is_active' => true]);
        $violation = $this->openViolation($rule, ['violation_date' => Carbon::today()->toDateString()]);
        $this->actingAsRulePlanner();

        $this->get(route('shift-rules.pending'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('violations.data', function ($rows) use ($violation): bool {
                    $row = collect($rows)->firstWhere('id', $violation->id);

                    return $row !== null && $row['rule_inactive'] === false;
                }));
    }

    #[Test]
    public function contract_assignment_page_offers_deactivated_rules_too(): void
    {
        $inactive = ShiftRule::factory()->create(['is_active' => false]);
        $this->actingAsRulePlanner();

        $this->get(route('shift-rules.contracts.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rules', fn ($rules): bool => collect($rules)->contains(
                    fn ($rule): bool => $rule['id'] === $inactive->id && (bool) $rule['is_active'] === false
                )));
    }
}
