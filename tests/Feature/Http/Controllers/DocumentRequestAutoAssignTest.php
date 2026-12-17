<?php

namespace Tests\Feature\Http\Controllers;

use Artwork\Modules\DocumentRequest\Models\DocumentRequest;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectCreateSettings;
use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\User\Models\User;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Automatische Zuweisung von Dokumentenanfragen über eine Projektrolle und der Projekt-Stichtag in der
 * Tabelle „Nicht zugewiesen“.
 */
final class DocumentRequestAutoAssignTest extends FeatureTestCase
{
    private function useRole(?ProjectRole $role): void
    {
        $settings = app(ProjectCreateSettings::class);
        $settings->document_request_auto_assign_role_id = $role?->id;
        $settings->save();
    }

    /**
     * @param array<int, int> $roleIds
     */
    private function addToTeam(Project $project, User $user, array $roleIds): void
    {
        $project->users()->attach($user->id, ['roles' => json_encode($roleIds)]);
    }

    private function storeRequestFor(Project $project, ?int $requestedId = null): DocumentRequest
    {
        $this->post(route('document-requests.store'), array_filter([
            'project_id' => $project->id,
            'requested_id' => $requestedId,
            'contract_partner' => 'Auto-Zuweisung',
        ]))->assertSessionHasNoErrors();

        return DocumentRequest::query()->latest('id')->firstOrFail();
    }

    #[Test]
    public function the_only_holder_of_the_role_receives_the_request(): void
    {
        $this->actingAsAdmin();
        $role = ProjectRole::create(['name' => 'Vertragsmanagement']);
        $otherRole = ProjectRole::create(['name' => 'Technik']);
        $project = Project::factory()->create();
        $holder = User::factory()->create();
        $this->addToTeam($project, $holder, [$role->id, $otherRole->id]);
        $this->addToTeam($project, User::factory()->create(), [$otherRole->id]);
        $this->useRole($role);

        $this->assertSame($holder->id, $this->storeRequestFor($project)->requested_id);
    }

    #[Test]
    public function nobody_is_assigned_with_several_or_no_holders_or_without_setting(): void
    {
        $this->actingAsAdmin();
        $role = ProjectRole::create(['name' => 'Vertragsmanagement']);
        $project = Project::factory()->create();
        $first = User::factory()->create();
        $this->addToTeam($project, $first, [$role->id]);

        // Einstellung leer
        $this->useRole(null);
        $this->assertNull($this->storeRequestFor($project)->requested_id);

        // Zwei Personen mit der Rolle
        $this->useRole($role);
        $this->addToTeam($project, User::factory()->create(), [$role->id]);
        $this->assertNull($this->storeRequestFor($project)->requested_id);

        // Niemand mit der Rolle
        $this->assertNull($this->storeRequestFor(Project::factory()->create())->requested_id);
    }

    #[Test]
    public function an_explicit_choice_wins_over_the_role(): void
    {
        $this->actingAsAdmin();
        $role = ProjectRole::create(['name' => 'Vertragsmanagement']);
        $project = Project::factory()->create();
        $this->addToTeam($project, User::factory()->create(), [$role->id]);
        $chosen = User::factory()->create();
        $this->useRole($role);

        $this->assertSame($chosen->id, $this->storeRequestFor($project, $chosen->id)->requested_id);
    }

    #[Test]
    public function a_deliberately_removed_suggestion_leaves_the_request_unassigned(): void
    {
        $this->actingAsAdmin();
        $role = ProjectRole::create(['name' => 'Verwaltung']);
        $project = Project::factory()->create();
        $this->addToTeam($project, User::factory()->create(), [$role->id]);
        $this->useRole($role);

        $this->post(route('document-requests.store'), [
            'project_id' => $project->id,
            'contract_partner' => 'Ohne Zuweisung',
            'skip_auto_assign' => true,
        ])->assertSessionHasNoErrors();

        $this->assertNull(DocumentRequest::query()->latest('id')->firstOrFail()->requested_id);
    }

