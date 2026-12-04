<?php

namespace Tests\Unit\Modules\Shift\RuleChecks;

use Artwork\Modules\Shift\Models\CompensationDayOff;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Shift\Models\ShiftQualification;
use Artwork\Modules\Shift\Models\ShiftRule;
use Artwork\Modules\Shift\RuleChecks\HalfDayOffConflictCheck;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Vacation\Models\Vacation;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class HalfDayOffConflictCheckTest extends TestCase
{
    private HalfDayOffConflictCheck $check;
    private Carbon $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->check = new HalfDayOffConflictCheck();
        $this->date = Carbon::now()->startOfDay()->addDays(5);
    }

    private function rule(): ShiftRule
    {
        // Threshold T = 14:00 encoded as 14.0.
        return ShiftRule::factory()->create([
            'trigger_type' => 'halfDayOffConflict',
            'individual_number_value' => 14.0,
            'is_active' => true,
        ]);
    }

    private function grantHalf(User $user, string $period): void
    {
        CompensationDayOff::create([
            'user_id' => $user->id,
            'value' => 0.5,
            'half_day_period' => $period,
            'granted_date' => $this->date->toDateString(),
            'granted_at' => Carbon::now(),
            'deadline' => $this->date->copy()->addDays(30)->toDateString(),
        ]);
    }

    private function shift(User $user, string $start, string $end): void
    {
        $shift = Shift::factory()->create([
            'start_date' => $this->date->toDateString(),
            'end_date' => $this->date->toDateString(),
            'start' => $start,
            'end' => $end,
            'shift_group_id' => null,
        ]);

        $sq = ShiftQualification::factory()->create();
        $shift->users()->attach($user->id, [
            'shift_qualification_id' => $sq->id,
            'shift_count' => 1,
        ]);
    }

    #[Test]
    public function morning_off_with_shift_starting_before_threshold_is_a_violation(): void
    {
        $user = User::factory()->create();
        $this->grantHalf($user, 'morning');
        $this->shift($user, '08:00:00', '16:00:00'); // starts 08:00 < 14:00

        $violations = $this->check->check($this->rule(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(1, $violations);
    }

    #[Test]
    public function morning_off_with_shift_starting_after_threshold_is_ok(): void
    {
        $user = User::factory()->create();
        $this->grantHalf($user, 'morning');
        $this->shift($user, '15:00:00', '18:00:00'); // starts 15:00 >= 14:00

        $violations = $this->check->check($this->rule(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(0, $violations);
    }

    #[Test]
    public function afternoon_off_with_shift_ending_after_threshold_is_a_violation(): void
    {
        $user = User::factory()->create();
        $this->grantHalf($user, 'afternoon');
        $this->shift($user, '10:00:00', '17:00:00'); // ends 17:00 > 14:00

        $violations = $this->check->check($this->rule(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(1, $violations);
    }

    #[Test]
    public function afternoon_off_with_shift_ending_before_threshold_is_ok(): void
    {
        $user = User::factory()->create();
        $this->grantHalf($user, 'afternoon');
        $this->shift($user, '08:00:00', '12:00:00'); // ends 12:00 <= 14:00

        $violations = $this->check->check($this->rule(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(0, $violations);
    }

    #[Test]
    public function whole_day_off_with_any_shift_is_a_violation(): void
    {
        $user = User::factory()->create();
        $this->grantHalf($user, 'morning');
        $this->grantHalf($user, 'afternoon');
        $this->shift($user, '15:00:00', '16:00:00'); // time irrelevant for the both-halves case

        $violations = $this->check->check($this->rule(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(1, $violations);
    }

    #[Test]
    public function no_violation_when_user_has_no_shift_that_day(): void
    {
        $user = User::factory()->create();
        $this->grantHalf($user, 'morning');
        // no shift

        $violations = $this->check->check($this->rule(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(0, $violations);
    }

    #[Test]
    public function pivot_times_of_the_person_override_the_shift_times(): void
    {
        $user = User::factory()->create();
        $this->grantHalf($user, 'morning');
        // Schicht laut Plan ab 08:00 (Verstoß), die Person kommt laut Pivot aber erst 15:00 -> kein Verstoß
        $shift = Shift::factory()->create([
            'start_date' => $this->date->toDateString(),
            'end_date' => $this->date->toDateString(),
            'start' => '08:00:00',
            'end' => '18:00:00',
            'shift_group_id' => null,
        ]);
        $sq = ShiftQualification::factory()->create();
        $shift->users()->attach($user->id, [
            'shift_qualification_id' => $sq->id,
            'shift_count' => 1,
            'start_date' => $this->date->toDateString(),
            'end_date' => $this->date->toDateString(),
            'start_time' => '15:00:00',
            'end_time' => '18:00:00',
        ]);

        $violations = $this->check->check($this->rule(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(0, $violations);
    }

    #[Test]
    public function pivot_times_of_the_person_create_a_violation_the_shift_times_would_not(): void
    {
        $user = User::factory()->create();
        $this->grantHalf($user, 'afternoon');
        // Schicht laut Plan 08:00–13:00 (ok), die Person bleibt laut Pivot bis 16:00 -> Verstoß
        $shift = Shift::factory()->create([
            'start_date' => $this->date->toDateString(),
            'end_date' => $this->date->toDateString(),
            'start' => '08:00:00',
            'end' => '13:00:00',
            'shift_group_id' => null,
        ]);
        $sq = ShiftQualification::factory()->create();
        $shift->users()->attach($user->id, [
            'shift_qualification_id' => $sq->id,
            'shift_count' => 1,
            'start_date' => $this->date->toDateString(),
            'end_date' => $this->date->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
        ]);

        $violations = $this->check->check($this->rule(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(1, $violations);
        $this->assertSame('afternoon', $violations->first()->violation_data['half_day_period']);
        $this->assertStringContainsString('16:00:00', $violations->first()->violation_data['shift_end']);
    }

    private function planHalf(User $user, string $period): void
    {
        Vacation::create([
            'date' => $this->date->toDateString(),
            'full_day' => false,
            'day_part' => $period,
            'type' => 'FREE_WORK',
            'vacationer_type' => User::class,
            'vacationer_id' => $user->id,
        ]);
    }

    private function ruleIncludingPlanned(): ShiftRule
    {
        return ShiftRule::factory()->create([
            'trigger_type' => 'halfDayOffConflict',
            'individual_number_value' => 14.0,
            'config' => ['include_planned' => true],
            'is_active' => true,
        ]);
    }

    #[Test]
    public function planned_half_days_off_only_count_with_the_option(): void
    {
        $user = User::factory()->create();
        $this->planHalf($user, 'morning');
        $this->shift($user, '10:00:00', '16:00:00');

        $without = $this->check->check($this->rule(), $user, $this->date->copy(), $this->date->copy());
        $with = $this->check->check($this->ruleIncludingPlanned(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(0, $without);
        $this->assertCount(1, $with);
        $this->assertSame('morning', $with->first()->violation_data['half_day_period']);
    }

    #[Test]
    public function a_planned_afternoon_off_allows_a_shift_that_ends_at_the_threshold(): void
    {
        $user = User::factory()->create();
        $this->planHalf($user, 'afternoon');
        $this->shift($user, '08:00:00', '14:00:00');

        $violations = $this->check
            ->check($this->ruleIncludingPlanned(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(0, $violations);
    }

    #[Test]
    public function a_planned_and_a_granted_half_on_the_same_day_make_the_whole_day_off(): void
    {
        $user = User::factory()->create();
        $this->planHalf($user, 'morning');
        $this->grantHalf($user, 'afternoon');
        $this->shift($user, '14:00:00', '15:00:00');

        $violations = $this->check
            ->check($this->ruleIncludingPlanned(), $user, $this->date->copy(), $this->date->copy());

        $this->assertCount(1, $violations);
        $this->assertSame('both', $violations->first()->violation_data['half_day_period']);
    }
}
