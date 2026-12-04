<?php

namespace Tests\Feature\Modules\Event;

use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\SeriesEvents;
use Artwork\Modules\Event\Services\SeriesEventsService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Die Rechteprüfung je Serientermin (EventPolicy::update/delete) darf nicht je Termin nachladen:
 * Bei einer langen Serie und einer Person ohne Admin-Rolle wären das sonst Tausende Abfragen.
 */
final class SeriesPolicyPreloadTest extends FeatureTestCase
{
    private function seriesWith(int $count, Project $project, Room $room): Event
    {
        $series = SeriesEvents::create(['frequency_id' => 1, 'end_date' => '2027-12-31']);
        $start = Carbon::parse('2027-01-04 10:00:00');

        $first = null;
        for ($index = 0; $index < $count; $index++) {
            $event = Event::factory()->create([
                'project_id' => $project->id,
                'room_id' => $room->id,
                'series_id' => $series->id,
                'is_series' => true,
                'is_planning' => false,
                'start_time' => $start->copy()->addDays($index),
                'end_time' => $start->copy()->addDays($index)->addHours(2),
            ]);
            $first ??= $event;
        }

        return $first;
    }

    private function queriesForSeriesPayload(int $count, User $user): int
    {
        $project = Project::factory()->create();
        $project->departments()->attach(Department::factory()->create()->id);
        $room = Room::factory()->create();
        $first = $this->seriesWith($count, $project, $room);

        $this->actingAs($user);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $payload = app(SeriesEventsService::class)->getSeriesPayload($first->fresh());
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount($count, $payload['occurrences']);
        $this->assertFalse(collect($payload['occurrences'])->contains('canEdit', true));

        return $queries;
    }

    #[Test]
    public function series_payload_checks_edit_rights_without_queries_per_occurrence(): void
    {
        $user = User::factory()->create();

        $few = $this->queriesForSeriesPayload(3, $user);
        $many = $this->queriesForSeriesPayload(30, $user);

        $this->assertLessThanOrEqual(
            $few + 2,
            $many,
            "Abfragen wachsen mit der Seriengröße: 3 Termine = {$few}, 30 Termine = {$many}"
        );
    }
}