    #[Test]
    public function the_create_window_receives_the_role_holder_as_default_assignee(): void
    {
        $this->actingAsAdmin();
        $role = ProjectRole::create(['name' => 'Verwaltung']);
        $project = Project::factory()->create();
        $holder = User::factory()->create(['first_name' => 'Vera', 'last_name' => 'Waltung']);
        $this->addToTeam($project, $holder, [$role->id]);

        // ohne Einstellung kein Vorschlag
        $this->useRole(null);
        $this->getJson(route('projects.show.basic', $project))
            ->assertOk()
            ->assertJsonPath('document_request_default_assignee', null);

        $this->useRole($role);
        $this->getJson(route('projects.show.basic', $project))
            ->assertOk()
            ->assertJsonPath('document_request_default_assignee.id', $holder->id)
            ->assertJsonPath('document_request_default_assignee.first_name', 'Vera')
            ->assertJsonPath('document_request_default_assignee.last_name', 'Waltung')
            ->assertJsonPath('document_request_default_assignee.role_name', 'Verwaltung');

        // zweite Person mit der Rolle: kein eindeutiger Vorschlag mehr
        $this->addToTeam($project, User::factory()->create(), [$role->id]);
        $this->getJson(route('projects.show.basic', $project))
            ->assertOk()
            ->assertJsonPath('document_request_default_assignee', null);
    }

    #[Test]
    public function a_deactivated_role_holder_is_not_suggested(): void
    {
        $this->actingAsAdmin();
        $role = ProjectRole::create(['name' => 'Verwaltung']);
        $project = Project::factory()->create();
        $holder = User::factory()->create();
        $holder->forceFill(['deactivated_at' => now()])->save();
        $this->addToTeam($project, $holder, [$role->id]);
        $this->useRole($role);

        $this->getJson(route('projects.show.basic', $project))
            ->assertOk()
            ->assertJsonPath('document_request_default_assignee', null);
        $this->assertNull($this->storeRequestFor($project)->requested_id);
    }

    #[Test]
    public function the_role_is_chosen_in_the_project_role_settings_and_cleared_with_the_role(): void
    {
        $this->actingAsUserWith(PermissionEnum::PROJECT_SETTINGS_UPDATE->value);
        $role = ProjectRole::create(['name' => 'Vertragsmanagement']);

        $this->patch(route('project-roles.document-request-auto-assign'), ['project_role_id' => $role->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($role->id, app(ProjectCreateSettings::class)->refresh()->document_request_auto_assign_role_id);

        $this->get(route('project-roles.index'))->assertInertia(
            fn (AssertableInertia $page) => $page->where('documentRequestAutoAssignRoleId', $role->id)
        );

        $this->patch(route('project-roles.document-request-auto-assign'), ['project_role_id' => 999999])
            ->assertSessionHasErrors('project_role_id');

        $this->delete(route('project-roles.destroy', $role));
        $this->assertNull(app(ProjectCreateSettings::class)->refresh()->document_request_auto_assign_role_id);
    }

    #[Test]
    public function the_role_setting_requires_the_project_settings_permission(): void
    {
        $this->actingAs(User::factory()->create());

        $this->patch(route('project-roles.document-request-auto-assign'), ['project_role_id' => null])
            ->assertForbidden();
    }

    #[Test]
    public function unassigned_requests_carry_the_project_deadline_and_the_heading_flag(): void
    {
        $admin = $this->actingAsAdmin();
        $project = Project::factory()->create(['budget_deadline' => '2027-03-05']);
        DocumentRequest::create([
            'requester_id' => $admin->id,
            'project_id' => $project->id,
            'status' => DocumentRequest::STATUS_OPEN,
            'deadline_date' => '2027-01-01',
        ]);

        $this->get(route('document-requests.index'))->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('unassignedRequests.0.project.budget_deadline', '2027-03-05')
                ->where('budgetDeadlineFollowsEvents', false)
        );

        EventType::factory()->create(['use_as_budget_deadline' => true]);

        $this->get(route('document-requests.index'))->assertInertia(
            fn (AssertableInertia $page) => $page->where('budgetDeadlineFollowsEvents', true)
        );
    }
}
