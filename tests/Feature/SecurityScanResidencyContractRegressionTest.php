<?php

namespace Tests\Feature;

use Artwork\Modules\ArtistResidency\Models\ArtistResidency;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Contract\Models\Contract;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Crm\Models\CrmPropertyGroupPermission;
use Artwork\Modules\Crm\Models\CrmPropertyValue;
use Artwork\Modules\DocumentRequest\Models\DocumentRequest;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentPermissionEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\DisclosureComponents;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\Models\SidebarTabComponent;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\User\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\Test;

/**
 * Sicherheits-Scan 12/2026, Runde Künstler*innenaufenthalte, CRM-Bezug, Checklisten, Verträge und
 * Dokumentanfragen (F5, F9, F10, F11, F40, F49, F77, F83, F84, F86).
 */
final class SecurityScanResidencyContractRegressionTest extends FeatureTestCase
{
    // ---------- Helfer ----------

    private function member(Project $project, bool $canWrite = false): User
    {
        $user = User::factory()->create();
        $project->users()->attach($user->id, ['can_write' => $canWrite]);

        return $user;
    }

    /**
     * Alle Aufenthalts-Komponenten der geteilten Test-DB einschränken und aus den Tabs nehmen
     * (Rollback per Transaktion), dann eine in einem für alle sichtbaren Tab platzieren, die nur
     * die übergebenen Personen sehen.
     *
     * @param array<int, User> $allowedUsers
     */
    private function residencyComponentVisibleTo(array $allowedUsers): Component
    {
        Component::query()
            ->where('type', ProjectTabComponentEnum::ARTIST_RESIDENCIES->value)
            ->get()
            ->each(function (Component $component): void {
                $component->update([
                    'permission_type' => ProjectTabComponentPermissionEnum::PERMISSION_TYPE_SOME_SEE_SOME_EDIT->value,
                ]);
                $component->users()->detach();
                $component->departments()->detach();
                ComponentInTab::query()->where('component_id', $component->id)->delete();
                SidebarTabComponent::query()->where('component_id', $component->id)->delete();
                DisclosureComponents::query()->where('component_id', $component->id)->delete();
            });

        $component = Component::create([
            'name' => 'Aufenthalte ' . uniqid(),
            'type' => ProjectTabComponentEnum::ARTIST_RESIDENCIES->value,
            'data' => [],
            'special' => true,
            'permission_type' => ProjectTabComponentPermissionEnum::PERMISSION_TYPE_SOME_SEE_SOME_EDIT->value,
        ]);
        foreach ($allowedUsers as $user) {
            $component->users()->attach($user->id, ['can_write' => true]);
        }
        $tab = ProjectTab::factory()->create(['visible_for_all' => true]);
        ComponentInTab::create(['project_tab_id' => $tab->id, 'component_id' => $component->id, 'order' => 1]);

        return $component;
    }

    private function contactType(string $slug): CrmContactType
    {
        return CrmContactType::withTrashed()->firstOrCreate(
            ['slug' => $slug],
            ['name' => ucfirst($slug), 'is_system' => true, 'is_active' => true]
        );
    }

    /**
     * Künstler*innen-Typ mit einer offenen und einer vertraulichen Eigenschaft.
     *
     * @return array{0: CrmContactType, 1: CrmProperty, 2: CrmProperty, 3: CrmPropertyGroup}
     */
    private function artistTypeWithProperties(): array
    {
        $type = $this->contactType('artist');
        $openGroup = CrmPropertyGroup::query()->create([
            'name' => 'Offen ' . uniqid(), 'is_confidential' => false, 'sort_order' => 0, 'is_system' => false,
        ]);
        $secretGroup = CrmPropertyGroup::query()->create([
            'name' => 'Konditionen ' . uniqid(), 'is_confidential' => true, 'sort_order' => 1, 'is_system' => false,
        ]);
        $open = CrmProperty::query()->create([
            'crm_property_group_id' => $openGroup->id, 'name' => 'Agentur ' . uniqid(), 'type' => 'text',
            'is_system' => false, 'sort_order' => 0,
        ]);
        $secret = CrmProperty::query()->create([
            'crm_property_group_id' => $secretGroup->id, 'name' => 'Stundensatz ' . uniqid(), 'type' => 'text',
            'is_system' => false, 'sort_order' => 0,
        ]);
        $type->properties()->attach([
            $open->id => ['is_required' => false, 'sort_order' => 900],
            $secret->id => ['is_required' => false, 'sort_order' => 901],
        ]);

        return [$type, $open, $secret, $secretGroup];
    }

