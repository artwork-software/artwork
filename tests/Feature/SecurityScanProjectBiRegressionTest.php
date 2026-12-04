<?php

namespace Tests\Feature;

use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\BusinessIntelligence\Models\BiProjectData;
use Artwork\Modules\BusinessIntelligence\Models\BiSnapshot;
use Artwork\Modules\BusinessIntelligence\Models\BiTimeEffort;
use Artwork\Modules\Category\Models\Category;
use Artwork\Modules\CostCenter\Models\CostCenter;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Notification\Services\NotificationSettingService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\DisclosureComponents;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\Models\SidebarTabComponent;
use Artwork\Modules\Project\Services\ProjectService;
use Artwork\Modules\Sage100\Clients\Sage100Client;
use Artwork\Modules\SageApiSettings\Models\SageApiSettings;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;

/**
 * Sicherheits-Scan 12/2026, Runde Sage-Client, BI und Projekt-Controller
 * (F4, F12, F21, F23, F48, F62, F64, F73, F79, F99, F101).
 */
final class SecurityScanProjectBiRegressionTest extends FeatureTestCase
{
    // ---------- Helfer ----------

    /**
     * Die Policy liest die erste Komponente des Typs: vorhandene der geteilten Test-DB umstellen
     * (Rollback per Transaktion), sonst neu anlegen.
     */
    private function componentOfType(ProjectTabComponentEnum $type, ?string $permissionType): Component
    {
        $component = Component::query()->where('type', $type->value)->orderBy('id')->first()
            ?? Component::create([
                'name' => $type->value . ' ' . uniqid(),
                'type' => $type->value,
                'data' => [],
                'special' => true,
            ]);
        $component->update(['permission_type' => $permissionType]);
        $component->users()->detach();
        $component->departments()->detach();
        $this->removePlacements($component);

        return $component->fresh();
    }

    private function removePlacements(Component $component): void
    {
        ComponentInTab::query()->where('component_id', $component->id)->delete();
        SidebarTabComponent::query()->where('component_id', $component->id)->delete();
        DisclosureComponents::query()->where('component_id', $component->id)->delete();
    }

    private function placeInTab(Component $component, bool $visibleForAll = true): ProjectTab
    {
        $tab = ProjectTab::factory()->create(['visible_for_all' => $visibleForAll]);
        ComponentInTab::create([
            'project_tab_id' => $tab->id,
            'component_id' => $component->id,
            'order' => 1,
        ]);

        return $tab;
    }

    private function member(Project $project, bool $canWrite = false, array $pivot = []): User
    {
        $user = User::factory()->create();
        $project->users()->attach($user->id, array_merge(['can_write' => $canWrite], $pivot));

        return $user;
    }

    // ---------- F4: Sage-Endpunkt ----------

    /**
     * @return array<string, mixed>
     */
    private function sagePayload(array $overrides = []): array
    {
        return array_merge([
            'host' => 'https://sage.theater.example',
            'endpoint' => '/sdata/bookings',
            'user' => 'artwork',
            'password' => '',
            'enabled' => true,
        ], $overrides);
    }

    #[Test]
    public function sage_endpoint_must_stay_a_path_relative_to_the_host(): void
    {
        config(['services.sage.enabled' => true]);
        Http::fake();
        SageApiSettings::query()->create($this->sagePayload(['password' => 'top-secret']));
        $this->actingAsAdmin();

        foreach (['https://attacker.example/collect', 'http://attacker.example', '//attacker.example/x'] as $endpoint) {
            $this->post(route('tool.interfaces.sage.update'), $this->sagePayload(['endpoint' => $endpoint]))
                ->assertSessionHasErrors('endpoint');
        }

        $this->assertSame('/sdata/bookings', SageApiSettings::query()->first()->endpoint);
        Http::assertNothingSent();
    }

