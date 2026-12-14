<?php

namespace Tests\Feature\Http\Controllers\Event;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\SeriesEvents;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event as EventFacade;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * „In geplanten Termin umwandeln“ für Serientermine: Die Reichweite (nur dieser, dieser und folgende, ganze Serie)
 * kommt aus dem Dialog; ohne Angabe wird nur der gewählte Termin umgewandelt.
 */
final class EventConvertToPlanningSeriesTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        EventFacade::fake();
    }

    /**
     * @return Collection<int, Event>
     */
    private function createSeries(): Collection
    {
        $series = SeriesEvents::query()->create(['frequency_id' => 2, 'end_date' => '2027-01-31 00:00:00']);

        return collect(['2027-01-04', '2027-01-11', '2027-01-18', '2027-01-25'])
            ->map(fn (string $day): Event => Event::factory()->create([
                'is_series' => true,
                'series_id' => $series->id,
                'is_planning' => false,
                'start_time' => $day . ' 10:00:00',
                'end_time' => $day . ' 12:00:00',
            ]));
    }

    /**
     * @param Collection<int, Event> $events
     * @return array<int, bool>
     */
    private function planningStates(Collection $events): array
    {
        return $events->map(fn (Event $event): bool => (bool) $event->fresh()->is_planning)->all();
    }

    #[Test]
    public function without_scope_only_the_chosen_series_event_is_converted(): void
    {
        $this->actingAsAdmin();
        $events = $this->createSeries();

        $this->post(route('events.convertToPlanning', $events[1]))->assertRedirect();

        $this->assertSame([false, true, false, false], $this->planningStates($events));
    }

    #[Test]
    public function scope_single_converts_only_the_chosen_series_event(): void
    {
        $this->actingAsAdmin();
        $events = $this->createSeries();

        $this->post(route('events.convertToPlanning', $events[2]), ['scope' => 'single'])->assertRedirect();

        $this->assertSame([false, false, true, false], $this->planningStates($events));
    }

    #[Test]
    public function scope_following_converts_the_event_and_all_later_ones(): void
    {
        $this->actingAsAdmin();
        $events = $this->createSeries();

        $this->post(route('events.convertToPlanning', $events[1]), ['scope' => 'following'])->assertRedirect();

        $this->assertSame([false, true, true, true], $this->planningStates($events));
    }

    #[Test]
    public function scope_all_converts_the_whole_series_but_no_other_events(): void
    {
        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_PLANNING_CALENDAR]);
        $events = $this->createSeries();
        $otherEvent = Event::factory()->create(['is_planning' => false]);

        $this->post(route('events.convertToPlanning', $events[2]), ['scope' => 'all'])->assertRedirect();

        $this->assertSame([true, true, true, true], $this->planningStates($events));
        $this->assertFalse((bool) $otherEvent->fresh()->is_planning);
    }

    #[Test]
    public function scope_is_ignored_for_events_outside_a_series(): void
    {
        $this->actingAsAdmin();
        $this->createSeries();
        $event = Event::factory()->create(['is_planning' => false, 'is_series' => false, 'series_id' => null]);

        $this->post(route('events.convertToPlanning', $event), ['scope' => 'all'])->assertRedirect();

        $this->assertTrue((bool) $event->fresh()->is_planning);
        $this->assertSame(1, Event::query()->where('is_planning', true)->count());
    }

    #[Test]
    public function an_unknown_scope_is_rejected(): void
    {
        $this->actingAsAdmin();
        $events = $this->createSeries();

        $this->postJson(route('events.convertToPlanning', $events[0]), ['scope' => 'everything'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('scope');

        $this->assertSame([false, false, false, false], $this->planningStates($events));
    }

    #[Test]
    public function users_without_planning_edit_right_cannot_convert_a_series(): void
    {
        $this->actingAsUserWith([PermissionEnum::CAN_SEE_PLANNING_CALENDAR]);
        $events = $this->createSeries();

        $this->postJson(route('events.convertToPlanning', $events[0]), ['scope' => 'all'])->assertForbidden();

        $this->assertSame([false, false, false, false], $this->planningStates($events));
    }
}
