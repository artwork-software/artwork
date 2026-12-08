<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\User\Models\User;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AppDashboardTest extends TestCase
{
    use CreatesUserShifts;

    #[Test]
    public function dashboardRequiresAuthentication(): void
    {
        $this->getJson(route('app.v1.dashboard'))->assertUnauthorized();
    }

    #[Test]
    public function dashboardReturnsEmptyBlocksForAUserWithoutData(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $this->getJson(route('app.v1.dashboard'))
            ->assertOk()
            ->assertJsonPath('date', now()->toDateString())
            ->assertJsonPath('today.date', now()->toDateString())
            ->assertJsonPath('today.shifts', [])
            ->assertJsonPath('events_today', [])
            ->assertJsonPath('tasks', [])
            ->assertJsonPath('unread_notifications', 0)
            ->assertJsonPath('open_tasks', 0);
    }

    #[Test]
    public function dashboardReturnsTodaysShiftEventAndOpenTasks(): void
    {
        $user = $this->actingAsApiUserWith(PermissionEnum::CAN_VIEW_OWN_ROSTER->value);

        $shift = $this->createShiftForUser($user, now());

        // An event today in a project the user works in.
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $projectEvent = Event::factory()->create([
            'project_id' => $project->id,
            'start_time' => now()->setTime(10, 0),
            'end_time' => now()->setTime(12, 0),
        ]);

        // An open task on the user's checklist; done tasks stay hidden.
        $checklist = Checklist::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);
        $task = Task::factory()->create(['checklist_id' => $checklist->id, 'done' => false]);
        Task::factory()->create(['checklist_id' => $checklist->id, 'done' => true]);

        Passport::actingAs($user, ['app']);

        $response = $this->getJson(route('app.v1.dashboard'))->assertOk();

        $this->assertSame($shift->id, $response->json('today.shifts.0.id'));
        $this->assertSame($projectEvent->id, $response->json('events_today.0.id'));
        $this->assertSame($project->name, $response->json('events_today.0.project.name'));
        $this->assertSame([$task->id], array_column($response->json('tasks'), 'id'));
        // The app opens the task's project from the dashboard
        $this->assertSame($project->id, $response->json('tasks.0.project_id'));
    }

    #[Test]
    public function tasksOnAPersonalChecklistCanBeTickedFromTheDashboard(): void
    {
        $user = $this->actingAsApiUserWith();
        $own = Checklist::factory()->create(['user_id' => $user->id, 'project_id' => null]);
        $task = Task::factory()->create(['checklist_id' => $own->id, 'done' => false]);
        $foreign = Task::factory()->create([
            'checklist_id' => Checklist::factory()->create([
                'user_id' => User::factory()->create()->id,
                'project_id' => null,
            ])->id,
            'done' => false,
        ]);

        $this->getJson(route('app.v1.dashboard'))->assertJsonPath('tasks.0.project_id', null);

        $this->patchJson(route('app.v1.tasks.toggle-done', $task))
            ->assertOk()
            ->assertJsonPath('task.done', true);
        $this->assertTrue($task->fresh()->done);
        $this->getJson(route('app.v1.dashboard'))->assertJsonPath('tasks', []);

        // Someone else's personal checklist stays closed, like in the web
        $this->patchJson(route('app.v1.tasks.toggle-done', $foreign))->assertForbidden();
        $this->assertFalse($foreign->fresh()->done);
    }

    #[Test]
    public function toDoPageListsAllOpenTasksAndTheDashboardCountsThem(): void
    {
        $user = $this->actingAsApiUserWith();
        $own = Checklist::factory()->create(['user_id' => $user->id, 'project_id' => null]);
        $tasks = Task::factory()->count(6)->create(['checklist_id' => $own->id, 'done' => false, 'deadline' => null]);
        $urgent = Task::factory()->create(['checklist_id' => $own->id, 'done' => false, 'deadline' => now()->addDay()]);
        Task::factory()->create(['checklist_id' => $own->id, 'done' => true]);
        // Assigned on someone else's list counts too, like on the web dashboard
        $assigned = Task::factory()->create([
            'checklist_id' => Checklist::factory()->create(['user_id' => User::factory()->create()->id])->id,
            'done' => false,
            'deadline' => null,
        ]);
        $assigned->task_users()->attach($user->id);

        $this->getJson(route('app.v1.dashboard'))
            ->assertOk()
            ->assertJsonCount(5, 'tasks')
            ->assertJsonPath('open_tasks', 8);
        $ids = array_column($this->getJson(route('app.v1.tasks'))->assertOk()->json('tasks'), 'id');
        $this->assertCount(8, $ids);
        $this->assertSame($urgent->id, $ids[0]);
        $this->assertEqualsCanonicalizing([...$tasks->modelKeys(), $assigned->id], array_slice($ids, 1));

        // Ticking and un-ticking from the page goes through the same toggle
        $this->patchJson(route('app.v1.tasks.toggle-done', $urgent))->assertOk()->assertJsonPath('task.done', true);
        $this->getJson(route('app.v1.tasks'))->assertJsonCount(7, 'tasks');
        $this->patchJson(route('app.v1.tasks.toggle-done', $urgent))->assertOk()->assertJsonPath('task.done', false);
        $this->assertNull($urgent->fresh()->user_id);
        $this->getJson(route('app.v1.tasks'))->assertJsonCount(8, 'tasks');
    }

    #[Test]
    public function dashboardShowsPlanningEventsOnlyWithThePlanningCalendarRight(): void
    {
        // Sicherheits-Audit 18.11.2026, N5
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $fixed = Event::factory()->create([
            'project_id' => $project->id,
            'start_time' => now()->setTime(10, 0),
            'end_time' => now()->setTime(12, 0),
        ]);
        $planning = Event::factory()->create([
            'project_id' => $project->id,
            'is_planning' => true,
            'start_time' => now()->setTime(14, 0),
            'end_time' => now()->setTime(16, 0),
        ]);

        Passport::actingAs($user, ['app']);
        $this->assertSame(
            [$fixed->id],
            array_column($this->getJson(route('app.v1.dashboard'))->assertOk()->json('events_today'), 'id')
        );

        $user->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate(PermissionEnum::CAN_SEE_PLANNING_CALENDAR->value, 'web')
        );
        Passport::actingAs($user->fresh(), ['app']);
        $this->assertEqualsCanonicalizing(
            [$fixed->id, $planning->id],
            array_column($this->getJson(route('app.v1.dashboard'))->assertOk()->json('events_today'), 'id')
        );
    }

    #[Test]
    public function dashboardShowsTodaysShiftsOnlyWithTheShiftPlanRights(): void
    {
        $user = User::factory()->create();
        $this->createShiftForUser($user, now());
        Passport::actingAs($user, ['app']);

        // Ohne "Eigenen Einsatzplan sehen" bleibt der Tagesblock leer (gleiche Form)
        $this->getJson(route('app.v1.dashboard'))
            ->assertOk()
            ->assertJsonPath('today.date', now()->toDateString())
            ->assertJsonPath('today.shifts', [])
            ->assertJsonPath('timeline', [])
            ->assertJsonPath('next_shift', null);

        $rosterUser = $this->actingAsApiUserWith(PermissionEnum::CAN_VIEW_OWN_ROSTER->value);
        $this->createShiftForUser($rosterUser, now());
        $modules = app(ModuleSettings::class);
        $modules->shift_plan = false;
        $modules->save();
        Passport::actingAs($rosterUser, ['app']);

        $this->getJson(route('app.v1.dashboard'))->assertOk()->assertJsonPath('today.shifts', []);
    }

    #[Test]
    public function dashboardRejectsPassportTokensWithoutTheAppScope(): void
    {
        Passport::actingAs(User::factory()->create());

        $this->getJson(route('app.v1.dashboard'))->assertForbidden();
    }

    #[Test]
    public function appTokenCannotAccessTheMachineApi(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);

        $this->getJson(route('api.v1.inventory.index'))->assertForbidden();
    }
}