    #[Test]
    public function sage_settings_with_a_relative_endpoint_are_saved_and_tested_against_the_host(): void
    {
        config(['services.sage.enabled' => true]);
        Http::fake(['*' => Http::response(['$resources' => []])]);
        SageApiSettings::query()->create($this->sagePayload(['password' => 'top-secret']));
        $this->actingAsAdmin();

        $this->post(route('tool.interfaces.sage.update'), $this->sagePayload(['endpoint' => 'sdata/v2/bookings']))
            ->assertSessionHasNoErrors();

        $this->assertSame('sdata/v2/bookings', SageApiSettings::query()->first()->endpoint);
        Http::assertSent(fn (HttpRequest $request): bool =>
            str_starts_with($request->url(), 'https://sage.theater.example/sdata/v2/bookings'));
    }

    #[Test]
    public function sage_client_never_sends_credentials_to_another_host(): void
    {
        Http::fake(['*' => Http::response(['$resources' => [['ID' => 1]]])]);

        $foreign = new Sage100Client('https://sage.theater.example', 'https://attacker.example/collect', 'u', 'p');
        $this->assertFalse($foreign->testConnection());
        $this->assertSame([], $foreign->getData());
        Http::assertNothingSent();

        // Altbestand: volle URL auf denselben Host bleibt nutzbar
        $legacy = new Sage100Client('https://sage.theater.example', 'https://SAGE.theater.example:443/sdata', 'u', 'p');
        $this->assertTrue($legacy->testConnection());
        Http::assertSent(fn (HttpRequest $request): bool =>
            strtolower((string) parse_url($request->url(), PHP_URL_HOST)) === 'sage.theater.example'
            && str_contains($request->url(), '/sdata'));
    }

    // ---------- F12: BI-Schreibrechte ----------

    #[Test]
    public function bi_writes_follow_the_edit_restriction_of_the_bi_component(): void
    {
        $bi = $this->componentOfType(ProjectTabComponentEnum::BUSINESS_INTELLIGENCE, 'allSeeSomeEdit');
        $project = Project::factory()->create();
        $snapshot = BiSnapshot::factory()->create(['project_id' => $project->id]);
        $writer = $this->member($project, true);

        $this->actingAs($writer);
        $this->putJson(route('projects.bi.update-data', $project), ['visitors_total' => 99999])->assertForbidden();
        $this->deleteJson(route('projects.bi.snapshots.destroy', [$project, $snapshot]))->assertForbidden();
        $this->postJson(route('projects.bi.time-efforts.store', $project), [
            'label' => 'Probe',
            'effort_bucket' => \Artwork\Modules\BusinessIntelligence\Enums\BiEffortBucketEnum::cases()[0]->value,
        ])->assertForbidden();

        $this->assertDatabaseHas('bi_snapshots', ['id' => $snapshot->id]);
        $this->assertNull(BiProjectData::query()->where('project_id', $project->id)->value('visitors_total'));

        $bi->users()->attach($writer->id, ['can_write' => true]);
        $this->putJson(route('projects.bi.update-data', $project), ['visitors_total' => 120])->assertOk();
        $this->deleteJson(route('projects.bi.snapshots.destroy', [$project, $snapshot]))->assertNoContent();
        $this->assertSame(120, BiProjectData::query()->where('project_id', $project->id)->value('visitors_total'));
    }

    #[Test]
    public function bi_writes_still_need_write_access_on_the_project(): void
    {
        $this->componentOfType(ProjectTabComponentEnum::BUSINESS_INTELLIGENCE, 'allSeeAndEdit');
        $project = Project::factory()->create();

        $this->actingAs($this->member($project));
        $this->putJson(route('projects.bi.update-data', $project), ['visitors_total' => 1])->assertForbidden();

        $this->actingAs($this->member($project, true));
        $this->putJson(route('projects.bi.update-data', $project), ['visitors_total' => 1])->assertOk();
    }

    // ---------- F23: BI-Lesen ----------