    private function contactWithValues(CrmContactType $type, array $values): CrmContact
    {
        $contact = CrmContact::query()->create([
            'crm_contact_type_id' => $type->id,
            'display_name' => 'Kontakt ' . uniqid(),
            'is_active' => true,
        ]);
        foreach ($values as $propertyId => $value) {
            CrmPropertyValue::query()->create([
                'crm_contact_id' => $contact->id,
                'crm_property_id' => $propertyId,
                'value' => $value,
            ]);
        }

        return $contact;
    }

    /**
     * @return array<string, mixed>
     */
    private function residencyPayload(Project $project, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Gast ' . uniqid(),
            'project_id' => $project->id,
            'cost_per_night' => 80,
            'daily_allowance' => 28,
            'days' => 2,
        ], $overrides);
    }

    // ---------- F5/F107: Tab-Payload ohne vertrauliche CRM-Werte ----------

    #[Test]
    public function residency_tab_hides_confidential_crm_values_from_project_members(): void
    {
        [$type, $open, $secret] = $this->artistTypeWithProperties();
        $contact = $this->contactWithValues($type, [$open->id => 'Agentur Nord', $secret->id => 'Satz-4711']);
        $project = Project::factory()->create();
        ArtistResidency::factory()->create(['project_id' => $project->id, 'artist_crm_contact_id' => $contact->id]);
        $reader = $this->member($project);
        $this->residencyComponentVisibleTo([$reader]);

        $response = $this->actingAs($reader)
            ->getJson(route('projects.tabs.artist-residencies', $project))
            ->assertOk();

        $this->assertStringNotContainsString('Satz-4711', $response->getContent());
        $this->assertStringContainsString('Agentur Nord', $response->getContent());
        $this->assertNotContains($secret->id, collect($response->json('artist_contact_type_properties'))->pluck('id'));
        $this->assertContains($open->id, collect($response->json('artist_contact_type_properties'))->pluck('id'));
    }

    #[Test]
    public function residency_tab_shows_confidential_crm_values_to_released_users(): void
    {
        [$type, $open, $secret, $secretGroup] = $this->artistTypeWithProperties();
        $contact = $this->contactWithValues($type, [$open->id => 'Agentur Nord', $secret->id => 'Satz-4711']);
        $project = Project::factory()->create();
        ArtistResidency::factory()->create(['project_id' => $project->id, 'artist_crm_contact_id' => $contact->id]);
        $released = $this->member($project);
        CrmPropertyGroupPermission::query()->create([
            'crm_property_group_id' => $secretGroup->id,
            'permissionable_type' => $released->getMorphClass(),
            'permissionable_id' => $released->id,
            'can_view' => true,
            'can_edit' => false,
        ]);
        $this->residencyComponentVisibleTo([$released]);

        $response = $this->actingAs($released)
            ->getJson(route('projects.tabs.artist-residencies', $project))
            ->assertOk();

        $residencyValues = collect($response->json('artist_residencies.0.artist_contact.property_values'));
        $this->assertSame('Satz-4711', $residencyValues->firstWhere('crm_property_id', $secret->id)['value'] ?? null);
        $listValues = collect($response->json('crm_artists'))->firstWhere('id', $contact->id)['property_values'];
        $this->assertContains($secret->id, collect($listValues)->pluck('crm_property_id'));
        $this->assertContains($secret->id, collect($response->json('artist_contact_type_properties'))->pluck('id'));
    }

    // ---------- F9: nur Künstler*innen-Kontakte verknüpfen ----------

    #[Test]
    public function residency_cannot_link_a_crm_contact_of_another_type(): void
    {
        $project = Project::factory()->create();
        $writer = $this->member($project, true);
        $freelancer = $this->contactWithValues($this->contactType('freelancer'), []);
        $hotel = $this->contactWithValues($this->contactType('test-plain'), []);

        $this->actingAs($writer)
            ->postJson(route('artist-residencies.store', $project), $this->residencyPayload($project, [
                'artist_crm_contact_id' => $freelancer->id,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('artist_crm_contact_id');
        $this->actingAs($writer)
            ->postJson(route('artist-residencies.store', $project), $this->residencyPayload($project, [
                'accommodation_crm_contact_id' => $hotel->id,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('accommodation_crm_contact_id');

        $this->assertDatabaseMissing('artist_residencies', ['artist_crm_contact_id' => $freelancer->id]);
    }

    #[Test]
    public function residency_can_link_an_artist_crm_contact(): void
    {
        $project = Project::factory()->create();
        $writer = $this->member($project, true);
        $artist = $this->contactWithValues($this->contactType('artist'), []);

        $this->actingAs($writer)
            ->postJson(route('artist-residencies.store', $project), $this->residencyPayload($project, [
                'artist_crm_contact_id' => $artist->id,
            ]))
            ->assertOk();

        $this->assertDatabaseHas('artist_residencies', [
            'project_id' => $project->id,
            'artist_crm_contact_id' => $artist->id,
        ]);
    }

    // ---------- F86: neue Künstler*in nur mit bearbeitbaren Eigenschaften ----------

    #[Test]
    public function new_artist_contact_from_a_residency_only_gets_editable_property_values(): void
    {
        [, $open, $secret] = $this->artistTypeWithProperties();
        $project = Project::factory()->create();
        $writer = $this->member($project, true);
        $name = 'Neue Kuenstlerin ' . uniqid();

        $this->actingAs($writer)
            ->postJson(route('artist-residencies.store', $project), $this->residencyPayload($project, [
                'name' => $name,
                'crm_property_values' => [$open->id => 'Agentur Sued', $secret->id => 'Satz-9999'],
            ]))
            ->assertOk();

        $contact = CrmContact::query()->where('display_name', $name)->firstOrFail();
        $values = $contact->propertyValues()->pluck('value', 'crm_property_id');
        $this->assertSame('Agentur Sued', $values->get($open->id));
        $this->assertFalse($values->has($secret->id));
    }

    #[Test]
    public function new_artist_contact_from_a_residency_keeps_confidential_values_for_crm_managers(): void
    {
        [, $open, $secret] = $this->artistTypeWithProperties();
        $project = Project::factory()->create();
        $manager = $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $project->users()->attach($manager->id, ['can_write' => true]);
        $name = 'Neue Kuenstlerin ' . uniqid();

        $this->postJson(route('artist-residencies.store', $project), $this->residencyPayload($project, [
            'name' => $name,
            'crm_property_values' => [$open->id => 'Agentur Sued', $secret->id => 'Satz-9999'],
        ]))->assertOk();

        $values = CrmContact::query()->where('display_name', $name)->firstOrFail()
            ->propertyValues()->pluck('value', 'crm_property_id');
        $this->assertSame('Satz-9999', $values->get($secret->id));
    }

    // ---------- F40: Exporte nur bei sichtbarer Komponente ----------

    #[Test]
    public function residency_exports_require_the_residency_component_to_be_visible(): void
    {
        Excel::fake();
        $project = Project::factory()->create();
        ArtistResidency::factory()->create(['project_id' => $project->id]);
        $excluded = $this->member($project);
        $allowed = $this->member($project);
        $this->residencyComponentVisibleTo([$allowed]);

        $this->actingAs($excluded);
        $this->get(route('artist-residencies.export-excel', [$project, 'de']))->assertForbidden();
        $this->post(route('artist-residencies.export-pdf', [$project, 'de']))->assertForbidden();
        $this->post(route('artist-residencies.export-per-diem-pdf', [$project, 'de']))->assertForbidden();

        $this->actingAs($allowed);
        $this->get(route('artist-residencies.export-excel', [$project, 'de']))->assertOk();
    }

    // ---------- F10: private Listen nicht im Projektverlauf ----------

    #[Test]
    public function private_checklists_and_their_tasks_stay_out_of_the_project_history(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member($project, true);
        $viewer = $this->member($project);
        $private = Checklist::factory()->create([
            'project_id' => $project->id, 'user_id' => $owner->id, 'private' => true, 'name' => 'Personalgespraeche',
        ]);
        $hiddenTab = ProjectTab::factory()->create(['visible_for_all' => false]);
        $inHiddenTab = Checklist::factory()->create([
            'project_id' => $project->id, 'user_id' => $owner->id, 'private' => false,
            'tab_id' => $hiddenTab->id, 'name' => 'Geheimer Tab Liste',
        ]);

        $this->actingAs($owner);
        $this->post(route('tasks.store'), ['checklist_id' => $private->id, 'name' => 'Abmahnung vorbereiten'])
            ->assertRedirect();
        $this->post(route('tasks.store'), ['checklist_id' => $inHiddenTab->id, 'name' => 'Tab Aufgabe'])
            ->assertRedirect();
        $task = $private->tasks()->firstOrFail();
        $this->delete(route('tasks.destroy', $task))->assertRedirect();

        $history = $this->actingAs($viewer)->getJson(route('projects.history', $project))->assertOk()->getContent();
        foreach (['Personalgespraeche', 'Abmahnung vorbereiten', 'Geheimer Tab Liste', 'Tab Aufgabe'] as $secret) {
            $this->assertStringNotContainsString($secret, $history);
        }
    }

    #[Test]
    public function public_checklist_tasks_are_still_logged_in_the_project_history(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member($project, true);
        $viewer = $this->member($project);
        $checklist = Checklist::factory()->create([
            'project_id' => $project->id, 'user_id' => $owner->id, 'private' => false, 'name' => 'Technikliste',
        ]);

        $this->actingAs($owner)
            ->post(route('tasks.store'), ['checklist_id' => $checklist->id, 'name' => 'Licht einrichten'])
            ->assertRedirect();

        $history = $this->actingAs($viewer)->getJson(route('projects.history', $project))->assertOk()->getContent();
        $this->assertStringContainsString('Licht einrichten', $history);
        $this->assertStringContainsString('Technikliste', $history);
    }

    // ---------- F11: Vertrag hakt nur eigene Aufgaben ab ----------

    #[Test]
    public function saving_a_contract_only_changes_the_done_flag_of_its_own_tasks(): void
    {
        $creator = User::factory()->create();
        $contract = Contract::factory()->create(['creator_id' => $creator->id]);
        $ownTask = Task::factory()->create(['contract_id' => $contract->id, 'checklist_id' => null, 'done' => false]);
        $foreignTask = Task::factory()->create(['done' => false]);

        $this->actingAs($creator)
            ->patch(route('contracts.update', $contract), [
                'project_id' => $contract->project_id,
                'tasks' => [
                    ['id' => $ownTask->id, 'done' => true],
                    ['id' => $foreignTask->id, 'done' => true],
                ],
            ])
            ->assertRedirect();

        $this->assertTrue((bool) $ownTask->fresh()->done);
        $this->assertFalse((bool) $foreignTask->fresh()->done);
    }

    // ---------- F49: Lese-Teammitglieder bauen Listen nicht um ----------

    #[Test]
    public function read_only_team_members_cannot_rewrite_or_delete_project_checklist_tasks(): void
    {
        $project = Project::factory()->create();
        $reader = $this->member($project);
        $checklist = Checklist::factory()->create(['project_id' => $project->id, 'private' => false]);
        $task = Task::factory()->create(['checklist_id' => $checklist->id, 'name' => 'Original', 'done' => false]);

        $this->actingAs($reader);
        $this->patch(route('tasks.update', $task), [
            'id' => $task->id, 'name' => 'Umgeschrieben', 'checklist_id' => $checklist->id, 'users' => [],
        ])->assertForbidden();
        $this->delete(route('tasks.destroy', $task))->assertForbidden();
        $this->put(route('tasks.order'), ['checklistTasks' => [['id' => $task->id, 'order' => 5]]])
            ->assertForbidden();
        $this->patch(route('checklists.update', $checklist), [
            'private' => true, 'assigned_user_ids' => [$reader->id],
        ])->assertForbidden();
        $this->post(route('checklists.duplicate', $checklist))->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'name' => 'Original']);
        $this->assertFalse((bool) $checklist->fresh()->private);

        // Abhaken bleibt dem Team erlaubt.
        $this->patch(route('tasks.done', $task))->assertRedirect();
        $this->assertTrue((bool) $task->fresh()->done);
    }

    #[Test]
    public function writing_team_members_can_still_edit_and_delete_project_checklist_tasks(): void
    {
        $project = Project::factory()->create();
        $writer = $this->member($project, true);
        $checklist = Checklist::factory()->create(['project_id' => $project->id, 'private' => false]);
        $task = Task::factory()->create(['checklist_id' => $checklist->id, 'name' => 'Original']);
        $other = Task::factory()->create(['checklist_id' => $checklist->id]);

        $this->actingAs($writer);
        $this->patch(route('tasks.update', $task), [
            'id' => $task->id, 'name' => 'Neu', 'checklist_id' => $checklist->id, 'users' => [],
        ])->assertRedirect();
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'name' => 'Neu']);
        $this->patch(route('checklists.update', $checklist), ['name' => 'Umbenannt'])->assertRedirect();
        $this->assertSame('Umbenannt', $checklist->fresh()->name);
        $this->delete(route('tasks.destroy', $other))->assertRedirect();
        $this->assertDatabaseMissing('tasks', ['id' => $other->id]);
    }

    // ---------- F77: nur sichtbare Verträge verknüpfen ----------

    #[Test]
    public function document_request_editors_cannot_link_contracts_they_cannot_view(): void
    {
        $editor = $this->actingAsUserWith(PermissionEnum::DOCUMENT_REQUEST_EDIT->value);
        $request = DocumentRequest::factory()->create(['requester_id' => $editor->id, 'requested_id' => null]);
        $foreign = Contract::factory()->create(['creator_id' => User::factory()->create()->id]);

        $this->post(route('document-requests.link-contract', $request), ['contract_id' => $foreign->id])
            ->assertForbidden();
        $this->patch(route('document-requests.update', $request), [
            'contract_id' => $foreign->id, 'status' => DocumentRequest::STATUS_OPEN,
        ])->assertForbidden();

        $this->assertNull($request->fresh()->contract_id);
    }

    #[Test]
    public function document_request_editors_can_link_their_own_contracts(): void
    {
        $editor = $this->actingAsUserWith(PermissionEnum::DOCUMENT_REQUEST_EDIT->value);
        $request = DocumentRequest::factory()->create(['requester_id' => $editor->id, 'requested_id' => null]);
        $own = Contract::factory()->create(['creator_id' => $editor->id]);

        $this->post(route('document-requests.link-contract', $request), ['contract_id' => $own->id])
            ->assertRedirect();

        $this->assertSame($own->id, (int) $request->fresh()->contract_id);
    }

    // ---------- F83: Vertrag nur in Projekte mit Recht verschieben ----------

    #[Test]
    public function contracts_cannot_be_moved_into_projects_without_rights(): void
    {
        $creator = User::factory()->create();
        $contract = Contract::factory()->create(['creator_id' => $creator->id]);
        $foreign = Project::factory()->create();

        $this->actingAs($creator)
            ->patch(route('contracts.update', $contract), ['project_id' => $foreign->id])
            ->assertForbidden();

        $this->assertNotSame($foreign->id, (int) $contract->fresh()->project_id);
    }

    #[Test]
    public function contracts_can_be_moved_into_projects_the_user_may_write(): void
    {
        $creator = User::factory()->create();
        $contract = Contract::factory()->create(['creator_id' => $creator->id]);
        $target = Project::factory()->create();
        $target->users()->attach($creator->id, ['can_write' => true]);

        $this->actingAs($creator)
            ->patch(route('contracts.update', $contract), ['project_id' => $target->id])
            ->assertRedirect();

        $this->assertSame($target->id, (int) $contract->fresh()->project_id);
    }

    // ---------- F84: Neu zuweisen nur mit Projektsicht oder als Ersteller:in ----------

    #[Test]
    public function editors_cannot_assign_requests_of_invisible_projects_to_themselves(): void
    {
        $project = Project::factory()->create();
        $request = DocumentRequest::factory()->create([
            'requester_id' => User::factory()->create()->id,
            'requested_id' => User::factory()->create()->id,
            'project_id' => $project->id,
        ]);
        $editor = $this->actingAsUserWith(PermissionEnum::DOCUMENT_REQUEST_EDIT->value);

        $this->patch(route('document-requests.update', $request), ['requested_id' => $editor->id])
            ->assertForbidden();

        $this->assertNotSame($editor->id, (int) $request->fresh()->requested_id);
    }

    #[Test]
    public function requesters_and_project_viewers_can_still_reassign_requests(): void
    {
        $project = Project::factory()->create();
        $requester = $this->actingAsUserWith(PermissionEnum::DOCUMENT_REQUEST_EDIT->value);
        $request = DocumentRequest::factory()->create([
            'requester_id' => $requester->id,
            'requested_id' => null,
            'project_id' => $project->id,
        ]);
        $first = User::factory()->create();

        $this->patch(route('document-requests.update', $request), ['requested_id' => $first->id])
            ->assertRedirect();
        $this->assertSame($first->id, (int) $request->fresh()->requested_id);

        $viewer = $this->member($project);
        $this->actingAsUserWith(PermissionEnum::DOCUMENT_REQUEST_EDIT->value, $viewer);
        $this->patch(route('document-requests.update', $request), ['requested_id' => $viewer->id])
            ->assertRedirect();
        $this->assertSame($viewer->id, (int) $request->fresh()->requested_id);
    }
}
