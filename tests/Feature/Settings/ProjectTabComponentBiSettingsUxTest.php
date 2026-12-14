<?php

namespace Tests\Feature\Settings;

use Artwork\Modules\BusinessIntelligence\Models\BiAudienceCategory;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\Models\ProjectTabSidebarTab;
use Artwork\Modules\Project\Models\SidebarTabComponent;
use Artwork\Modules\Project\Services\ComponentUsageService;
use Artwork\Modules\User\Models\User;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Projekt-Einstellungen, Reiter Tab-Einstellungen, Komponenten und BI-Felder: geschützter Standard-Tab,
 * Komponenten-CRUD mit sichtbaren Fehlern, Verwendungszahlen und BI-Felder mit Projekt-Einstellungsrecht.
 */
final class ProjectTabComponentBiSettingsUxTest extends FeatureTestCase
{
    /**
     * @param array<string, mixed> $attributes
     */
    private function createComponent(array $attributes = []): Component
    {
        return Component::factory()->create(array_merge([
            'type' => 'TextField',
            'data' => [],
            'special' => false,
            'sidebar_enabled' => true,
        ], $attributes));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createBiField(array $attributes = []): Component
    {
        return $this->createComponent(array_merge(['is_bi_field' => true, 'bi_order' => 1], $attributes));
    }

    /**
     * Ausgangslage mit genau einem Standard-Tab, unabhängig vom Bestand der Test-Datenbank.
     */
    private function createDefaultTab(string $name = 'Standard-Reiter'): ProjectTab
    {
        ProjectTab::query()->update(['default' => false]);

        return ProjectTab::factory()->create(['name' => $name, 'default' => true, 'order' => 1]);
    }

    private function defaultTabCount(): int
    {
        return ProjectTab::query()->where('default', true)->count();
    }

    // ---------- Tab-Einstellungen: Standard-Tab ----------

    #[Test]
    public function the_default_tab_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $default = $this->createDefaultTab();

        $this->from(route('tab.index'))
            ->delete(route('tab.destroy', $default))
            ->assertRedirect(route('tab.index'))
            ->assertSessionHasErrors('tab');

        $this->assertDatabaseHas('project_tabs', ['id' => $default->id, 'default' => true]);
    }

    #[Test]
    public function a_tab_that_is_not_the_default_can_be_deleted(): void
    {
        $this->actingAsAdmin();
        $default = $this->createDefaultTab();
        $other = ProjectTab::factory()->create(['default' => false]);

        $this->delete(route('tab.destroy', $other))->assertOk();

        $this->assertDatabaseMissing('project_tabs', ['id' => $other->id]);
        $this->assertDatabaseHas('project_tabs', ['id' => $default->id, 'default' => true]);
    }

    #[Test]
    public function setting_another_tab_as_default_leaves_exactly_one_default(): void
    {
        $this->actingAsAdmin();
        $old = $this->createDefaultTab();
        $new = ProjectTab::factory()->create(['default' => false]);

        $this->patch(route('tab.update.default', $new))->assertOk();

        $this->assertTrue((bool) $new->refresh()->default);
        $this->assertFalse((bool) $old->refresh()->default);
        $this->assertSame(1, $this->defaultTabCount());

        // Der bisherige Standard ist danach löschbar, der neue geschützt
        $this->delete(route('tab.destroy', $old))->assertOk();
        $this->delete(route('tab.destroy', $new))->assertSessionHasErrors('tab');
    }

    #[Test]
    public function setting_the_default_tab_again_keeps_it_as_default(): void
    {
        $this->actingAsAdmin();
        $default = $this->createDefaultTab();

        $this->patch(route('tab.update.default', $default))->assertOk();

        $this->assertTrue((bool) $default->refresh()->default);
        $this->assertSame(1, $this->defaultTabCount());
    }