    #[Test]
    public function bi_reads_need_a_visible_bi_component(): void
    {
        $bi = $this->componentOfType(ProjectTabComponentEnum::BUSINESS_INTELLIGENCE, 'someSeeSomeEdit');
        $project = Project::factory()->create();
        $this->placeInTab($bi);
        $member = $this->member($project);

        $this->actingAs($member);
        $this->getJson(route('projects.bi.show', $project))->assertForbidden();
        $this->getJson(route('projects.bi.snapshots.index', $project))->assertForbidden();
        $this->getJson(route('projects.bi.time-efforts.index', $project))->assertForbidden();
        $this->getJson(route('projects.bi.metrics-summary', $project))->assertForbidden();

        $bi->users()->attach($member->id, ['can_write' => false]);
        $this->getJson(route('projects.bi.show', $project))->assertOk();
        $this->getJson(route('projects.bi.snapshots.index', $project))->assertOk();
    }

    #[Test]
    public function bi_reads_are_forbidden_when_the_bi_component_only_lies_in_hidden_tabs(): void
    {
        $bi = $this->componentOfType(ProjectTabComponentEnum::BUSINESS_INTELLIGENCE, null);
        $project = Project::factory()->create();
        $this->placeInTab($bi, false);

        $this->actingAs($this->member($project));
        $this->getJson(route('projects.bi.show', $project))->assertForbidden();
    }

    #[Test]
    public function bi_editors_read_bi_data_without_a_tab_placement_for_the_dashboard_quick_entry(): void
    {
        $bi = $this->componentOfType(ProjectTabComponentEnum::BUSINESS_INTELLIGENCE, 'allSeeSomeEdit');
        $project = Project::factory()->create();
        $editor = $this->member($project, true);
        $bi->users()->attach($editor->id, ['can_write' => true]);

        $this->actingAs($this->member($project, true));
        $this->getJson(route('projects.bi.show', $project))->assertForbidden();

        $this->actingAs($editor);
        $this->getJson(route('projects.bi.show', $project))->assertOk();
    }

    #[Test]
    public function bi_payload_hides_budget_sums_and_restricted_bi_fields(): void
    {
        $this->placeInTab($this->componentOfType(ProjectTabComponentEnum::BUSINESS_INTELLIGENCE, null));
        $this->componentOfType(ProjectTabComponentEnum::BUDGET, 'someSeeSomeEdit');
        $openField = Component::create([
            'name' => 'Spielstätte', 'type' => 'TextField', 'data' => [], 'is_bi_field' => true,
        ]);
        $restrictedField = Component::create([
            'name' => 'Gage', 'type' => 'TextField', 'data' => [], 'is_bi_field' => true,
            'permission_type' => 'someSeeSomeEdit',
        ]);
        $project = Project::factory()->create();
        $member = $this->member($project);

        $this->actingAs($member);
        $response = $this->getJson(route('projects.bi.show', $project))->assertOk();
        $this->assertNull($response->json('budget_suggestions'));
        $fieldIds = collect($response->json('bi_custom_fields'))->pluck('id');
        $this->assertTrue($fieldIds->contains($openField->id));
        $this->assertFalse($fieldIds->contains($restrictedField->id));

        $restrictedField->users()->attach($member->id, ['can_write' => false]);
        $project->users()->updateExistingPivot($member->id, ['access_budget' => true]);
        $response = $this->getJson(route('projects.bi.show', $project))->assertOk();
        $this->assertIsArray($response->json('budget_suggestions'));
        $this->assertTrue(collect($response->json('bi_custom_fields'))->pluck('id')->contains($restrictedField->id));
    }

    // ---------- F79: private Kontaktdaten in BI-Snapshots ----------

