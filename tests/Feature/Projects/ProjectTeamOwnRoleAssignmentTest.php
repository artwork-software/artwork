<?php

namespace Tests\Feature\Projects;

use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Wer nur „Schreibrechte für alle Projekte“ hat, weist sich im Projektteam selbst Projektrollen zu,
 * ändert aber weder Rechte noch die Rollen anderer Teammitglieder.
 */
final class ProjectTeamOwnRoleAssignmentTest extends FeatureTestCase
{
    private function globalWriter(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionEnum::WRITE_PROJECTS->value);
        $this->actingAs($user);

        return $user;
    }

    private function pivot(Project $project, User $member): object
    {
        return $project->users()->whereKey($member->id)->firstOrFail()->pivot;
    }

    #[Test]
    public function global_writer_assigns_a_project_role_to_themself(): void
    {
        $actor = $this->globalWriter();
        $role = ProjectRole::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($actor->id, ['can_write' => false, 'roles' => []]);

        $this->patch(route('projects.update_team', $project), [
            'assigned_user_ids' => [$actor->id => ['can_write' => false, 'roles' => [$role->id]]],
            'assigned_departments' => [],
        ])->assertRedirect();

        $this->assertSame([$role->id], $this->pivot($project, $actor)->roles);
    }

    #[Test]
    public function global_writer_cannot_change_own_write_right_or_other_members(): void
    {
        $actor = $this->globalWriter();
        $role = ProjectRole::factory()->create();
        $otherRole = ProjectRole::factory()->create();
        $member = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($actor->id, ['can_write' => false, 'roles' => []]);
        $project->users()->attach($member->id, ['can_write' => false, 'roles' => [$role->id]]);

        $this->patch(route('projects.update_team', $project), [
            'assigned_user_ids' => [
                $actor->id => ['can_write' => true, 'roles' => []],
                $member->id => ['can_write' => true, 'roles' => [$otherRole->id]],
            ],
            'assigned_departments' => [],
        ])->assertRedirect();

        $this->assertFalse((bool) $this->pivot($project, $actor)->can_write);
        $memberPivot = $this->pivot($project, $member);
        $this->assertFalse((bool) $memberPivot->can_write);
        $this->assertSame([$role->id], $memberPivot->roles);
    }

    #[Test]
    public function global_writer_can_still_add_themself_with_default_values(): void
    {
        $actor = $this->globalWriter();
        $role = ProjectRole::factory()->create();
        $project = Project::factory()->create();

        $this->patch(route('projects.update_team', $project), [
            'assigned_user_ids' => [$actor->id => ['can_write' => true, 'roles' => [$role->id]]],
            'assigned_departments' => [],
        ])->assertRedirect();

        $pivot = $this->pivot($project, $actor);
        $this->assertTrue((bool) $pivot->can_write);
        $this->assertSame([$role->id], $pivot->roles);
    }

    #[Test]
    public function project_lead_still_changes_roles_and_write_right_of_members(): void
    {
        $lead = User::factory()->create();
        $lead->givePermissionTo(PermissionEnum::WRITE_PROJECTS->value);
        $this->actingAs($lead);
        $role = ProjectRole::factory()->create();
        $member = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($lead->id, ['is_manager' => true, 'can_write' => true]);
        $project->users()->attach($member->id, ['can_write' => false, 'roles' => []]);

        $this->patch(route('projects.update_team', $project), [
            'assigned_user_ids' => [
                $lead->id => ['is_manager' => true, 'can_write' => true],
                $member->id => ['can_write' => true, 'roles' => [$role->id]],
            ],
            'assigned_departments' => [],
        ])->assertRedirect();

        $memberPivot = $this->pivot($project, $member);
        $this->assertTrue((bool) $memberPivot->can_write);
        $this->assertSame([$role->id], $memberPivot->roles);
    }
}
