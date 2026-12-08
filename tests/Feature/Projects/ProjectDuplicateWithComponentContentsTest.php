<?php

namespace Tests\Feature\Projects;

use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectComponentCrmContact;
use Artwork\Modules\Project\Models\ProjectComponentValue;
use Artwork\Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Projekt duplizieren in zwei Modi: nur Stammdaten (wie bisher) oder zusätzlich mit den Inhalten der Komponenten.
 * Spezialkomponenten und unbestätigte Einträge von Externen werden nie kopiert.
 */
final class ProjectDuplicateWithComponentContentsTest extends FeatureTestCase
{
    private function makeComponent(ProjectTabComponentEnum $type, bool $special = false): Component
    {
        return Component::create([
            'name' => $type->value . ' ' . uniqid(),
            'type' => $type->value,
            'data' => ['label' => $type->value],
            'special' => $special,
            'permission_type' => 'allSeeAndEdit',
        ]);
    }

    private function copyOf(string $name): Project
    {
        return Project::query()->where('name', __('(Copy)') . ' ' . $name)->sole();
    }

    #[Test]
    public function the_default_mode_copies_no_component_contents(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create(['name' => 'Faust']);
        $textField = $this->makeComponent(ProjectTabComponentEnum::TEXT_FIELD);
        ProjectComponentValue::query()->create([
            'project_id' => $project->id,
            'component_id' => $textField->id,
            'data' => ['text' => 'Regie: Müller'],
        ]);

        $this->post(route('projects.duplicate', $project))->assertRedirect();

        $copy = $this->copyOf('Faust');
        $this->assertDatabaseMissing('project_component_values', [
            'project_id' => $copy->id,
            'component_id' => $textField->id,
        ]);
    }

    #[Test]
    public function the_contents_mode_copies_the_values_of_custom_components(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create(['name' => 'Hamlet']);
        $values = [
            [ProjectTabComponentEnum::TEXT_FIELD, ['text' => 'Regie: Müller']],
            [ProjectTabComponentEnum::TEXT_AREA, ['text' => "Zeile 1\nZeile 2"]],
            [ProjectTabComponentEnum::CHECKBOX, ['checked' => true]],
            [ProjectTabComponentEnum::DROPDOWN, ['selected' => 'Großes Haus']],
            [ProjectTabComponentEnum::CHECKBOX_LIST, ['selected' => ['A', 'B']]],
            [ProjectTabComponentEnum::LINK, ['text' => 'https://example.org']],
            [ProjectTabComponentEnum::LINK_LIST, ['links' => [['label' => 'Plan', 'url' => 'https://example.org/plan']]]],
        ];
        $componentIds = [];
        foreach ($values as [$type, $data]) {
            $component = $this->makeComponent($type);
            $componentIds[$component->id] = $data;
            ProjectComponentValue::query()->create([
                'project_id' => $project->id,
                'component_id' => $component->id,
                'data' => $data,
            ]);
        }

        $this->post(route('projects.duplicate', $project), ['with_component_contents' => true])->assertRedirect();

        $copy = $this->copyOf('Hamlet');
        foreach ($componentIds as $componentId => $data) {
            $copied = ProjectComponentValue::query()
                ->where('project_id', $copy->id)
                ->where('component_id', $componentId)
                ->sole();
            $this->assertSame($data, $copied->data);
        }
        // Quelle bleibt unverändert
        $this->assertSame(count($values), ProjectComponentValue::query()->where('project_id', $project->id)->count());
    }

    #[Test]
    public function special_components_are_not_copied(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create(['name' => 'Woyzeck']);
        $special = $this->makeComponent(ProjectTabComponentEnum::TEXT_FIELD, special: true);
        $documents = $this->makeComponent(ProjectTabComponentEnum::PROJECT_DOCUMENTS);
        foreach ([$special, $documents] as $component) {
            ProjectComponentValue::query()->create([
                'project_id' => $project->id,
                'component_id' => $component->id,
                'data' => ['text' => 'darf nicht mit'],
            ]);
        }

        $this->post(route('projects.duplicate', $project), ['with_component_contents' => true])->assertRedirect();

        $copy = $this->copyOf('Woyzeck');
        $this->assertSame(0, ProjectComponentValue::query()->where('project_id', $copy->id)->count());
    }

    #[Test]
    public function reviewed_crm_contact_list_entries_are_copied_but_unreviewed_ones_are_not(): void
    {
        $admin = $this->actingAsAdmin();
        $project = Project::factory()->create(['name' => 'Nathan']);
        $list = $this->makeComponent(ProjectTabComponentEnum::CRM_CONTACT_LIST);
        $reviewedContact = CrmContact::factory()->create();
        $unreviewedContact = CrmContact::factory()->create();
        ProjectComponentCrmContact::query()->create([
            'project_id' => $project->id,
            'component_id' => $list->id,
            'crm_contact_id' => $reviewedContact->id,
            'roles' => ['Technik'],
            'is_artist' => false,
            'reviewed_at' => now(),
        ]);
        ProjectComponentCrmContact::query()->create([
            'project_id' => $project->id,
            'component_id' => $list->id,
            'crm_contact_id' => $unreviewedContact->id,
            'is_artist' => false,
            'reviewed_at' => null,
        ]);

        $this->post(route('projects.duplicate', $project), ['with_component_contents' => true])->assertRedirect();

        $copy = $this->copyOf('Nathan');
        $copiedEntries = ProjectComponentCrmContact::query()->where('project_id', $copy->id)->get();
        $this->assertCount(1, $copiedEntries);
        $this->assertSame($reviewedContact->id, (int) $copiedEntries->first()->crm_contact_id);
        $this->assertSame(['Technik'], $copiedEntries->first()->roles);
        $this->assertSame($admin->id, (int) $copiedEntries->first()->created_by_user_id);
        $this->assertNotNull($copiedEntries->first()->reviewed_at);
    }

    #[Test]
    public function the_contents_mode_keeps_the_authorization_of_the_default_mode(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = Project::factory()->create(['name' => 'Nur Mitglied']);
        $project->users()->attach($user->id, ['can_write' => true]);

        $this->postJson(route('projects.duplicate', $project), ['with_component_contents' => true])->assertForbidden();

        $this->assertDatabaseMissing('projects', ['name' => __('(Copy)') . ' Nur Mitglied']);
    }
}
