<?php

namespace Tests\Feature\Authorization;

use Artwork\Core\Mail\MailService;
use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Department\Policies\DepartmentPolicy;
use Artwork\Modules\Invitation\Models\Invitation;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Permission\Models\Permission;
use Artwork\Modules\Permission\Services\PermissionCatalogPresenter;
use Artwork\Modules\Permission\Services\PermissionChangeLogService;
use Artwork\Modules\Permission\Services\TeamPermissionResolver;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\Enum\ProjectTabComponentPermissionEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\FeatureTestCase;

/**
 * Berechtigungs-Gruppen: ein Team trägt Rechte, seine Mitglieder erben sie zusätzlich zu ihren eigenen.
 */
final class TeamPermissionsTest extends FeatureTestCase
{
    /**
     * @param list<PermissionEnum> $permissions
     */
    private function team(string $name, array $permissions = [], ?User ...$members): Department
    {
        $team = Department::factory()->create(['name' => $name]);
        foreach ($permissions as $permission) {
            $team->permissions()->attach(Permission::findOrCreate($permission->value, 'web')->getKey());
        }
        foreach ($members as $member) {
            $team->users()->attach($member->getKey());
        }
        app(TeamPermissionResolver::class)->flush();

        return $team;
    }

    #[Test]
    public function membersInheritThePermissionsOfTheirTeam(): void
    {
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $this->team('Technik', [PermissionEnum::VIEW_SHIFT_PLAN], $member);

        $this->assertTrue($member->can(PermissionEnum::VIEW_SHIFT_PLAN->value));
        $this->assertTrue($member->hasPermissionTo(PermissionEnum::VIEW_SHIFT_PLAN->value));
        $this->assertFalse($member->hasDirectPermission(PermissionEnum::VIEW_SHIFT_PLAN->value));
        $this->assertFalse($outsider->can(PermissionEnum::VIEW_SHIFT_PLAN->value));
        $this->assertFalse($member->can(PermissionEnum::SHIFT_PLANNER->value));
    }

    #[Test]
    public function permissionsOfSeveralTeamsAndIndividualOnesAddUp(): void
    {
        $member = User::factory()->create();
        $this->team('Technik', [PermissionEnum::VIEW_SHIFT_PLAN], $member);
        $this->team('Dispo', [PermissionEnum::EVENT_REQUEST], $member);
        Permission::findOrCreate(PermissionEnum::TEAM_UPDATE->value, 'web');
        $member->givePermissionTo(PermissionEnum::TEAM_UPDATE->value);

        $names = $member->getAllPermissions()->pluck('name')->all();

        $this->assertContains(PermissionEnum::VIEW_SHIFT_PLAN->value, $names);
        $this->assertContains(PermissionEnum::EVENT_REQUEST->value, $names);
        $this->assertContains(PermissionEnum::TEAM_UPDATE->value, $names);
        $this->assertSame(count($names), count(array_unique($names)));
    }

    #[Test]
    public function individualPermissionsWorkWithoutAnyTeam(): void
    {
        $user = $this->actingAsUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);