    #[Test]
    public function bi_snapshots_never_replay_private_contact_data_of_time_effort_users(): void
    {
        $this->placeInTab($this->componentOfType(ProjectTabComponentEnum::BUSINESS_INTELLIGENCE, null));
        $project = Project::factory()->create();
        $private = User::factory()->create([
            'email' => 'private-person@theater.example',
            'email_private' => true,
            'phone_number' => '0170 1234567',
            'phone_private' => true,
        ]);
        BiTimeEffort::factory()->create(['project_id' => $project->id, 'user_id' => $private->id]);

        $this->actingAs($private);
        $project->users()->attach($private->id, ['can_write' => true]);
        $this->postJson(route('projects.bi.snapshots.store', $project), [
            'name' => 'Premiere',
            'snapshot_date' => now()->toDateString(),
        ])->assertCreated();
        $stored = BiSnapshot::query()->where('project_id', $project->id)->sole();
        $this->assertSame(
            ['id', 'first_name', 'last_name'],
            array_keys($stored->getAttribute('data')['time_efforts'][0]['user'])
        );

        // Altbestand mit komplettem User wird beim Ausliefern gekürzt
        $legacy = BiSnapshot::factory()->create([
            'project_id' => $project->id,
            'data' => ['time_efforts' => [[
                'label' => 'Probe',
                'user' => ['id' => $private->id, 'first_name' => 'P', 'email' => 'private-person@theater.example'],
            ]]],
        ]);

        $this->actingAs($this->member($project));
        $response = $this->getJson(route('projects.bi.snapshots.index', $project))->assertOk();
        $this->assertStringNotContainsString('private-person@theater.example', $response->getContent());
        $this->assertStringNotContainsString('0170 1234567', $response->getContent());
        $this->getJson(route('projects.bi.snapshots.show', [$project, $legacy]))
            ->assertOk()
            ->assertJsonPath('data.time_efforts.0.user', ['id' => $private->id, 'first_name' => 'P']);
    }

    // ---------- F99: Projekteigenschaften ----------

    #[Test]
    public function project_attributes_follow_the_edit_restriction_of_the_attributes_component(): void
    {
        $attributes = $this->componentOfType(ProjectTabComponentEnum::PROJECT_ATTRIBUTES, 'allSeeSomeEdit');
        $project = Project::factory()->create();
        [$kept, $forged] = Category::factory()->count(2)->create()->all();
        $project->categories()->attach($kept->id);
        $writer = $this->member($project, true);

        $this->actingAs($writer);
        $this->patch(route('projects.update_attributes', $project), ['assignedCategoryIds' => [$forged->id]])
            ->assertForbidden();
        $this->patch(route('projects.update', $project), [
            'name' => $project->name,
            'assignedCategoryIds' => [$forged->id],
        ])->assertRedirect();
        $this->assertSame([$kept->id], $project->categories()->pluck('categories.id')->all());

        $attributes->users()->attach($writer->id, ['can_write' => true]);
        $this->patch(route('projects.update_attributes', $project), ['assignedCategoryIds' => [$forged->id]])
            ->assertRedirect();
        $this->assertSame([$forged->id], $project->categories()->pluck('categories.id')->all());
    }

    #[Test]
    public function project_update_without_attribute_keys_keeps_the_attributes(): void
    {
        $this->componentOfType(ProjectTabComponentEnum::PROJECT_ATTRIBUTES, 'allSeeAndEdit');
        $project = Project::factory()->create();
        $category = Category::factory()->create();
        $project->categories()->attach($category->id);

        $this->actingAs($this->member($project, true));
        $this->patch(route('projects.update', $project), ['name' => 'Neuer Name'])->assertRedirect();

        $this->assertSame([$category->id], $project->categories()->pluck('categories.id')->all());
    }

    // ---------- F101: GEMA/Kostenträger-Beschreibung ----------

