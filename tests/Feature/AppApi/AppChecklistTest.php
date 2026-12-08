<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\User\Models\User;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AppChecklistTest extends TestCase
{
    private function checklistTab(): ProjectTab
    {
        $tab = ProjectTab::factory()->create(['visible_for_all' => true]);
        $component = Component::create([
            'name' => 'To-dos',
            'type' => ProjectTabComponentEnum::CHECKLIST->value,
            'data' => [],
        ]);
        ComponentInTab::create(['project_tab_id' => $tab->id, 'component_id' => $component->id, 'order' => 0]);

        return $tab;
    }

    #[Test]
    public function checklistEndpointsRequireAuthentication(): void
    {
        $checklist = Checklist::factory()->create();

        $this->getJson(route('app.v1.checklists'))->assertUnauthorized();
        $this->postJson(route('app.v1.checklists.store'), ['name' => 'Liste', 'private' => true])
            ->assertUnauthorized();
        $this->postJson(route('app.v1.checklists.tasks.store', $checklist), ['name' => 'Aufgabe'])
            ->assertUnauthorized();
    }

    #[Test]
    public function theListOffersTheChecklistsOfMyTasksPrivateOnesFirst(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $project = Project::factory()->create(['name' => 'Woyzeck']);
        $private = Checklist::factory()->create([
            'name' => 'Privat',
            'private' => true,
            'user_id' => $user->id,
            'project_id' => null,
        ]);
        $shared = Checklist::factory()->create([
            'name' => 'Premiere',
            'private' => false,
            'user_id' => $other->id,
            'project_id' => $project->id,
        ]);
        $shared->users()->attach($user->id);
        $withMyTask = Checklist::factory()->create([
            'name' => 'Abbau',
            'private' => false,
            'user_id' => $other->id,
            'project_id' => null,
        ]);
        Task::factory()->create(['checklist_id' => $withMyTask->id])->task_users()->attach($user->id);
        Checklist::factory()->create(['private' => true, 'user_id' => $other->id]);
        Checklist::factory()->create(['private' => false, 'user_id' => $other->id]);

        Passport::actingAs($user, ['app']);

        $response = $this->getJson(route('app.v1.checklists'))->assertOk();
        $this->assertSame(
            [$private->id, $withMyTask->id, $shared->id],
            array_column($response->json('checklists'), 'id'),
        );
        $response->assertJsonPath('checklists.0.private', true)
            ->assertJsonPath('checklists.0.project', null)
            ->assertJsonPath('checklists.2.project', ['id' => $project->id, 'name' => 'Woyzeck']);
    }

    #[Test]
    public function aPrivateChecklistTakesTasksThatLandOnTheToDoPage(): void
    {
        $user = User::factory()->create();
        Passport::actingAs($user, ['app']);

        $created = $this->postJson(route('app.v1.checklists.store'), ['name' => 'Diese Woche', 'private' => true])
            ->assertCreated()
            ->assertJsonPath('checklist.name', 'Diese Woche')
            ->assertJsonPath('checklist.private', true)
            ->assertJsonPath('checklist.project', null);
        $checklist = Checklist::findOrFail($created->json('checklist.id'));
        $this->assertSame($user->id, $checklist->user_id);
        $this->assertTrue($checklist->users->contains($user));

        $task = $this->postJson(route('app.v1.checklists.tasks.store', $checklist), [
            'name' => 'Steuer machen',
            'deadline' => now()->addDays(3)->toDateString(),
        ])->assertCreated()->assertJsonPath('task.name', 'Steuer machen');

        $tasks = $this->getJson(route('app.v1.tasks'))->assertOk()->json('tasks');
        $this->assertSame([$task->json('task.id')], array_column($tasks, 'id'));
        $this->assertSame('Diese Woche', $tasks[0]['checklist_name']);
    }

    #[Test]
    public function aProjectChecklistNeedsTheRightToAddToTheProject(): void
    {
        $this->checklistTab();
        $user = User::factory()->create();
        $project = Project::factory()->create();
        Passport::actingAs($user, ['app']);

        $this->postJson(route('app.v1.checklists.store'), [
            'name' => 'Technik',
            'private' => false,
            'project_id' => $project->id,
        ])->assertForbidden();

        $project->users()->attach($user->id);
        $created = $this->postJson(route('app.v1.checklists.store'), [
            'name' => 'Technik',
            'private' => false,
            'project_id' => $project->id,
        ])->assertCreated()->assertJsonPath('checklist.project.id', $project->id);

        // On a tab with to-do lists, where the project page shows it
        $tabId = Checklist::findOrFail($created->json('checklist.id'))->tab_id;
        $this->assertTrue(ComponentInTab::query()
            ->where('project_tab_id', $tabId)
            ->whereHas('component', fn ($query) => $query->where('type', ProjectTabComponentEnum::CHECKLIST->value))
            ->exists());
    }

    #[Test]
    public function tasksGoOnlyOnChecklistsTheUserMayEdit(): void
    {
        $user = User::factory()->create();
        $foreign = Checklist::factory()->create(['private' => true, 'user_id' => User::factory()->create()->id]);
        Passport::actingAs($user, ['app']);

        $this->postJson(route('app.v1.checklists.tasks.store', $foreign), ['name' => 'Fremd'])->assertForbidden();
        $this->postJson(route('app.v1.checklists.store'), ['name' => '', 'private' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    #[Test]
    public function aListMadeInAProjectTabStaysOnThatTab(): void
    {
        $this->checklistTab();
        $tab = $this->checklistTab();
        $hidden = ProjectTab::factory()->create(['visible_for_all' => false]);
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        Passport::actingAs($user, ['app']);

        $created = $this->postJson(route('app.v1.checklists.store'), [
            'name' => 'Licht',
            'private' => false,
            'project_id' => $project->id,
            'tab_id' => $tab->id,
        ])->assertCreated();
        $this->assertSame($tab->id, Checklist::findOrFail($created->json('checklist.id'))->tab_id);

        $this->postJson(route('app.v1.checklists.store'), [
            'name' => 'Versteckt',
            'private' => false,
            'project_id' => $project->id,
            'tab_id' => $hidden->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('tab_id');
    }

    #[Test]
    public function theChecklistComponentOffersNewListsToProjectWritersOnly(): void
    {
        $tab = $this->checklistTab();
        $member = User::factory()->create();
        $writer = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($member->id, ['can_write' => false]);
        $project->users()->attach($writer->id);

        Passport::actingAs($member, ['app']);
        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonPath('components.0.type', 'checklist')
            ->assertJsonPath('components.0.is_writable', false);

        Passport::actingAs($writer, ['app']);
        $this->getJson(route('app.v1.projects.tab', [$project, $tab]))
            ->assertOk()
            ->assertJsonPath('components.0.is_writable', true);
    }
}