        $this->assertSame(0, $user->departments()->count());
        $this->assertTrue($user->can(PermissionEnum::VIEW_SHIFT_PLAN->value));
    }

    #[Test]
    public function inheritedPermissionOpensTheProtectedPageAndReachesTheFrontend(): void
    {
        $member = User::factory()->create();
        $this->team('Teamleitung', [PermissionEnum::TEAM_UPDATE], $member);

        $this->actingAs($member)
            ->get(route('departments'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('permissionsArray', fn ($permissions) => collect($permissions)
                    ->contains(PermissionEnum::TEAM_UPDATE->value)));
    }

    #[Test]
    public function leavingTheTeamRemovesTheInheritedPermissionsImmediately(): void
    {
        $admin = $this->actingAsAdmin();
        $member = User::factory()->create();
        $other = User::factory()->create();
        $team = $this->team('Teamleitung', [PermissionEnum::TEAM_UPDATE], $member, $other);

        $this->actingAs($member)->get(route('departments'))->assertOk();

        $this->actingAs($admin)->patch(route('departments.edit', $team), [
            'name' => $team->name,
            'svg_name' => $team->svg_name,
            'users' => [['id' => $other->id]],
        ])->assertRedirect();

        $this->assertFalse($member->fresh()->can(PermissionEnum::TEAM_UPDATE->value));
        $this->actingAs($member)->get(route('departments'))->assertForbidden();
        $this->assertTrue($other->fresh()->can(PermissionEnum::TEAM_UPDATE->value));
    }

    #[Test]
    public function findingPeopleByPermissionIncludesTeamMembers(): void
    {
        $viaTeam = User::factory()->create();
        $direct = User::factory()->create();
        $none = User::factory()->create();
        $this->team('Planung', [PermissionEnum::SHIFT_PLANNER], $viaTeam);
        $direct->givePermissionTo(PermissionEnum::SHIFT_PLANNER->value);

        $with = User::permission(PermissionEnum::SHIFT_PLANNER->value)->pluck('id')->all();
        $without = User::withoutPermission(PermissionEnum::SHIFT_PLANNER->value)->pluck('id')->all();

        $this->assertContains($viaTeam->id, $with);
        $this->assertContains($direct->id, $with);
        $this->assertNotContains($none->id, $with);
        $this->assertContains($none->id, $without);
        $this->assertNotContains($viaTeam->id, $without);
    }

    #[Test]
    public function adminSetsTeamPermissionsAndTheChangeIsLogged(): void
    {
        $admin = $this->actingAsAdmin();
        $member = User::factory()->create();
        $team = $this->team('Projekte', [PermissionEnum::VIEW_SHIFT_PLAN], $member);

        $this->patch(route('departments.permissions.update', $team), [
            'permissions' => [PermissionEnum::WRITE_PROJECTS->value, 'gibt es nicht'],
        ])->assertRedirect();

        $names = $team->permissions()->pluck('name')->all();
        // Stufen: Schreibrechte schließen Leserechte ein
        $this->assertContains(PermissionEnum::WRITE_PROJECTS->value, $names);
        $this->assertContains(PermissionEnum::PROJECT_VIEW->value, $names);
        $this->assertNotContains(PermissionEnum::VIEW_SHIFT_PLAN->value, $names);
        $this->assertTrue($member->fresh()->can(PermissionEnum::WRITE_PROJECTS->value));
        $this->assertFalse($member->fresh()->can(PermissionEnum::VIEW_SHIFT_PLAN->value));

        $entry = Activity::query()
            ->where('log_name', PermissionChangeLogService::LOG_NAME)
            ->where('subject_type', $team->getMorphClass())
            ->where('subject_id', $team->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($entry);
        $this->assertSame($admin->id, $entry->causer_id);
        $this->assertEqualsCanonicalizing(
            [PermissionEnum::WRITE_PROJECTS->value, PermissionEnum::PROJECT_VIEW->value],
            $entry->properties['added']
        );
        $this->assertSame([PermissionEnum::VIEW_SHIFT_PLAN->value], $entry->properties['removed']);

        $history = app(PermissionChangeLogService::class)->historyFor($team);
        $this->assertCount(1, $history);
        $this->assertSame($admin->id, $history[0]['causer']['id']);
    }

    #[Test]
    public function unchangedTeamPermissionsAreNotLogged(): void
    {
        $this->actingAsAdmin();
        $team = $this->team('Projekte', [PermissionEnum::VIEW_SHIFT_PLAN]);

        $this->patch(route('departments.permissions.update', $team), [
            'permissions' => [PermissionEnum::VIEW_SHIFT_PLAN->value],
        ])->assertRedirect();

        $this->assertSame(0, Activity::query()
            ->where('log_name', PermissionChangeLogService::LOG_NAME)
            ->where('subject_type', $team->getMorphClass())
            ->count());
    }

    #[Test]
    public function onlyAdminsMaySetTeamPermissions(): void
    {
        $this->actingAsUserWith(PermissionEnum::TEAM_UPDATE->value);
        $team = $this->team('Projekte');

        $this->patch(route('departments.permissions.update', $team), [
            'permissions' => [PermissionEnum::WRITE_PROJECTS->value],
        ])->assertForbidden();

        $this->assertSame(0, $team->permissions()->count());
    }

    #[Test]
    public function teamPageShowsPermissionsAccessOverviewAndHistoryToAdmins(): void
    {
        $this->actingAsAdmin();
        $team = $this->team('Technik', [PermissionEnum::VIEW_SHIFT_PLAN]);
        $component = Component::query()->create([
            'name' => 'Technik-Notizen',
            'type' => 'TextField',
            'data' => [],
            'permission_type' => ProjectTabComponentPermissionEnum::PERMISSION_TYPE_SOME_SEE_SOME_EDIT->value,
        ]);
        $component->departments()->attach($team->id, ['can_write' => true]);

        $this->get(route('departments.show', $team))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('team_permissions', [PermissionEnum::VIEW_SHIFT_PLAN->value])
                ->where('can_edit_team_permissions', true)
                ->where('team_access.components.0.name', 'Technik-Notizen')
                ->where('team_access.components.0.access', 'edit')
                ->has('catalog.modules')
                ->has('permission_history'));
    }

    #[Test]
    public function teamManagersSeeTheTeamPermissionsButCannotEditThem(): void
    {
        $this->actingAsUserWith(PermissionEnum::TEAM_UPDATE->value);
        $team = $this->team('Technik', [PermissionEnum::VIEW_SHIFT_PLAN]);

        $this->get(route('departments.show', $team))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('team_permissions', [PermissionEnum::VIEW_SHIFT_PLAN->value])
                ->where('can_edit_team_permissions', false)
                ->where('permission_history', []));
    }

    #[Test]
    public function removalImpactListsOnlyWhatThePersonHasNowhereElse(): void
    {
        $this->actingAsUserWith(PermissionEnum::TEAM_UPDATE->value);
        $member = User::factory()->create();
        Permission::findOrCreate(PermissionEnum::EVENT_REQUEST->value, 'web');
        $member->givePermissionTo(PermissionEnum::EVENT_REQUEST->value);
        $team = $this->team(
            'Technik',
            [PermissionEnum::VIEW_SHIFT_PLAN, PermissionEnum::EVENT_REQUEST, PermissionEnum::SHIFT_PLANNER],
            $member
        );
        $this->team('Dispo', [PermissionEnum::SHIFT_PLANNER], $member);
        $onlyViaTeam = Component::query()->create([
            'name' => 'Technik-Notizen',
            'type' => 'TextField',
            'data' => [],
            'permission_type' => ProjectTabComponentPermissionEnum::PERMISSION_TYPE_SOME_SEE_SOME_EDIT->value,
        ]);
        $onlyViaTeam->departments()->attach($team->id, ['can_write' => false]);
        $alsoDirect = Component::query()->create([
            'name' => 'Ablaufplan',
            'type' => 'TextField',
            'data' => [],
            'permission_type' => ProjectTabComponentPermissionEnum::PERMISSION_TYPE_SOME_SEE_SOME_EDIT->value,
        ]);
        $alsoDirect->departments()->attach($team->id, ['can_write' => true]);
        $alsoDirect->users()->attach($member->id, ['can_write' => true]);

        $this->getJson(route('departments.members.removal-impact', [$team, $member]))
            ->assertOk()
            ->assertExactJson([
                'permissions' => [PermissionEnum::VIEW_SHIFT_PLAN->value],
                'components' => [['id' => $onlyViaTeam->id, 'name' => 'Technik-Notizen', 'access' => 'view']],
                'project_tabs' => [],
                'rooms' => [],
            ]);
    }

    #[Test]
    public function removalImpactListsProjectTabsThePersonOnlyHasThroughTheTeam(): void
    {
        $this->actingAsUserWith(PermissionEnum::TEAM_UPDATE->value);
        $member = User::factory()->create();
        $team = $this->team('Technik', [], $member);
        $otherTeam = $this->team('Dispo', [], $member);

        $editOnlyViaTeam = ProjectTab::query()->create(['name' => 'Technik', 'order' => 90]);
        $editOnlyViaTeam->editingDepartments()->attach($team->id);
        $editAlsoDirect = ProjectTab::query()->create(['name' => 'Ablauf', 'order' => 91]);
        $editAlsoDirect->editingDepartments()->attach($team->id);
        $editAlsoDirect->editingUsers()->attach($member->id);
        $editAlsoOtherTeam = ProjectTab::query()->create(['name' => 'Dispo', 'order' => 92]);
        $editAlsoOtherTeam->editingDepartments()->attach([$team->id, $otherTeam->id]);
        $seenOnlyViaTeam = ProjectTab::query()->create(
            ['name' => 'Intern', 'order' => 93, 'visible_for_all' => false]
        );
        $seenOnlyViaTeam->visibleDepartments()->attach($team->id);
        $seenAlsoDirect = ProjectTab::query()->create(
            ['name' => 'Leitung', 'order' => 94, 'visible_for_all' => false]
        );
        $seenAlsoDirect->visibleDepartments()->attach($team->id);
        $seenAlsoDirect->visibleUsers()->attach($member->id);

        $this->getJson(route('departments.members.removal-impact', [$team, $member]))
            ->assertOk()
            ->assertJsonPath('project_tabs', [
                ['id' => $seenOnlyViaTeam->id, 'name' => 'Intern', 'access' => 'view'],
                ['id' => $editOnlyViaTeam->id, 'name' => 'Technik', 'access' => 'edit'],
            ]);
    }

    #[Test]
    public function removalImpactNeedsTheRightToManageTeams(): void
    {
        $this->actingAsUserWith([]);
        $member = User::factory()->create();
        $team = $this->team('Technik', [PermissionEnum::VIEW_SHIFT_PLAN], $member);

        $this->getJson(route('departments.members.removal-impact', [$team, $member]))->assertForbidden();
    }

    #[Test]
    public function usageCountOfAPermissionIncludesTeamMembersOnce(): void
    {
        $both = User::factory()->create();
        $viaTeam = User::factory()->create();
        $before = app(PermissionCatalogPresenter::class)->usageCounts()[PermissionEnum::SHIFT_PLANNER->value] ?? 0;
        Permission::findOrCreate(PermissionEnum::SHIFT_PLANNER->value, 'web');
        $both->givePermissionTo(PermissionEnum::SHIFT_PLANNER->value);
        $this->team('Planung', [PermissionEnum::SHIFT_PLANNER], $both, $viaTeam);
        $this->team('Dispo', [PermissionEnum::SHIFT_PLANNER], $viaTeam);

        $after = app(PermissionCatalogPresenter::class)->usageCounts()[PermissionEnum::SHIFT_PLANNER->value] ?? 0;

        $this->assertSame($before + 2, $after);
    }

    #[Test]
    public function personPageSeparatesOwnAndInheritedPermissions(): void
    {
        $this->actingAsAdmin();
        $member = User::factory()->create();
        Permission::findOrCreate(PermissionEnum::EVENT_REQUEST->value, 'web');
        $member->givePermissionTo(PermissionEnum::EVENT_REQUEST->value);
        $team = $this->team('Technik', [PermissionEnum::VIEW_SHIFT_PLAN], $member);

        $this->get(route('user.edit.permissions', $member))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('user_to_edit.own_permissions', [PermissionEnum::EVENT_REQUEST->value])
                ->where(
                    'user_to_edit.inherited_permissions.' . PermissionEnum::VIEW_SHIFT_PLAN->value,
                    [['id' => $team->id, 'name' => 'Technik']]
                ));
    }

    #[Test]
    public function savingThePersonPageDoesNotTurnInheritedIntoIndividualPermissions(): void
    {
        $this->actingAsAdmin();
        $member = User::factory()->create();
        $this->team('Technik', [PermissionEnum::VIEW_SHIFT_PLAN], $member);
        Permission::findOrCreate(PermissionEnum::EVENT_REQUEST->value, 'web');

        $this->patch(route('user.update.permissions-and-roles', $member), [
            'permissions' => [PermissionEnum::EVENT_REQUEST->value],
            'roles' => [],
        ])->assertRedirect();

        $member = $member->fresh();
        $this->assertTrue($member->hasDirectPermission(PermissionEnum::EVENT_REQUEST->value));
        $this->assertFalse($member->hasDirectPermission(PermissionEnum::VIEW_SHIFT_PLAN->value));
        $this->assertTrue($member->can(PermissionEnum::VIEW_SHIFT_PLAN->value));
    }

    #[Test]
    public function deletingATeamRemovesItsPermissionsFromTheMembers(): void
    {
        $member = User::factory()->create();
        $team = $this->team('Technik', [PermissionEnum::VIEW_SHIFT_PLAN], $member);
        $this->assertTrue($member->can(PermissionEnum::VIEW_SHIFT_PLAN->value));

        $this->actingAsAdmin();
        $this->delete(route('departments.destroy', $team))->assertRedirect();

        $this->assertFalse($member->fresh()->can(PermissionEnum::VIEW_SHIFT_PLAN->value));
        $this->assertDatabaseMissing("department_permission", ["department_id" => $team->id]);
    }

    #[Test]
    public function teamManagersCannotAddPeopleToATeamWhosePermissionsTheyLack(): void
    {
        $manager = $this->actingAsUserWith(PermissionEnum::TEAM_UPDATE->value);
        $colleague = User::factory()->create();
        $team = $this->team('Verwaltung', [PermissionEnum::WRITE_PROJECTS]);

        $this->from(route('departments.show', $team))
            ->patch(route('departments.edit', $team), [
                'name' => $team->name,
                'svg_name' => $team->svg_name ?? 'icon',
                'users' => [['id' => $colleague->id]],
            ])
            ->assertSessionHas('error', __(DepartmentPolicy::PERMISSION_TEAM_LOCKED_MESSAGE));

        $this->assertFalse($team->users()->whereKey($colleague->id)->exists());
        app(TeamPermissionResolver::class)->flush();
        $this->assertFalse($colleague->fresh()->can(PermissionEnum::WRITE_PROJECTS->value));
        $this->assertNotNull($manager);
    }

    #[Test]
    public function teamManagersWhoHoldAllTeamPermissionsMayChangeItsMembers(): void
    {
        $this->actingAsUserWith([PermissionEnum::TEAM_UPDATE->value, PermissionEnum::WRITE_PROJECTS->value]);
        $colleague = User::factory()->create();
        $team = $this->team('Verwaltung', [PermissionEnum::WRITE_PROJECTS]);

        $this->patch(route('departments.edit', $team), [
            'name' => $team->name,
            'svg_name' => $team->svg_name ?? 'icon',
            'users' => [['id' => $colleague->id]],
        ])->assertSessionMissing('error');

        $this->assertTrue($team->users()->whereKey($colleague->id)->exists());
    }

    #[Test]
    public function invitationsDropTeamsWhosePermissionsTheInviterLacks(): void
    {
        // Mail::fake() (FeatureTestCase) liefert einen MailFake, an dem der typisierte MailService-Konstruktor scheitert.
        $this->spy(MailService::class);
        $this->actingAsUserWith([PermissionEnum::MA_MANAGER->value]);
        $plain = $this->team('Ton');
        $privileged = $this->team('Verwaltung', [PermissionEnum::WRITE_PROJECTS]);

        $this->postJson(route('invitations.store'), [
            'user_emails' => ['zweitadresse@example.test'],
            'roles' => [],
            'permissions' => [],
            'departments' => [['id' => $plain->id], ['id' => $privileged->id]],
        ])->assertRedirect(route('users'));

        $invitation = Invitation::query()->where('email', 'zweitadresse@example.test')->firstOrFail();
        $this->assertSame([$plain->id], $invitation->departments()->pluck('departments.id')->all());
    }

    #[Test]
    public function inheritedPermissionsOfManyPeopleAreLoadedInOneQuery(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $outsider = User::factory()->create();
        $this->team('Technik', [PermissionEnum::VIEW_SHIFT_PLAN], $first, $second);

        $resolver = app(TeamPermissionResolver::class);
        $resolver->flush();
        DB::enableQueryLog();
        $resolver->preloadFor([$first->id, $second->id, $outsider->id]);
        $preloadQueries = count(DB::getQueryLog());
        DB::flushQueryLog();

        $this->assertSame([PermissionEnum::VIEW_SHIFT_PLAN->value], $resolver->permissionNamesFor($first));
        $this->assertSame([PermissionEnum::VIEW_SHIFT_PLAN->value], $resolver->permissionNamesFor($second));
        $this->assertSame([], $resolver->permissionNamesFor($outsider));
        $this->assertCount(0, DB::getQueryLog());
        $this->assertSame(2, $preloadQueries);
        DB::disableQueryLog();
    }
}
