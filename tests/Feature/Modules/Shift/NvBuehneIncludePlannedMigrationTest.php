<?php

namespace Tests\Feature\Modules\Shift;

use Artwork\Modules\Shift\Models\ShiftRule;
use Artwork\Modules\Shift\Support\NvBuehneStageShiftRules;
use Artwork\Modules\Shift\Support\ShiftRuleSets;
use Artwork\Modules\User\Models\UserContract;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Bestandsregeln aus dem NV-Bühne-Regelsatz ohne include_planned werden an die Vorlage angeglichen,
 * damit das erneute Anwenden des Satzes keine Dublette anlegt.
 */
final class NvBuehneIncludePlannedMigrationTest extends FeatureTestCase
{
    private function runMigration(): void
    {
        $migration = require database_path(
            'migrations/2026_12_04_100000_enable_include_planned_on_nv_buehne_half_day_rules.php'
        );
        $migration->up();
    }

    /**
     * @param array<string, mixed>|null $config
     */
    private function legacyRule(string $triggerType, float $value, ?array $config): ShiftRule
    {
        return ShiftRule::create([
            'name' => 'Bestand ' . $triggerType,
            'description' => '',
            'trigger_type' => $triggerType,
            'individual_number_value' => $value,
            'config' => $config,
            'warning_color' => '#ff0000',
            'is_active' => true,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        ShiftRule::query()
            ->whereIn('trigger_type', collect(NvBuehneStageShiftRules::all())->pluck('trigger_type'))
            ->update(['deleted_at' => now()]);
    }

    #[Test]
    public function legacy_rules_without_the_key_get_include_planned(): void
    {
        $boundary = $this->legacyRule('halfDayOffConflict', 14.0, null);
        $sunday = $this->legacyRule(
            'halfDayOffOnSpecialDay',
            0.0,
            ['include_sundays' => true, 'morning_only' => true]
        );

        $this->runMigration();
        $this->runMigration();

        $this->assertSame(['include_planned' => true], $boundary->fresh()->config);
        $this->assertSame(
            ['include_sundays' => true, 'morning_only' => true, 'include_planned' => true],
            $sunday->fresh()->config
        );
    }

    #[Test]
    public function rules_with_an_explicit_choice_or_other_values_stay_untouched(): void
    {
        $explicit = $this->legacyRule('halfDayOffConflict', 14.0, ['include_planned' => false]);
        $otherBoundary = $this->legacyRule('halfDayOffConflict', 13.0, null);
        $otherSunday = $this->legacyRule(
            'halfDayOffOnSpecialDay',
            0.0,
            ['include_sundays' => false, 'morning_only' => true]
        );

        $this->runMigration();

        $this->assertSame(['include_planned' => false], $explicit->fresh()->config);
        $this->assertNull($otherBoundary->fresh()->config);
        $this->assertSame(['include_sundays' => false, 'morning_only' => true], $otherSunday->fresh()->config);
    }

    #[Test]
    public function reapplying_the_rule_set_after_the_migration_creates_no_duplicates(): void
    {
        $this->legacyRule('halfDayOffConflict', 14.0, null);
        $this->legacyRule('halfDayOffOnSpecialDay', 0.0, ['include_sundays' => true, 'morning_only' => true]);

        $this->runMigration();

        Bus::fake();
        $this->actingAsAdmin();
        $contract = UserContract::create([
            'name' => 'NV Bühne',
            'free_full_days_per_week' => 2,
            'free_half_days_per_week' => 0,
            'special_day_rule_active' => true,
            'compensation_period' => 90,
            'free_sundays_per_season' => 0,
            'days_off_first_26_weeks' => 0,
        ]);
        $this->post(route('shift-rules.defaults.store'), [
            'set' => ShiftRuleSets::NV_BUEHNE_STAGE,
            'rules' => ['halfDayOffBoundary', 'noHalfDayOffOnSundayMorning'],
            'contract_ids' => [$contract->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, ShiftRule::query()->where('trigger_type', 'halfDayOffConflict')->count());
        $this->assertSame(1, ShiftRule::query()->where('trigger_type', 'halfDayOffOnSpecialDay')->count());
    }
}
