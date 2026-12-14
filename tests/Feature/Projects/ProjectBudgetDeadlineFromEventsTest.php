<?php

namespace Tests\Feature\Projects;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Repositories\EventRepository;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Project\Models\Project;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Termintyp-Option „Standardmäßig als Stichtag verwenden“: Der früheste feste Termin eines
 * markierten Typs gibt den Stichtag des Projekts vor und zieht ihn bei jeder Terminänderung nach.
 */
final class ProjectBudgetDeadlineFromEventsTest extends FeatureTestCase
{
    private function deadlineType(): EventType
    {
        return EventType::factory()->create(['use_as_budget_deadline' => true]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function event(Project $project, EventType $type, string $start, array $attributes = []): Event
    {
        return Event::factory()->create(array_merge([
            'project_id' => $project->id,
            'event_type_id' => $type->id,
            'start_time' => $start . ' 19:30:00',
            'end_time' => $start . ' 21:00:00',
        ], $attributes));
    }

    private function deadline(Project $project): ?string
    {
        return Project::query()->whereKey($project->id)->value('budget_deadline');
    }

    #[Test]
    public function creating_an_event_of_a_deadline_type_sets_the_budget_deadline(): void
    {
        $project = Project::factory()->create(['budget_deadline' => null]);

        $this->event($project, $this->deadlineType(), '2027-03-12');

        $this->assertSame('2027-03-12', $this->deadline($project));
    }

    #[Test]
    public function the_earliest_event_of_all_deadline_types_wins(): void
    {
        $project = Project::factory()->create(['budget_deadline' => null]);
        $type = $this->deadlineType();

        $this->event($project, $type, '2027-03-12');
        $this->event($project, $this->deadlineType(), '2027-03-05');
        $this->event($project, $type, '2027-04-01');

        $this->assertSame('2027-03-05', $this->deadline($project));
    }

    #[Test]
    public function events_of_other_types_and_planned_events_are_ignored(): void
    {
        $project = Project::factory()->create(['budget_deadline' => '2027-01-01']);

        $this->event($project, EventType::factory()->create(), '2027-03-12');
        $this->event($project, $this->deadlineType(), '2027-02-01', ['is_planning' => true]);

        $this->assertSame('2027-01-01', $this->deadline($project));
    }

    #[Test]
    public function moving_the_event_moves_the_budget_deadline(): void
    {
        $project = Project::factory()->create();
        $event = $this->event($project, $this->deadlineType(), '2027-03-12');

        $event->update(['start_time' => '2027-03-20 19:30:00', 'end_time' => '2027-03-20 21:00:00']);

        $this->assertSame('2027-03-20', $this->deadline($project));
    }

    #[Test]
    public function changing_type_or_project_of_an_event_updates_the_affected_projects(): void
    {
        $type = $this->deadlineType();
        $project = Project::factory()->create(['budget_deadline' => null]);
        $otherProject = Project::factory()->create(['budget_deadline' => null]);
        $event = $this->event($project, EventType::factory()->create(), '2027-03-12');

        $event->update(['event_type_id' => $type->id]);
        $this->assertSame('2027-03-12', $this->deadline($project));

        $this->event($project, $type, '2027-05-01');
        $event->update(['project_id' => $otherProject->id]);

        $this->assertSame('2027-05-01', $this->deadline($project));
        $this->assertSame('2027-03-12', $this->deadline($otherProject));
    }

    #[Test]
    public function deleting_the_earliest_event_falls_back_to_the_next_and_keeps_the_last_value(): void
    {
        $type = $this->deadlineType();
        $project = Project::factory()->create();
        $first = $this->event($project, $type, '2027-03-05');
        $second = $this->event($project, $type, '2027-03-12');

        $first->delete();
        $this->assertSame('2027-03-12', $this->deadline($project));

        // Mit dem letzten Stichtag-Termin bleibt der zuletzt eingetragene Stichtag stehen
        $second->delete();
        $this->assertSame('2027-03-12', $this->deadline($project));

        $first->restore();
        $this->assertSame('2027-03-05', $this->deadline($project));
    }

    #[Test]
    public function mass_deletion_through_the_repository_updates_the_budget_deadline(): void
    {
        $type = $this->deadlineType();
        $project = Project::factory()->create();
        $first = $this->event($project, $type, '2027-03-05');
        $this->event($project, $type, '2027-03-12');

        app(EventRepository::class)->deleteEvents(collect([$first->id]));

        $this->assertSame('2027-03-12', $this->deadline($project));
    }

    #[Test]
    public function marking_an_event_type_as_deadline_type_updates_existing_projects(): void
    {
        $this->actingAsAdmin();
        $type = EventType::factory()->create();
        $project = Project::factory()->create(['budget_deadline' => '2027-01-01']);
        $untouched = Project::factory()->create(['budget_deadline' => '2027-01-01']);
        $this->event($project, $type, '2027-03-12');
        $this->event($project, $type, '2027-03-05');

        $this->patch(route('event_types.update', $type), [
            'name' => $type->name,
            'abbreviation' => 'V1',
            'use_as_budget_deadline' => true,
            'highlight_color' => true,
            'users' => [],
        ])->assertRedirect();

        $type->refresh();
        $this->assertTrue($type->use_as_budget_deadline);
        $this->assertTrue($type->highlight_color);
        $this->assertSame('2027-03-05', $this->deadline($project));
        $this->assertSame('2027-01-01', $this->deadline($untouched));
    }

    #[Test]
    public function the_budget_deadline_cannot_be_changed_by_hand_while_an_event_determines_it(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();
        $this->event($project, $this->deadlineType(), '2027-03-12');

        $this->getJson(route('projects.show.basic', $project))
            ->assertOk()
            ->assertJson(['budget_deadline' => '2027-03-12', 'budget_deadline_locked' => true]);

        $this->patch(route('projects.update', $project), [
            'name' => $project->name,
            'budget_deadline' => '2028-01-01',
        ]);

        $this->assertSame('2027-03-12', $this->deadline($project));
    }

    #[Test]
    public function without_a_deadline_event_the_budget_deadline_stays_editable(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create(['budget_deadline' => '2027-01-01']);

        $this->getJson(route('projects.show.basic', $project))
            ->assertOk()
            ->assertJson(['budget_deadline_locked' => false]);

        $this->patch(route('projects.update', $project), [
            'name' => $project->name,
            'budget_deadline' => '2028-01-01',
        ]);

        $this->assertSame('2028-01-01', $this->deadline($project));
    }

    #[Test]
    public function marked_event_types_are_shared_for_the_calendar_colours(): void
    {
        $this->actingAsAdmin();
        $marked = EventType::factory()->create(['highlight_color' => true]);
        EventType::factory()->create();

        $this->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('highlighted_event_type_ids', [$marked->id]));
    }
}