    #[Test]
    public function copyright_update_follows_the_edit_restriction_of_the_budget_information_component(): void
    {
        $budgetInformations = $this->componentOfType(ProjectTabComponentEnum::BUDGET_INFORMATIONS, 'allSeeSomeEdit');
        $project = Project::factory()->create(['gema' => false]);
        $writer = $this->member($project, true);

        $this->actingAs($writer);
        $this->post(route('project.copyright.update', $project), ['gema' => true, 'description' => 'x'])
            ->assertForbidden();
        $this->assertFalse((bool) $project->fresh()->gema);

        $budgetInformations->users()->attach($writer->id, ['can_write' => true]);
        $this->post(route('project.copyright.update', $project), ['gema' => true, 'description' => 'Notiz'])
            ->assertRedirect();
        $this->assertTrue((bool) $project->fresh()->gema);
        $this->assertSame('Notiz', $project->fresh()->cost_center_description);
    }

    // ---------- F48: fremde Kostenträger ----------

    #[Test]
    public function cost_center_of_a_project_without_write_access_cannot_be_taken_over(): void
    {
        $this->componentOfType(ProjectTabComponentEnum::BUDGET_INFORMATIONS, 'allSeeAndEdit');
        $foreignCostCenter = CostCenter::query()->create(['name' => 'KST-4711']);
        $foreignProject = Project::factory()->create(['cost_center_id' => $foreignCostCenter->id]);
        $project = Project::factory()->create();
        $this->actingAs($this->member($project, true));

        $this->post(route('projects.update.cost-center', $project), ['cost_center_name' => 'KST-4711'])
            ->assertSessionHasErrors('cost_center_name');
        $this->post(route('project.copyright.update', $project), ['cost_center_name' => 'KST-4711'])
            ->assertSessionHasErrors('cost_center_name');
        $this->patch(route('projects.update', $project), ['name' => $project->name, 'cost_center' => 'KST-4711'])
            ->assertSessionHasErrors('cost_center');

        $this->assertNull($project->fresh()->cost_center_id);
        $this->assertSame($foreignCostCenter->id, $foreignProject->fresh()->cost_center_id);
    }

    #[Test]
    public function new_project_cannot_take_over_a_foreign_cost_center(): void
    {
        $foreignCostCenter = CostCenter::query()->create(['name' => 'KST-4712']);
        Project::factory()->create(['cost_center_id' => $foreignCostCenter->id]);
        $this->actingAsUserWith(PermissionEnum::ADD_EDIT_OWN_PROJECT->value);
        $projectCount = Project::query()->count();

        $this->post(route('projects.store'), ['name' => 'Gekapert', 'isGroup' => false, 'cost_center' => 'KST-4712'])
            ->assertSessionHasErrors('cost_center');

        $this->assertSame($projectCount, Project::query()->count());
    }

