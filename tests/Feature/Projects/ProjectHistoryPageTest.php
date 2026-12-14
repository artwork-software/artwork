<?php

namespace Tests\Feature\Projects;

use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectHistoryService;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\FeatureTestCase;

/**
 * Verlaufsfenster: Reiter, Bündelung dichter Folgen derselben Person und Nachladen älterer Einträge.
 */
final class ProjectHistoryPageTest extends FeatureTestCase
{
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->create();
    }

    private function entry(User $user, string $type, string $key, Carbon $at): Activity
    {
        /** @var Activity $activity */
        $activity = activity()->performedOn($this->project)->causedBy($user)->withProperties([[
            'type' => $type,
            'translationKey' => $key,
            'translationKeyPlaceholderValues' => ['x'],
        ]])->log($key);
        Activity::query()->whereKey($activity->id)->update(['created_at' => $at]);

        return $activity;
    }

    #[Test]
    public function entries_of_one_person_in_quick_succession_form_one_group(): void
    {
        $admin = $this->actingAsAdmin();
        $other = User::factory()->create();
        $start = Carbon::parse('2026-12-10 10:00:00');
        // chronologisch: Admin (Vortag) | Admin 10:00, 10:04, 10:12 | Lücke | Admin 10:40 | andere Person | Admin
        $this->entry($admin, 'budget', 'Vortag', $start->copy()->subDay()->setTime(23, 58));
        $this->entry($admin, 'budget', 'A1', $start);
        $this->entry($admin, 'budget', 'A2', $start->copy()->addMinutes(4));
        $this->entry($admin, 'budget', 'A3', $start->copy()->addMinutes(12));
        $this->entry($admin, 'budget', 'Nach der Pause', $start->copy()->addMinutes(40));
        $this->entry($other, 'budget', 'B1', $start->copy()->addMinutes(41));
        $this->entry($admin, 'budget', 'A4', $start->copy()->addMinutes(42));
        $this->entry($admin, 'project', 'Projekt', $start->copy()->addMinutes(43));

        $response = $this->getJson(route('projects.history', ['project' => $this->project->id, 'tab' => 'budget']))
            ->assertOk()
            ->assertJsonPath('tab', 'budget')
            ->assertJsonPath('can_see_budget', true)
            ->assertJsonPath('counts', ['project' => 1, 'budget' => 7])
            ->assertJsonPath('next_before', null);

        $groups = collect($response->json('groups'))
            ->map(fn (array $group): array => [$group['changer']['id'], array_column($group['entries'], 'key')])
            ->all();
        $this->assertSame([
            [$admin->id, ['A4']],
            [$other->id, ['B1']],
            [$admin->id, ['Nach der Pause']],
            [$admin->id, ['A3', 'A2', 'A1']],
            [$admin->id, ['Vortag']],
        ], $groups);
        $this->assertSame(['x'], $response->json('groups.0.entries.0.values'));
    }

    #[Test]
    public function the_project_tab_is_the_default_and_shows_no_budget_entries(): void
    {
        $admin = $this->actingAsAdmin();
        $this->entry($admin, 'budget', 'Budget', now()->subMinutes(5));
        $this->entry($admin, 'project', 'Projekt', now()->subMinutes(4));
        $this->entry($admin, 'public_changes', 'Öffentlich', now()->subMinutes(3));

        $response = $this->getJson(route('projects.history', $this->project))->assertOk()->assertJsonPath('tab', 'project');

        $this->assertSame(['Öffentlich', 'Projekt'], array_column($response->json('groups.0.entries'), 'key'));
    }

    #[Test]
    public function older_entries_are_loaded_page_by_page(): void
    {
        $admin = $this->actingAsAdmin();
        $total = ProjectHistoryService::PAGE_SIZE + 2;
        $first = null;
        foreach (range(1, $total) as $index) {
            $activity = $this->entry($admin, 'project', 'Eintrag ' . $index, now()->subDays(2)->addSeconds($index));
            $first ??= $activity;
        }

        $firstPage = $this->getJson(route('projects.history', $this->project))->assertOk();
        $nextBefore = $firstPage->json('next_before');
        $this->assertNotNull($nextBefore);
        $this->assertSame(ProjectHistoryService::PAGE_SIZE, count($firstPage->json('groups.0.entries')));

        $secondPage = $this->getJson(route('projects.history', ['project' => $this->project->id, 'before' => $nextBefore]))
            ->assertOk()
            ->assertJsonPath('next_before', null);
        $this->assertSame(['Eintrag 2', 'Eintrag 1'], array_column($secondPage->json('groups.0.entries'), 'key'));
        $this->assertSame($first->id, $secondPage->json('groups.0.entries.1.id'));
    }

    #[Test]
    public function an_unknown_tab_is_rejected(): void
    {
        $this->actingAsAdmin();

        $this->getJson(route('projects.history', ['project' => $this->project->id, 'tab' => 'geheim']))
            ->assertUnprocessable();
    }

    #[Test]
    public function the_history_of_a_project_in_the_trash_can_still_be_opened(): void
    {
        // Papierkorb > Projekte öffnet dasselbe Verlaufsfenster
        $admin = $this->actingAsAdmin();
        $this->entry($admin, 'project', 'Vor dem Löschen', now()->subHour());
        $this->project->delete();

        $response = $this->getJson(route('projects.history', $this->project->id))->assertOk();

        $this->assertContains('Vor dem Löschen', collect($response->json('groups'))->flatMap(
            fn (array $group): array => array_column($group['entries'], 'key')
        )->all());
    }
}
