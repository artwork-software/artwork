<?php

namespace Tests\Feature\Settings;

use Artwork\Modules\Category\Models\Category;
use Artwork\Modules\CompanyType\Models\CompanyType;
use Artwork\Modules\Contract\Models\Contract;
use Artwork\Modules\Contract\Models\ContractType;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Currency\Models\Currency;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Genre\Models\Genre;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectCreateSettings;
use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\Project\Models\ProjectState;
use Artwork\Modules\Sector\Models\Sector;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class ProjectSettingsUxTest extends FeatureTestCase
{
    /**
     * Je Stammdatenliste: Tabelle, Routen (anlegen, ändern, löschen) und Routenparameter.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function masterDataLists(): array
    {
        return [
            'Genres' => ['genres', 'genres.store', 'genres.update', 'genres.destroy', 'genre'],
            'Kategorien' => ['categories', 'categories.store', 'categories.update', 'categories.destroy', 'category'],
            'Bereiche' => ['sectors', 'sectors.store', 'sectors.update', 'sectors.destroy', 'sector'],
            'Projektstatus' => ['project_states', 'state.store', 'state.update', 'state.delete', 'projectStates'],
            'Vertragsarten' => [
                'contract_types',
                'contract_types.store',
                'contract_types.update',
                'contract_types.delete',
                'contract_type',
            ],
            'Unternehmensformen' => [
                'company_types',
                'company_types.store',
                'company_types.update',
                'company_types.delete',
                'company_type',
            ],
            'Währungen' => ['currencies', 'currencies.store', 'currencies.update', 'currencies.delete', 'currency'],
        ];
    }

    #[Test]
    #[DataProvider('masterDataLists')]
    public function a_master_data_entry_can_be_created_renamed_and_deleted(
        string $table,
        string $storeRoute,
        string $updateRoute,
        string $destroyRoute,
        string $parameter
    ): void {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $this->post(route($storeRoute), ['name' => 'Probe neu', 'color' => '#123456'])
            ->assertSessionHasNoErrors();
        $id = DB::table($table)->where('name', 'Probe neu')->value('id');
        $this->assertNotNull($id);

        $this->patch(route($updateRoute, [$parameter => $id]), ['name' => 'Probe umbenannt', 'color' => '#654321'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas($table, ['id' => $id, 'name' => 'Probe umbenannt', 'color' => '#654321']);

        $this->delete(route($destroyRoute, [$parameter => $id]))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($table, ['id' => $id]);
    }

    #[Test]
    #[DataProvider('masterDataLists')]
    public function a_master_data_entry_without_a_name_is_rejected_with_a_field_error(
        string $table,
        string $storeRoute,
        string $updateRoute,
        string $destroyRoute,
        string $parameter
    ): void {
        $this->actingAsAdmin();
        $before = DB::table($table)->count();

        $this->post(route($storeRoute), ['color' => '#123456'])->assertSessionHasErrors('name');
        $this->post(route($storeRoute), ['name' => '', 'color' => '#123456'])->assertSessionHasErrors('name');
        $this->assertSame($before, DB::table($table)->count());

        $this->post(route($storeRoute), ['name' => 'Bleibt', 'color' => '#123456'])->assertSessionHasNoErrors();
        $id = DB::table($table)->where('name', 'Bleibt')->value('id');

        $this->patch(route($updateRoute, [$parameter => $id]), ['name' => ''])->assertSessionHasErrors('name');
        $this->assertDatabaseHas($table, ['id' => $id, 'name' => 'Bleibt']);
    }

    #[Test]
    #[DataProvider('masterDataLists')]
    public function a_master_data_entry_can_be_created_without_a_colour(
        string $table,
        string $storeRoute,
        string $updateRoute,
        string $destroyRoute,
        string $parameter
    ): void {
        $this->actingAsAdmin();

        $this->post(route($storeRoute), ['name' => 'Ohne Farbe'])->assertSessionHasNoErrors();
        $id = DB::table($table)->where('name', 'Ohne Farbe')->value('id');
        $this->assertNotNull($id);

        // Fehlende oder leere Farbe beim Ändern darf den Eintrag nicht beschädigen
        $this->patch(route($updateRoute, [$parameter => $id]), ['name' => 'Ohne Farbe 2'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas($table, ['id' => $id, 'name' => 'Ohne Farbe 2']);
    }

    #[Test]
    #[DataProvider('masterDataLists')]
    public function master_data_cannot_be_changed_without_the_project_settings_permission(
        string $table,
        string $storeRoute,
        string $updateRoute,
        string $destroyRoute,
        string $parameter
    ): void {
        $this->actingAsAdmin();
        $this->post(route($storeRoute), ['name' => 'Geschützt', 'color' => '#123456']);
        $id = DB::table($table)->where('name', 'Geschützt')->value('id');

        $this->actingAsUserWith([PermissionEnum::PROJECT_VIEW->value]);

        $this->post(route($storeRoute), ['name' => 'Fremd', 'color' => '#123456'])->assertForbidden();
        $this->patch(route($updateRoute, [$parameter => $id]), ['name' => 'Fremd'])->assertForbidden();
        $this->delete(route($destroyRoute, [$parameter => $id]))->assertForbidden();

        $this->assertDatabaseMissing($table, ['name' => 'Fremd']);
        $this->assertDatabaseHas($table, ['id' => $id, 'name' => 'Geschützt', 'deleted_at' => null]);
    }

    #[Test]
    public function a_project_status_keeps_its_planning_flag_and_gets_a_default_colour(): void
    {
        $this->actingAsAdmin();

        $this->post(route('state.store'), ['name' => 'In Planung', 'is_planning' => true])
            ->assertSessionHasNoErrors();
        $state = ProjectState::query()->where('name', 'In Planung')->firstOrFail();
        $this->assertTrue((bool) $state->is_planning);
        $this->assertNotEmpty($state->color);

        // Nur umbenennen: Kennzeichen und Farbe bleiben
        $this->patch(route('state.update', ['projectStates' => $state->id]), ['name' => 'Planung'])
            ->assertSessionHasNoErrors();
        $state->refresh();
        $this->assertSame('Planung', $state->name);
        $this->assertTrue((bool) $state->is_planning);

        $this->patch(route('state.update', ['projectStates' => $state->id]), ['is_planning' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse((bool) $state->refresh()->is_planning);
    }

    #[Test]
    public function the_master_data_page_lists_every_list_sorted_by_name_with_usage_counts(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $projects = Project::factory()->count(3)->create();
        $trashedProject = Project::factory()->create();

        $genre = Genre::create(['name' => 'B Genre', 'color' => '#111111']);
        Genre::create(['name' => 'A Genre', 'color' => '#111111']);
        $category = Category::create(['name' => 'Zählkategorie', 'color' => '#111111']);
        $sector = Sector::create(['name' => 'Zählbereich', 'color' => '#111111']);
        $genre->projects()->attach([$projects[0]->id, $projects[1]->id, $trashedProject->id]);
        $category->projects()->attach([$projects[0]->id]);
        $sector->projects()->attach($projects->pluck('id')->all());

        $state = ProjectState::create(['name' => 'Zählstatus', 'color' => '#111111']);
        $projects[2]->update(['state' => $state->id]);

        $contractType = ContractType::create(['name' => 'Zählvertragsart', 'color' => '#111111']);
        $companyType = CompanyType::create(['name' => 'Zählform', 'color' => '#111111']);
        $currency = Currency::create(['name' => 'Zählwährung', 'color' => '#111111']);
        Contract::factory()->count(2)->create([
            'project_id' => $projects[0]->id,
            'contract_type_id' => $contractType->id,
            'currency_id' => $currency->id,
        ]);
        Contract::factory()->create([
            'project_id' => $projects[0]->id,
            'company_type_id' => $companyType->id,
            'currency_id' => $currency->id,
        ]);

        $trashedProject->delete();

        $props = $this->get(route('project.settings'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/ProjectSettings')
                ->has('genres')
                ->has('categories')
                ->has('sectors')
                ->has('states')
                ->has('contractTypes')
                ->has('companyTypes')
                ->has('currencies')
                ->missing('createSettings'))
            ->viewData('page')['props'];

        $usage = static fn (string $list, int $id): int
            => collect($props[$list])->firstWhere('id', $id)['usage_count'];

        // Gelöschte Projekte zählen nicht mit
        $this->assertSame(2, $usage('genres', $genre->id));
        $this->assertSame(1, $usage('categories', $category->id));
        $this->assertSame(3, $usage('sectors', $sector->id));
        $this->assertSame(1, $usage('states', $state->id));
        $this->assertSame(2, $usage('contractTypes', $contractType->id));
        $this->assertSame(1, $usage('companyTypes', $companyType->id));
        $this->assertSame(3, $usage('currencies', $currency->id));

        $genreNames = collect($props['genres'])->pluck('name')->all();
        $this->assertLessThan(
            array_search('B Genre', $genreNames, true),
            array_search('A Genre', $genreNames, true)
        );
        // Die Projekte selbst werden nicht mehr mitgeliefert
        $this->assertArrayNotHasKey('projects', collect($props['genres'])->first());
    }

    #[Test]
    public function the_project_creation_tab_has_its_own_route_with_the_same_protection(): void
    {
        $this->get(route('project.settings.creation'))->assertRedirect(route('login'));

        $this->actingAsUserWith([PermissionEnum::PROJECT_VIEW->value]);
        $this->get(route('project.settings.creation'))->assertForbidden();
        $this->get(route('project.settings'))->assertForbidden();

        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);
        $this->get(route('project.settings.creation'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/ProjectCreationSettings')
                ->has('createSettings.attributes')
                ->has('createSettings.state')
                ->has('createSettings.state_required')
                ->has('createSettings.managers')
                ->has('createSettings.cost_center')
                ->has('createSettings.budget_deadline')
                ->has('createSettings.show_artists')
                ->has('createSettings.crm_contacts_in_team'));
    }

    #[Test]
    public function a_creation_switch_is_saved_and_an_incomplete_request_reports_field_errors(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $payload = [
            'attributes' => true,
            'state' => true,
            'state_required' => true,
            'managers' => false,
            'cost_center' => false,
            'budget_deadline' => false,
            'show_artists' => false,
            'crm_contacts_in_team' => true,
        ];
        $this->patch(route('project_settings.update'), $payload)->assertSessionHasNoErrors()->assertRedirect();

        $settings = app(ProjectCreateSettings::class)->refresh();
        $this->assertTrue($settings->state_required);
        $this->assertTrue($settings->crm_contacts_in_team);
        $this->assertFalse($settings->managers);

        $this->patch(route('project_settings.update'), ['state_required' => false])
            ->assertSessionHasErrors(['attributes', 'state', 'managers', 'cost_center', 'budget_deadline']);
        $this->assertTrue(app(ProjectCreateSettings::class)->refresh()->state_required);
    }

    #[Test]
    public function artist_residency_defaults_are_saved_with_a_success_message(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $this->patch(route('project_settings.artist_residency.update'), [
            'breakfast_deduction_per_day' => 6.5,
            'artist_residency_do_not_save_default' => true,
            'artist_residency_daily_allowance_default' => 28,
            // Alle Namensspalten ausgeschaltet ist erlaubt
            'artist_residency_name_columns' => [
                ['key' => 'last_name', 'enabled' => false],
                ['key' => 'first_name', 'enabled' => false],
                ['key' => 'name', 'enabled' => false],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $settings = app(GeneralSettings::class)->refresh();
        $this->assertSame(6.5, (float) $settings->breakfast_deduction_per_day);
        $this->assertTrue($settings->artist_residency_do_not_save_default);
        $this->assertSame('last_name', $settings->artist_residency_name_columns[0]['key']);
    }

    #[Test]
    public function invalid_artist_residency_defaults_report_errors_per_field(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $this->patch(route('project_settings.artist_residency.update'), [
            'breakfast_deduction_per_day' => -1,
            'artist_residency_daily_allowance_default' => 'viel',
            'artist_residency_name_columns' => [['key' => 'nickname', 'enabled' => true]],
        ])->assertSessionHasErrors([
            'breakfast_deduction_per_day',
            'artist_residency_do_not_save_default',
            'artist_residency_daily_allowance_default',
            'artist_residency_name_columns.0.key',
        ])->assertSessionMissing('success');
    }

    #[Test]
    public function project_roles_are_listed_in_their_order_with_the_number_of_team_assignments(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $second = ProjectRole::factory()->create(['name' => 'Zweite', 'position' => 2]);
        $first = ProjectRole::factory()->create(['name' => 'Erste', 'position' => 1]);
        $unused = ProjectRole::factory()->create(['name' => 'Dritte', 'position' => 3]);

        $project = Project::factory()->create();
        $otherProject = Project::factory()->create();
        $trashedProject = Project::factory()->create();
        $users = User::factory()->count(2)->create();

        $project->users()->attach($users[0]->id, ['roles' => [$first->id, $second->id]]);
        $project->users()->attach($users[1]->id, ['roles' => [$first->id]]);
        $otherProject->users()->attach($users[0]->id, ['roles' => []]);
        $otherProject->teamCrmContacts()->attach(CrmContact::factory()->create()->id, ['roles' => [$first->id]]);
        $trashedProject->users()->attach($users[0]->id, ['roles' => [$first->id, $unused->id]]);
        $trashedProject->delete();

        $roles = collect(
            $this->get(route('project-roles.index'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component('Settings/ProjectRoles'))
                ->viewData('page')['props']['projectRoles']
        );

        $ours = $roles->whereIn('id', [$first->id, $second->id, $unused->id])->values();
        $this->assertSame([$first->id, $second->id, $unused->id], $ours->pluck('id')->all());
        $this->assertSame([3, 1, 0], $ours->pluck('usage_count')->all());
    }

    #[Test]
    public function a_project_role_needs_a_unique_name(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);
        $existing = ProjectRole::factory()->create(['name' => 'Regie']);
        $other = ProjectRole::factory()->create(['name' => 'Technik']);

        $this->post(route('project-roles.store'), [])->assertSessionHasErrors('name');
        $this->post(route('project-roles.store'), ['name' => '   '])->assertSessionHasErrors('name');
        $this->post(route('project-roles.store'), ['name' => str_repeat('a', 256)])->assertSessionHasErrors('name');
        $this->post(route('project-roles.store'), ['name' => ' Regie '])->assertSessionHasErrors('name');
        $this->assertSame(1, ProjectRole::query()->where('name', 'Regie')->count());

        $this->patch(route('project-roles.update', $other), ['name' => 'Regie'])->assertSessionHasErrors('name');
        $this->assertSame('Technik', $other->refresh()->name);

        // Der eigene Name ist keine Dublette
        $this->patch(route('project-roles.update', $existing), ['name' => 'Regie'])->assertSessionHasNoErrors();
    }

    #[Test]
    public function a_new_project_role_is_appended_and_reports_success(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);
        ProjectRole::factory()->create(['position' => 7]);
        $lastPosition = (int) DB::table('project_roles')->max('position');

        $this->post(route('project-roles.store'), ['name' => 'Dramaturgie'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame(
            $lastPosition + 1,
            ProjectRole::query()->where('name', 'Dramaturgie')->firstOrFail()->position
        );
    }

    #[Test]
    public function project_roles_can_be_reordered_and_are_loaded_in_that_order(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);
        $a = ProjectRole::factory()->create(['name' => 'A', 'position' => 1]);
        $b = ProjectRole::factory()->create(['name' => 'B', 'position' => 2]);
        $c = ProjectRole::factory()->create(['name' => 'C', 'position' => 3]);

        $this->patch(route('project-roles.reorder'), ['ids' => [$c->id, $a->id, $b->id]])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(1, $c->refresh()->position);
        $this->assertSame(2, $a->refresh()->position);
        $this->assertSame(3, $b->refresh()->position);

        $loaded = ProjectRole::query()->whereIn('id', [$a->id, $b->id, $c->id])->get()->pluck('id')->all();
        $this->assertSame([$c->id, $a->id, $b->id], $loaded);
        $this->assertSame(
            [$c->id, $a->id, $b->id],
            ProjectRole::all()->whereIn('id', [$a->id, $b->id, $c->id])->pluck('id')->values()->all()
        );
        // Aggregate bleiben ohne ORDER BY möglich
        $this->assertSame(3, ProjectRole::query()->whereIn('id', [$a->id, $b->id, $c->id])->count());
    }

    #[Test]
    public function reordering_project_roles_validates_its_input(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);
        $role = ProjectRole::factory()->create(['position' => 4]);

        $this->patch(route('project-roles.reorder'), [])->assertSessionHasErrors('ids');
        $this->patch(route('project-roles.reorder'), ['ids' => 'x'])->assertSessionHasErrors('ids');
        $this->patch(route('project-roles.reorder'), ['ids' => [$role->id, $role->id]])
            ->assertSessionHasErrors('ids.0');
        $this->patch(route('project-roles.reorder'), ['ids' => [$role->id, 999999]])
            ->assertSessionHasErrors('ids.1');

        $this->assertSame(4, $role->refresh()->position);
    }

    #[Test]
    public function reordering_project_roles_requires_the_project_settings_permission(): void
    {
        $role = ProjectRole::factory()->create(['position' => 4]);

        $this->patch(route('project-roles.reorder'), ['ids' => [$role->id]])->assertRedirect(route('login'));

        $this->actingAsUserWith([PermissionEnum::PROJECT_VIEW->value]);
        $this->patch(route('project-roles.reorder'), ['ids' => [$role->id]])->assertForbidden();

        $this->assertSame(4, $role->refresh()->position);
    }

    #[Test]
    public function deleting_a_project_role_removes_it_from_team_assignments(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);
        $role = ProjectRole::factory()->create();
        $kept = ProjectRole::factory()->create();
        $project = Project::factory()->create();
        $user = User::factory()->create();
        $project->users()->attach($user->id, ['roles' => [$role->id, $kept->id]]);

        $this->delete(route('project-roles.destroy', $role))->assertSessionHas('success');

        $this->assertDatabaseMissing('project_roles', ['id' => $role->id]);
        $roles = json_decode(
            DB::table('project_user')->where('project_id', $project->id)->where('user_id', $user->id)->value('roles'),
            true
        );
        $this->assertSame([$kept->id], array_map('intval', $roles));
    }
}