    #[Test]
    public function cost_centers_stay_assignable_when_new_unchanged_or_shared_with_own_projects(): void
    {
        $this->componentOfType(ProjectTabComponentEnum::BUDGET_INFORMATIONS, 'allSeeAndEdit');
        $sharedCostCenter = CostCenter::query()->create(['name' => 'KST-4713']);
        $project = Project::factory()->create();
        $ownOtherProject = Project::factory()->create(['cost_center_id' => $sharedCostCenter->id]);
        $writer = $this->member($project, true);
        $ownOtherProject->users()->attach($writer->id, ['can_write' => true]);
        $this->actingAs($writer);

        $this->post(route('projects.update.cost-center', $project), ['cost_center_name' => 'KST-4713'])
            ->assertSessionHasNoErrors();
        $this->assertSame($sharedCostCenter->id, $project->fresh()->cost_center_id);

        $this->post(route('projects.update.cost-center', $project), ['cost_center_name' => 'KST-NEU-1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('KST-NEU-1', $project->fresh()->costCenter->name);

        // Bestehende geteilte Zuordnung blockiert andere Änderungen nicht
        $foreignShared = CostCenter::query()->create(['name' => 'KST-4714']);
        Project::factory()->create(['cost_center_id' => $foreignShared->id]);
        $project->update(['cost_center_id' => $foreignShared->id]);
        $this->post(route('project.copyright.update', $project), [
            'cost_center_name' => 'KST-4714',
            'gema' => true,
        ])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $project->fresh()->gema);
    }

    // ---------- F62 / F64: Projektseite ----------

    private function openProjectTab(Project $project): \Illuminate\Testing\TestResponse
    {
        $tab = ProjectTab::factory()->create(['visible_for_all' => true]);

        return $this->get(route('projects.tab', ['project' => $project->id, 'projectTab' => $tab->id]))->assertOk();
    }

    #[Test]
    public function project_page_hides_budget_information_from_viewers_who_may_not_see_it(): void
    {
        $this->componentOfType(ProjectTabComponentEnum::BUDGET_INFORMATIONS, 'someSeeSomeEdit');
        $this->componentOfType(ProjectTabComponentEnum::PROJECT_COST_CENTER_DISPLAY, null);
        $this->componentOfType(ProjectTabComponentEnum::PROJECT_BASIC_DATA_DISPLAY, null);
        $costCenter = CostCenter::query()->create(['name' => 'KST-GEHEIM']);
        $project = Project::factory()->create([
            'cost_center_id' => $costCenter->id,
            'gema' => true,
            'cost_center_description' => 'Interne Notiz',
        ]);

        $this->actingAs($this->member($project));
        $this->openProjectTab($project)->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('headerObject.project.gema')
            ->missing('headerObject.project.cost_center_description')
            ->missing('headerObject.project.cost_center_id')
            ->missing('headerObject.project.cost_center')
            ->missing('project.gema'));

        $this->actingAs($this->member($project, true));
        $this->openProjectTab($project)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('headerObject.project.gema', true)
            ->where('headerObject.project.cost_center_description', 'Interne Notiz')
            ->where('headerObject.project.cost_center.name', 'KST-GEHEIM'));
    }

    #[Test]
    public function project_page_shows_the_cost_center_to_viewers_of_a_cost_center_display(): void
    {
        $this->componentOfType(ProjectTabComponentEnum::BUDGET_INFORMATIONS, 'someSeeSomeEdit');
        $this->placeInTab($this->componentOfType(ProjectTabComponentEnum::PROJECT_COST_CENTER_DISPLAY, null));
        $costCenter = CostCenter::query()->create(['name' => 'KST-SICHTBAR']);
        $project = Project::factory()->create(['cost_center_id' => $costCenter->id, 'gema' => true]);

        $this->actingAs($this->member($project));
        $this->openProjectTab($project)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('headerObject.project.cost_center.name', 'KST-SICHTBAR')
            ->missing('headerObject.project.gema'));
    }

    #[Test]
    public function project_page_header_skips_planning_events_for_viewers_without_planning_right(): void
    {
        $project = Project::factory()->create();
        $planning = Event::factory()->create([
            'project_id' => $project->id,
            'is_planning' => true,
            'start_time' => now()->subDays(10),
            'end_time' => now()->addDays(20),
        ]);
        $regular = Event::factory()->create([
            'project_id' => $project->id,
            'is_planning' => false,
            'start_time' => now()->subDays(5),
            'end_time' => now()->subDays(4),
            'event_type_id' => $planning->event_type_id,
        ]);

        $this->actingAs($this->member($project));
        $this->openProjectTab($project)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('headerObject.firstEventInProject.id', $regular->id)
            ->where('headerObject.lastEventInProject.id', $regular->id));

        $planner = $this->member($project);
        $planner->givePermissionTo(PermissionEnum::CAN_SEE_PLANNING_CALENDAR->value);
        $this->actingAs($planner);
        $this->openProjectTab($project)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('headerObject.firstEventInProject.id', $planning->id)
            ->where('headerObject.lastEventInProject.id', $planning->id));
    }

    // ---------- F21: Projektsuche ----------

    #[Test]
    public function project_search_returns_first_and_last_event_without_planning_events(): void
    {
        config(['scout.driver' => 'collection']);
        $project = Project::factory()->create(['name' => 'Suchprojekt ' . Str::random(8)]);
        $planning = Event::factory()->create([
            'project_id' => $project->id,
            'is_planning' => true,
            'start_time' => now()->subDays(10),
            'end_time' => now()->subDays(9),
        ]);
        $regular = Event::factory()->create([
            'project_id' => $project->id,
            'is_planning' => false,
            'start_time' => now()->subDays(5),
            'end_time' => now()->subDays(4),
            'event_type_id' => $planning->event_type_id,
        ]);

        $this->actingAs(User::factory()->create());
        $hit = collect($this->postJson(route('project.scoutSearch'), [
            'project_search' => $project->name,
            'get_first_last_event' => 1,
        ])->assertOk()->json())->firstWhere('id', $project->id);
        $this->assertNotNull($hit);
        $this->assertSame($regular->id, $hit['first_event']['id']);
        $this->assertSame($regular->id, $hit['last_event']['id']);

        $planner = $this->actingAsUserWith(PermissionEnum::CAN_SEE_PLANNING_CALENDAR->value);
        $this->assertSame(
            $planning->id,
            app(ProjectService::class)->getFirstEventInProject($project, $planner)?->id
        );
    }

    // ---------- F73: Benachrichtigungen beim Zurückziehen einer Prüfanfrage ----------

    private function notificationWithKey(User $user, string $key): DatabaseNotification
    {
        return DatabaseNotification::create([
            'id' => (string) Str::uuid(),
            'type' => 'TestNotification',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => ['notificationKey' => $key],
        ]);
    }

    #[Test]
    public function withdrawing_a_verification_only_deletes_own_notifications(): void
    {
        EventFacade::fake();
        Notification::swap(new ChannelManager($this->app));
        $project = Project::factory()->create();
        $table = Table::factory()->create(['is_template' => false, 'project_id' => $project->id]);
        Column::factory()->create(['table_id' => $table->id, 'position' => 0]);
        $position = MainPosition::factory()->create(['table_id' => $table->id]);
        $requester = $this->actingAsAdmin();
        $verifier = User::factory()->create();
        $project->users()->attach($verifier->id, ['access_budget' => true]);
        app(NotificationSettingService::class)->ensureDefaultsForUser($requester);
        app(NotificationSettingService::class)->ensureDefaultsForUser($verifier);
        $this->post(route('project.budget.verified.main-position.request'), [
            'id' => $position->id,
            'user' => $verifier->id,
        ])->assertSuccessful();

        $victim = User::factory()->create();
        $foreign = $this->notificationWithKey($victim, 'project-team-added-1-' . $victim->id);
        $own = $this->notificationWithKey($verifier, 'project-team-added-1-' . $victim->id);

        $this->actingAs($verifier);
        $verifier->givePermissionTo('can add and remove verified states');

        // Unbekannter Typ: abgelehnt, bevor irgendetwas gelöscht wird
        $this->postJson(route('project.budget.remove.verification'), [
            'type' => 'x',
            'position' => ['id' => $position->id],
            'mainPosition_id' => $position->id,
            'notificationKey' => $foreign->data['notificationKey'],
        ])->assertUnprocessable();
        $this->assertDatabaseHas('notifications', ['id' => $foreign->id]);

        $this->post(route('project.budget.remove.verification'), [
            'type' => 'main',
            'position' => ['id' => $position->id],
            'notificationKey' => $foreign->data['notificationKey'],
        ])->assertSuccessful();

        $this->assertDatabaseHas('notifications', ['id' => $foreign->id]);
        $this->assertDatabaseMissing('notifications', ['id' => $own->id]);
        $this->assertSame(0, DB::table('main_position_verifieds')->where('main_position_id', $position->id)->count());
    }
}