    #[Test]
    public function the_first_tab_becomes_the_default_and_later_tabs_do_not(): void
    {
        $this->actingAsAdmin();
        ProjectTab::query()->update(['default' => false]);

        $this->post(route('tab.store'), ['name' => 'Erster Reiter UX', 'visible_for_all' => true])->assertOk();
        $this->post(route('tab.store'), ['name' => 'Zweiter Reiter UX', 'visible_for_all' => true])->assertOk();

        $this->assertTrue((bool) ProjectTab::query()->where('name', 'Erster Reiter UX')->firstOrFail()->default);
        $this->assertFalse((bool) ProjectTab::query()->where('name', 'Zweiter Reiter UX')->firstOrFail()->default);
        $this->assertSame(1, $this->defaultTabCount());
    }

    #[Test]
    public function the_cleanup_migration_keeps_the_first_of_several_defaults(): void
    {
        ProjectTab::query()->update(['default' => false]);
        $lowestOrder = (int) ProjectTab::query()->min('order');
        $first = ProjectTab::factory()->create(['default' => true, 'order' => $lowestOrder - 2]);
        $second = ProjectTab::factory()->create(['default' => true, 'order' => $lowestOrder - 1]);

        $this->runDefaultTabMigration();

        $this->assertTrue((bool) $first->refresh()->default);
        $this->assertFalse((bool) $second->refresh()->default);
        $this->assertSame(1, $this->defaultTabCount());
    }

    #[Test]
    public function the_cleanup_migration_makes_the_first_tab_the_default_when_there_is_none(): void
    {
        ProjectTab::query()->update(['default' => false]);
        $lowestOrder = (int) ProjectTab::query()->min('order');
        $first = ProjectTab::factory()->create(['default' => false, 'order' => $lowestOrder - 1]);

        $this->runDefaultTabMigration();

        $this->assertTrue((bool) $first->refresh()->default);
        $this->assertSame(1, $this->defaultTabCount());
    }

    private function runDefaultTabMigration(): void
    {
        $migration = require database_path('migrations/2026_12_11_150001_ensure_single_default_project_tab.php');
        $migration->up();
    }

    // ---------- Tab-Einstellungen: Dialog und Reihenfolge ----------

    #[Test]
    public function storing_a_tab_without_its_fields_reports_field_errors(): void
    {
        $this->actingAsAdmin();

        $this->post(route('tab.store'), [])->assertSessionHasErrors(['name', 'visible_for_all']);
    }

