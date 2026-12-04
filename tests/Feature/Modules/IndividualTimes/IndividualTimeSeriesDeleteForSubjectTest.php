<?php

namespace Tests\Feature\Modules\IndividualTimes;

use Artwork\Modules\IndividualTimes\Models\IndividualTime;
use Artwork\Modules\IndividualTimes\Models\IndividualTimeSeries;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Serie nur für eine Person löschen (Rückfrage "nur dieser Tag / ganze Serie" im Dienstplan und im
 * eigenen Einsatzplan): andere Personen der Serie bleiben, eigene Zeiten ohne Verwaltungsrecht erst ab heute.
 */
final class IndividualTimeSeriesDeleteForSubjectTest extends FeatureTestCase
{
    #[Test]
    public function own_series_is_deleted_from_today_on_and_keeps_past_days(): void
    {
        $user = $this->actingAsUserWith(PermissionEnum::CAN_ENTER_OWN_INDIVIDUAL_TIMES->value);
        $series = $this->series();
        $past = $this->seriesTime($series, $user, now()->subDays(3)->toDateString());
        $today = $this->seriesTime($series, $user, now()->toDateString());
        $future = $this->seriesTime($series, $user, now()->addDays(30)->toDateString());

        $this->deleteForSubject($series, $user)->assertOk()->assertJson(['deleted' => 2]);

        $this->assertModelExists($past);
        $this->assertModelMissing($today);
        $this->assertModelMissing($future);
        $this->assertModelExists($series);
    }

    #[Test]
    public function own_series_cannot_reach_into_the_past_via_from_parameter(): void
    {
        $user = $this->actingAsUserWith(PermissionEnum::CAN_ENTER_OWN_INDIVIDUAL_TIMES->value);
        $series = $this->series();
        $past = $this->seriesTime($series, $user, now()->subDays(3)->toDateString());
        $future = $this->seriesTime($series, $user, now()->addDay()->toDateString());

        $this->deleteForSubject($series, $user, now()->subWeek()->toDateString())->assertOk();

        $this->assertModelExists($past);
        $this->assertModelMissing($future);
    }

    #[Test]
    public function series_without_remaining_times_is_removed(): void
    {
        $user = $this->actingAsUserWith(PermissionEnum::CAN_ENTER_OWN_INDIVIDUAL_TIMES->value);
        $series = $this->series();
        $this->seriesTime($series, $user, now()->addDay()->toDateString());
        $this->seriesTime($series, $user, now()->addDays(8)->toDateString());

        $this->deleteForSubject($series, $user)->assertOk();

        $this->assertSame(0, $user->individualTimes()->count());
        $this->assertModelMissing($series);
    }

    #[Test]
    public function planner_deletes_whole_series_of_one_person_and_leaves_others_untouched(): void
    {
        $this->actingAsUserWith(PermissionEnum::AVAILABILITY_MANAGEMENT->value);
        $series = $this->series();
        $person = User::factory()->create();
        $other = User::factory()->create();
        $this->seriesTime($series, $person, now()->subDays(10)->toDateString());
        $this->seriesTime($series, $person, now()->addDays(10)->toDateString());
        $otherTime = $this->seriesTime($series, $other, now()->addDays(10)->toDateString());
        $single = $this->seriesTime(null, $person, now()->addDays(10)->toDateString());

        $this->deleteForSubject($series, $person)->assertOk()->assertJson(['deleted' => 2]);

        $this->assertSame([$single->id], $person->individualTimes()->pluck('id')->all());
        $this->assertModelExists($otherTime);
        $this->assertModelExists($series);
    }

    #[Test]
    public function planner_may_limit_the_deletion_to_a_start_day(): void
    {
        $this->actingAsUserWith(PermissionEnum::AVAILABILITY_MANAGEMENT->value);
        $series = $this->series();
        $person = User::factory()->create();
        $before = $this->seriesTime($series, $person, now()->addDays(2)->toDateString());
        $after = $this->seriesTime($series, $person, now()->addDays(9)->toDateString());

        $this->deleteForSubject($series, $person, now()->addDays(5)->toDateString())->assertOk();

        $this->assertModelExists($before);
        $this->assertModelMissing($after);
    }

    #[Test]
    public function own_time_permission_does_not_cover_other_people(): void
    {
        $this->actingAsUserWith(PermissionEnum::CAN_ENTER_OWN_INDIVIDUAL_TIMES->value);
        $series = $this->series();
        $other = User::factory()->create();
        $time = $this->seriesTime($series, $other, now()->addDay()->toDateString());

        $this->deleteForSubject($series, $other)->assertForbidden();

        $this->assertModelExists($time);
    }

    #[Test]
    public function without_permission_the_own_series_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $series = $this->series();
        $time = $this->seriesTime($series, $user, now()->addDay()->toDateString());

        $this->deleteForSubject($series, $user)->assertForbidden();

        $this->assertModelExists($time);
    }

    #[Test]
    public function subject_is_required(): void
    {
        $this->actingAsUserWith(PermissionEnum::AVAILABILITY_MANAGEMENT->value);
        $series = $this->series();

        $this->deleteJson(route('individual-time-series.destroy-for-subject', ['series' => $series->uuid]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subject_type', 'subject_id']);
    }

    private function deleteForSubject(IndividualTimeSeries $series, User $person, ?string $from = null): TestResponse
    {
        return $this->deleteJson(
            route('individual-time-series.destroy-for-subject', ['series' => $series->uuid]),
            array_filter(['subject_type' => 'user', 'subject_id' => $person->id, 'from' => $from])
        );
    }

    private function series(): IndividualTimeSeries
    {
        return IndividualTimeSeries::query()->create([
            'uuid' => (string) Str::uuid(),
            'title' => 'Training',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'frequency' => 'weekly',
            'interval' => 1,
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
        ]);
    }

    private function seriesTime(?IndividualTimeSeries $series, User $person, string $date): IndividualTime
    {
        return IndividualTime::query()->forceCreate([
            'timeable_type' => User::class,
            'timeable_id' => $person->id,
            'series_uuid' => $series?->uuid,
            'title' => 'Training',
            'start_time' => '08:00',
            'end_time' => '09:00',
            'start_date' => $date,
            'end_date' => $date,
            'break_minutes' => 0,
            'working_time_minutes' => 60,
            'full_day' => false,
        ]);
    }
}