    #[Test]
    public function a_second_tab_with_the_same_name_is_rejected(): void
    {
        $this->actingAsAdmin();
        $existing = ProjectTab::factory()->create(['name' => 'Technik UX']);
        $other = ProjectTab::factory()->create(['name' => 'Verträge UX']);

        $this->post(route('tab.store'), ['name' => ' technik ux ', 'visible_for_all' => true])
            ->assertSessionHasErrors('name');
        $this->assertSame(1, ProjectTab::query()->where('name', 'Technik UX')->count());

        $this->patch(route('tab.update', $other), ['name' => 'Technik UX', 'visible_for_all' => true])
            ->assertSessionHasErrors('name');
        $this->assertSame('Verträge UX', $other->refresh()->name);

        // Unveränderter Name bleibt speicherbar, auch in anderer Schreibweise
        $this->patch(route('tab.update', $existing), ['name' => 'TECHNIK UX', 'visible_for_all' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame('TECHNIK UX', $existing->refresh()->name);
    }

    #[Test]
    public function tabs_with_an_already_duplicated_name_stay_editable(): void
    {
        $this->actingAsAdmin();
        $first = ProjectTab::factory()->create(['name' => 'Doppelt UX', 'visible_for_all' => true]);
        ProjectTab::factory()->create(['name' => 'Doppelt UX']);

        $this->patch(route('tab.update', $first), ['name' => 'Doppelt UX', 'visible_for_all' => false])
            ->assertSessionHasNoErrors();

        $this->assertFalse((bool) $first->refresh()->visible_for_all);
    }

    #[Test]
    public function reordering_tabs_saves_the_given_order_and_validates_the_list(): void
    {
        $this->actingAsAdmin();
        $a = ProjectTab::factory()->create(['order' => 1]);
        $b = ProjectTab::factory()->create(['order' => 2]);

        $this->post(route('tab.reorder'), ['components' => [['id' => $b->id], ['id' => $a->id]]])->assertOk();

        $this->assertSame(1, (int) $b->refresh()->order);
        $this->assertSame(2, (int) $a->refresh()->order);

        $this->post(route('tab.reorder'), [])->assertSessionHasErrors('components');
        $this->post(route('tab.reorder'), ['components' => [['name' => 'ohne ID']]])
            ->assertSessionHasErrors('components.0.id');
    }

    #[Test]
    public function the_tab_settings_page_delivers_the_default_flag(): void
    {
        $this->actingAsAdmin();
        $default = $this->createDefaultTab('Standard-Reiter UX');

        $this->get(route('tab.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/ProjectTab/Index')
                ->where('tabs', fn ($tabs) => collect($tabs)
                    ->where('id', $default->id)
                    ->where('default', true)
                    ->count() === 1 && collect($tabs)->where('default', true)->count() === 1));
    }

    // ---------- Komponenten ----------

    #[Test]
    public function storing_a_component_without_name_and_type_reports_field_errors(): void
    {
        $this->actingAsAdmin();

        $this->post(route('component.store'), [])->assertSessionHasErrors(['name', 'type']);
        $this->post(route('component.store'), ['name' => 'Ohne Typ UX', 'type' => 'GibtEsNicht'])
            ->assertSessionHasErrors('type');
        $this->post(route('component.store'), [
            'name' => 'Falsches Recht UX',
            'type' => 'TextField',
            'permission_type' => 'jeder',
        ])->assertSessionHasErrors('permission_type');

        $this->assertDatabaseMissing('components', ['name' => 'Ohne Typ UX']);
        $this->assertDatabaseMissing('components', ['name' => 'Falsches Recht UX']);
    }

    #[Test]
    public function a_component_is_stored_with_only_name_and_type(): void
    {
        $this->actingAsAdmin();

        $this->post(route('component.store'), ['name' => 'Nur Name UX', 'type' => 'TextField'])->assertOk();

        $component = Component::query()->where('name', 'Nur Name UX')->firstOrFail();
        $this->assertSame([], $component->data);
        $this->assertNull($component->permission_type);
        $this->assertFalse((bool) $component->special);
    }

    #[Test]
    public function people_and_teams_without_a_write_flag_do_not_break_storing_and_updating(): void
    {
        $this->actingAsAdmin();
        $user = User::factory()->create();

        $this->post(route('component.store'), [
            'name' => 'Mit Person UX',
            'type' => 'TextField',
            'permission_type' => 'allSeeSomeEdit',
            'users' => [['user_id' => $user->id]],
        ])->assertOk();

        $component = Component::query()->where('name', 'Mit Person UX')->firstOrFail();
        $this->assertSame([$user->id], $component->users()->pluck('users.id')->all());

        $this->patch(route('component.update', $component), [
            'name' => 'Mit Person UX 2',
            'users' => [['user_id' => $user->id]],
        ])->assertOk();

        $this->assertSame('Mit Person UX 2', $component->refresh()->name);
        $this->assertSame([$user->id], $component->users()->pluck('users.id')->all());
    }

    #[Test]
    public function updating_a_component_reports_field_errors_and_keeps_the_old_values(): void
    {
        $this->actingAsAdmin();
        $component = $this->createComponent(['name' => 'Bleibt UX']);

        $this->patch(route('component.update', $component), ['name' => ''])->assertSessionHasErrors('name');
        $this->patch(route('component.update', $component), ['name' => str_repeat('x', 256)])
            ->assertSessionHasErrors('name');
        $this->patch(route('component.update', $component), [
            'name' => 'Neu UX',
            'users' => [['can_write' => true]],
        ])->assertSessionHasErrors('users.0.user_id');

        $this->assertSame('Bleibt UX', $component->refresh()->name);
    }

    #[Test]
    public function a_component_can_be_created_renamed_and_deleted(): void
    {
        $this->actingAsAdmin();

        $this->post(route('component.store'), [
            'name' => 'Spielort UX',
            'type' => 'TextField',
            'data' => ['label' => 'Ort', 'placeholder' => ''],
            'permission_type' => 'allSeeAndEdit',
        ])->assertOk();
        $component = Component::query()->where('name', 'Spielort UX')->firstOrFail();
        $this->assertSame('Ort', $component->data['label']);

        $this->patch(route('component.update', $component), [
            'name' => 'Spielstätte UX',
            'data' => ['label' => 'Stätte'],
            'permission_type' => 'allSeeAndEdit',
        ])->assertOk();
        $this->assertSame('Spielstätte UX', $component->refresh()->name);
        $this->assertSame('Stätte', $component->data['label']);

        $this->delete(route('component.destroy', $component))->assertOk();
        $this->assertDatabaseMissing('components', ['id' => $component->id]);
    }

    #[Test]
    public function system_components_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $system = $this->createComponent(['name' => 'System UX', 'type' => 'CalendarTab', 'special' => true]);

        $this->from(route('component.index'))
            ->delete(route('component.destroy', $system))
            ->assertRedirect(route('component.index'))
            ->assertSessionHasErrors('component');

        $this->assertDatabaseHas('components', ['id' => $system->id]);
    }

    #[Test]
    public function the_component_page_delivers_the_usages_of_every_component(): void
    {
        $this->actingAsAdmin();
        ComponentUsageService::clearCache();
        $used = $this->createComponent(['name' => 'Verwendet UX']);
        $unused = $this->createComponent(['name' => 'Unbenutzt UX']);
        $tabA = ProjectTab::factory()->create(['name' => 'Reiter A UX']);
        $tabB = ProjectTab::factory()->create(['name' => 'Reiter B UX']);
        ComponentInTab::query()->create(['project_tab_id' => $tabA->id, 'component_id' => $used->id, 'order' => 1]);
        ComponentInTab::query()->create(['project_tab_id' => $tabB->id, 'component_id' => $used->id, 'order' => 1]);
        $sidebar = ProjectTabSidebarTab::query()->create([
            'project_tab_id' => $tabB->id,
            'name' => 'Leiste UX',
            'order' => 1,
        ]);
        SidebarTabComponent::query()->create([
            'project_tab_sidebar_id' => $sidebar->id,
            'component_id' => $used->id,
            'order' => 1,
        ]);

        $this->get(route('component.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/ComponentManagement/Index')
                ->has('componentUsages.' . $used->id, 3)
                ->where('componentUsages.' . $used->id, fn ($usages) => collect($usages)
                    ->pluck('tab')->sort()->values()->all() === ['Reiter A UX', 'Reiter B UX', 'Reiter B UX']
                    && collect($usages)->pluck('sidebar')->filter()->values()->all() === ['Leiste UX'])
                ->missing('componentUsages.' . $unused->id));

        // Nach dem Löschen eines Tabs sinkt die Verwendung
        $this->delete(route('tab.destroy', $tabA))->assertOk();
        $this->get(route('component.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('componentUsages.' . $used->id, 2));
    }

    #[Test]
    public function component_settings_stay_closed_without_the_project_settings_permission(): void
    {
        $this->actingAs(User::factory()->create());
        $component = $this->createComponent();

        $this->get(route('component.index'))->assertForbidden();
        $this->post(route('component.store'), ['name' => 'Fremd UX', 'type' => 'TextField'])->assertForbidden();
        $this->delete(route('component.destroy', $component))->assertForbidden();
        $this->patch(route('tab.update.default', ProjectTab::factory()->create()))->assertForbidden();
    }

    // ---------- BI-Felder ----------

    #[Test]
    public function the_project_settings_permission_opens_the_bi_field_settings(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);
        $field = $this->createBiField(['name' => 'Sparte UX']);

        $this->get(route('bi.settings.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/BiSettings/Index')
                ->where('biFields', fn ($fields) => collect($fields)->contains('id', $field->id))
                ->has('fieldUsages')
                ->has('setup'));

        $this->getJson(route('bi.audience-categories.index'))->assertOk();
        $this->getJson(route('bi.settings.show', $field))->assertOk()->assertJsonPath('name', 'Sparte UX');
    }

    #[Test]
    public function the_project_settings_permission_is_enough_to_maintain_bi_fields(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $this->post(route('bi.settings.store'), ['name' => 'Förderart UX', 'type' => 'DropDown'])
            ->assertSessionHasNoErrors()
            ->assertRedirect()
            ->assertSessionHas('success');
        $field = Component::query()->where('name', 'Förderart UX')->firstOrFail();
        $this->assertTrue((bool) $field->is_bi_field);
        $this->assertSame([], $field->data);

        $this->patch(route('bi.settings.update', $field), ['name' => 'Förderung UX'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertSame('Förderung UX', $field->refresh()->name);

        $second = $this->createBiField(['name' => 'Zweites UX', 'bi_order' => 99]);
        $this->post(route('bi.settings.update-order'), ['ordered_ids' => [$second->id, $field->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, (int) $second->refresh()->bi_order);
        $this->assertSame(2, (int) $field->refresh()->bi_order);

        $this->delete(route('bi.settings.destroy', $field))->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('components', ['id' => $field->id]);
    }

    #[Test]
    public function the_project_settings_permission_is_enough_to_maintain_audience_categories(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $id = $this->postJson(route('bi.audience-categories.store'), [
            'name' => 'Schulklassen UX',
            'pricing_type' => 'reduced',
        ])->assertCreated()->json('id');

        $this->patchJson(route('bi.audience-categories.update', $id), ['is_active' => false])->assertOk();
        $this->assertFalse((bool) BiAudienceCategory::query()->findOrFail($id)->is_active);

        $listed = collect($this->getJson(route('bi.audience-categories.index'))->assertOk()->json())
            ->firstWhere('id', $id);
        $this->assertSame(0, $listed['values_count']);

        $this->deleteJson(route('bi.audience-categories.destroy', $id))->assertNoContent();
    }

    #[Test]
    public function the_tool_settings_permission_still_opens_the_bi_field_settings(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);
        $field = $this->createBiField();

        $this->get(route('bi.settings.index'))->assertOk();
        $this->getJson(route('bi.settings.show', $field))->assertOk();
        $this->post(route('bi.settings.store'), ['name' => 'Tool UX', 'type' => 'TextField'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    #[Test]
    public function bi_field_settings_are_forbidden_without_either_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_VIEW->value]);
        $field = $this->createBiField(['name' => 'Gesperrt UX']);

        $this->get(route('bi.settings.index'))->assertForbidden();
        $this->getJson(route('bi.settings.show', $field))->assertForbidden();
        $this->getJson(route('bi.audience-categories.index'))->assertForbidden();
        $this->post(route('bi.settings.store'), ['name' => 'Fremd UX', 'type' => 'TextField'])->assertForbidden();
        $this->patch(route('bi.settings.update', $field), ['name' => 'Gekapert UX'])->assertForbidden();
        $this->post(route('bi.settings.update-order'), ['ordered_ids' => [$field->id]])->assertForbidden();
        $this->delete(route('bi.settings.destroy', $field))->assertForbidden();

        $this->assertSame('Gesperrt UX', $field->refresh()->name);
        $this->assertDatabaseMissing('components', ['name' => 'Fremd UX']);
    }

    #[Test]
    public function guests_are_sent_to_the_login_from_the_bi_field_settings(): void
    {
        $this->get(route('bi.settings.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function storing_a_bi_field_reports_field_errors(): void
    {
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $this->post(route('bi.settings.store'), [])->assertSessionHasErrors(['name', 'type']);
        // Nur einfache, exportierbare Feldtypen
        $this->post(route('bi.settings.store'), ['name' => 'Kalender UX', 'type' => 'CalendarTab'])
            ->assertSessionHasErrors('type');
        $this->post(route('bi.settings.store'), [
            'name' => 'Kaputte Person UX',
            'type' => 'TextField',
            'users' => [['can_write' => true]],
        ])->assertSessionHasErrors('users.0.user_id');

        $this->assertDatabaseMissing('components', ['name' => 'Kalender UX']);
        $this->assertDatabaseMissing('components', ['name' => 'Kaputte Person UX']);
    }

    #[Test]
    public function the_bi_field_dialog_only_loads_bi_fields(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);
        $tabComponent = $this->createComponent(['is_bi_field' => false]);

        $this->getJson(route('bi.settings.show', $tabComponent))->assertNotFound();
    }
}
