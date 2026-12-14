<?php

namespace Tests\Feature\Settings;

use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Inventory\Models\InventoryTagGroup;
use Artwork\Modules\MaterialSet\Models\MaterialSet;
use Artwork\Modules\MaterialSet\Models\MaterialSetItem;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Inventar-Einstellungen, Reiter Tags, Material-Sets und Artikelstatus: Ziehen zwischen Gruppen,
 * Regel für eingeschränkte Tags, Verwendungszahlen, Löschen und übersetzte Rückmeldungen.
 */
final class InventoryTagSetStatusSettingsUxTest extends FeatureTestCase
{
    private function actingAsSettingsUser(): User
    {
        return $this->actingAsUserWith([PermissionEnum::INVENTORY_SETTINGS->value]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function tag(array $attributes = []): InventoryTag
    {
        return InventoryTag::factory()->create(array_merge(['color' => '#112233'], $attributes));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tagsFromIndex(): array
    {
        $tags = [];
        $this->get(route('settings.inventory-tags.index'))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$tags): void {
                $page->component('InventorySetting/TagGroupIndex');
                $tags = collect($page->toArray()['props']['tags'])->keyBy('id')->all();
            });

        return $tags;
    }

    // --- Tags: Ziehen -----------------------------------------------------------------------

    #[Test]
    public function a_tag_is_moved_to_another_group_and_sorted_there(): void
    {
        $this->actingAsSettingsUser();
        $light = InventoryTagGroup::factory()->create(['position' => 1]);
        $sound = InventoryTagGroup::factory()->create(['position' => 2]);
        $moved = $this->tag(['inventory_tag_group_id' => $light->id, 'position' => 1]);
        $stays = $this->tag(['inventory_tag_group_id' => $light->id, 'position' => 2]);
        $first = $this->tag(['inventory_tag_group_id' => $sound->id, 'position' => 1]);
        $second = $this->tag(['inventory_tag_group_id' => $sound->id, 'position' => 2]);

        $this->post(route('settings.inventory-tags.move'), [
            'tag_id' => $moved->id,
            'inventory_tag_group_id' => $sound->id,
            'ordered_ids' => [$first->id, $moved->id, $second->id],
        ])->assertOk()->assertSessionHasNoErrors();

        $this->assertSame($sound->id, $moved->fresh()->inventory_tag_group_id);
        $this->assertSame(
            [$first->id, $moved->id, $second->id],
            InventoryTag::query()
                ->where('inventory_tag_group_id', $sound->id)
                ->orderBy('position')
                ->pluck('id')
                ->all()
        );
        $this->assertSame($light->id, $stays->fresh()->inventory_tag_group_id);
    }

    #[Test]
    public function a_tag_is_sorted_within_its_group(): void
    {
        $this->actingAsSettingsUser();
        $group = InventoryTagGroup::factory()->create();
        $first = $this->tag(['inventory_tag_group_id' => $group->id, 'position' => 1]);
        $second = $this->tag(['inventory_tag_group_id' => $group->id, 'position' => 2]);
        $third = $this->tag(['inventory_tag_group_id' => $group->id, 'position' => 3]);

        $this->post(route('settings.inventory-tags.move'), [
            'tag_id' => $third->id,
            'inventory_tag_group_id' => $group->id,
            'ordered_ids' => [$third->id, $first->id, $second->id],
        ])->assertOk();

        $this->assertSame(1, (int) $third->fresh()->position);
        $this->assertSame(2, (int) $first->fresh()->position);
        $this->assertSame(3, (int) $second->fresh()->position);
    }

    #[Test]
    public function a_tag_can_be_moved_out_of_its_group(): void
    {
        $this->actingAsSettingsUser();
        $group = InventoryTagGroup::factory()->create();
        $ungrouped = $this->tag(['inventory_tag_group_id' => null, 'position' => 1]);
        $moved = $this->tag(['inventory_tag_group_id' => $group->id, 'position' => 1]);

        $this->post(route('settings.inventory-tags.move'), [
            'tag_id' => $moved->id,
            'inventory_tag_group_id' => null,
            'ordered_ids' => [$moved->id, $ungrouped->id],
        ])->assertOk()->assertSessionHasNoErrors();

        $this->assertNull($moved->fresh()->inventory_tag_group_id);
        $this->assertSame(1, (int) $moved->fresh()->position);
        $this->assertSame(2, (int) $ungrouped->fresh()->position);
    }

    #[Test]
    public function moving_a_tag_leaves_tags_of_other_groups_untouched(): void
    {
        $this->actingAsSettingsUser();
        $target = InventoryTagGroup::factory()->create();
        $other = InventoryTagGroup::factory()->create();
        $moved = $this->tag(['inventory_tag_group_id' => null, 'position' => 1]);
        $foreign = $this->tag(['inventory_tag_group_id' => $other->id, 'position' => 7]);

        $this->post(route('settings.inventory-tags.move'), [
            'tag_id' => $moved->id,
            'inventory_tag_group_id' => $target->id,
            'ordered_ids' => [$foreign->id, $moved->id],
        ])->assertOk();

        $this->assertSame($target->id, $moved->fresh()->inventory_tag_group_id);
        $this->assertSame($other->id, $foreign->fresh()->inventory_tag_group_id);
        $this->assertSame(7, (int) $foreign->fresh()->position);
    }

    #[Test]
    public function moving_a_tag_validates_its_input_without_server_error(): void
    {
        $this->actingAsSettingsUser();
        $group = InventoryTagGroup::factory()->create();
        $tag = $this->tag(['inventory_tag_group_id' => $group->id, 'position' => 1]);
        $other = $this->tag(['inventory_tag_group_id' => $group->id, 'position' => 2]);

        $this->post(route('settings.inventory-tags.move'), [])
            ->assertSessionHasErrors(['tag_id', 'ordered_ids']);

        $this->post(route('settings.inventory-tags.move'), [
            'tag_id' => $tag->id,
            'inventory_tag_group_id' => 99999999,
            'ordered_ids' => [$tag->id],
        ])->assertSessionHasErrors('inventory_tag_group_id');

        $this->post(route('settings.inventory-tags.move'), [
            'tag_id' => $tag->id,
            'inventory_tag_group_id' => $group->id,
            'ordered_ids' => [$other->id],
        ])->assertSessionHasErrors('ordered_ids');

        $this->assertSame(1, (int) $tag->fresh()->position);
        $this->assertSame(2, (int) $other->fresh()->position);
    }

    #[Test]
    public function moving_a_tag_requires_the_inventory_settings_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::SET_CREATE_EDIT->value]);
        $group = InventoryTagGroup::factory()->create();
        $tag = $this->tag(['inventory_tag_group_id' => null, 'position' => 4]);

        $this->post(route('settings.inventory-tags.move'), [
            'tag_id' => $tag->id,
            'inventory_tag_group_id' => $group->id,
            'ordered_ids' => [$tag->id],
        ])->assertForbidden();

        $this->assertNull($tag->fresh()->inventory_tag_group_id);
        $this->assertSame(4, (int) $tag->fresh()->position);
    }

    // --- Tags: eingeschränkt ohne Berechtigte ----------------------------------------------

    #[Test]
    public function a_restricted_tag_without_permitted_users_or_departments_is_rejected(): void
    {
        $this->actingAsSettingsUser();

        $this->post(route('settings.inventory-tags.store'), [
            'name' => 'Nur Werkstatt',
            'color' => '#123456',
            'has_restricted_permissions' => true,
            'user_ids' => [],
            'department_ids' => [],
        ])->assertSessionHasErrors('user_ids');

        $this->assertDatabaseMissing('inventory_tags', ['name' => 'Nur Werkstatt']);
    }

    #[Test]
    public function a_restricted_tag_with_a_permitted_department_is_accepted(): void
    {
        $this->actingAsSettingsUser();
        $department = Department::factory()->create();

        $this->post(route('settings.inventory-tags.store'), [
            'name' => 'Nur Werkstatt',
            'color' => '#123456',
            'has_restricted_permissions' => true,
            'department_ids' => [$department->id],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $tag = InventoryTag::query()->where('name', 'Nur Werkstatt')->sole();
        $this->assertSame([$department->id], $tag->allowedDepartments->pluck('id')->all());
    }

    #[Test]
    public function an_existing_tag_cannot_be_restricted_without_permitted_users(): void
    {
        $this->actingAsSettingsUser();
        $tag = $this->tag(['name' => 'Offen']);

        $this->patch(route('settings.inventory-tags.update', $tag), [
            'id' => $tag->id,
            'name' => 'Offen',
            'color' => '#112233',
            'has_restricted_permissions' => true,
        ])->assertSessionHasErrors('user_ids');

        $this->assertFalse($tag->fresh()->has_restricted_permissions);
    }

    #[Test]
    public function existing_restricted_tags_without_permitted_users_stay_as_they_are_and_are_listed(): void
    {
        $this->actingAsSettingsUser();
        $tag = $this->tag(['has_restricted_permissions' => true]);

        $listed = $this->tagsFromIndex()[$tag->id];

        $this->assertTrue($listed['has_restricted_permissions']);
        $this->assertSame([], $listed['allowed_users']);
        $this->assertSame([], $listed['allowed_departments']);
        $this->assertTrue($tag->fresh()->has_restricted_permissions);
    }

    // --- Tags: Felder, Dubletten, Verwendung, Löschen --------------------------------------

    #[Test]
    public function storing_a_tag_without_fields_returns_validation_errors(): void
    {
        $this->actingAsSettingsUser();

        $this->post(route('settings.inventory-tags.store'), [])
            ->assertSessionHasErrors(['name', 'color']);

        $tag = $this->tag();
        $this->patch(route('settings.inventory-tags.update', $tag), [])
            ->assertSessionHasErrors(['id', 'name', 'color']);
    }

    #[Test]
    public function a_tag_is_stored_with_defaults_when_optional_fields_are_missing(): void
    {
        $this->actingAsSettingsUser();

        $this->post(route('settings.inventory-tags.store'), ['name' => 'Minimal', 'color' => '#abcdef'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $tag = InventoryTag::query()->where('name', 'Minimal')->sole();
        $this->assertFalse($tag->has_restricted_permissions);
        $this->assertNull($tag->inventory_tag_group_id);
        $this->assertSame('restricted_edit', $tag->permission_mode);
    }

    #[Test]
    public function tag_names_must_be_unique_but_existing_duplicates_stay_editable(): void
    {
        $this->actingAsSettingsUser();
        $first = $this->tag(['name' => 'Leihgabe']);
        $twin = $this->tag(['name' => 'Leihgabe']);
        $other = $this->tag(['name' => 'Fundus']);

        $this->post(route('settings.inventory-tags.store'), ['name' => 'Leihgabe', 'color' => '#000000'])
            ->assertSessionHasErrors('name');

        $this->patch(route('settings.inventory-tags.update', $other), [
            'id' => $other->id,
            'name' => 'Leihgabe',
            'color' => '#000000',
        ])->assertSessionHasErrors('name');
        $this->assertSame('Fundus', $other->fresh()->name);

        $this->patch(route('settings.inventory-tags.update', $twin), [
            'id' => $twin->id,
            'name' => 'Leihgabe',
            'color' => '#445566',
        ])->assertSessionHasNoErrors();
        $this->assertSame('#445566', $twin->fresh()->color);
        $this->assertSame('Leihgabe', $first->fresh()->name);
    }

    #[Test]
    public function tag_group_names_must_be_unique(): void
    {
        $this->actingAsSettingsUser();
        $light = InventoryTagGroup::factory()->create(['name' => 'Licht']);
        $sound = InventoryTagGroup::factory()->create(['name' => 'Ton']);

        $this->post(route('settings.inventory-tag-groups.store'), ['name' => 'Licht'])
            ->assertSessionHasErrors('name');

        $this->put(route('settings.inventory-tag-groups.update', $sound), ['id' => $sound->id, 'name' => 'Licht'])
            ->assertSessionHasErrors('name');

        $this->put(route('settings.inventory-tag-groups.update', $light), ['id' => $light->id, 'name' => 'Licht'])
            ->assertSessionHasNoErrors();
    }

    #[Test]
    public function the_tag_list_counts_the_articles_of_each_tag(): void
    {
        $this->actingAsSettingsUser();
        $used = $this->tag();
        $unused = $this->tag();
        $articles = InventoryArticle::factory()->count(3)->create();
        $used->articles()->attach($articles->pluck('id')->all());
        $articles->last()->delete();

        $tags = $this->tagsFromIndex();

        $this->assertSame(2, $tags[$used->id]['articles_count']);
        $this->assertSame(0, $tags[$unused->id]['articles_count']);
    }

    #[Test]
    public function deleting_a_tag_group_keeps_its_tags_in_order_behind_the_ungrouped_tags(): void
    {
        $this->actingAsSettingsUser();
        $group = InventoryTagGroup::factory()->create();
        $maxUngrouped = (int) InventoryTag::query()->whereNull('inventory_tag_group_id')->max('position');
        $ungrouped = $this->tag(['inventory_tag_group_id' => null, 'position' => $maxUngrouped + 1]);
        $second = $this->tag(['inventory_tag_group_id' => $group->id, 'position' => 2]);
        $first = $this->tag(['inventory_tag_group_id' => $group->id, 'position' => 1]);

        $this->delete(route('settings.inventory-tag-groups.destroy', $group))
            ->assertOk()
            ->assertSessionHas('success', __('Tag group deleted'));

        $this->assertModelMissing($group);
        $this->assertNull($first->fresh()->inventory_tag_group_id);
        $this->assertNull($second->fresh()->inventory_tag_group_id);
        $this->assertSame($maxUngrouped + 1, (int) $ungrouped->fresh()->position);
        $this->assertSame($maxUngrouped + 2, (int) $first->fresh()->position);
        $this->assertSame($maxUngrouped + 3, (int) $second->fresh()->position);
    }

    #[Test]
    public function deleting_a_tag_removes_it_from_its_articles_and_reports_success(): void
    {
        $this->actingAsSettingsUser();
        $tag = $this->tag();
        $article = InventoryArticle::factory()->create();
        $tag->articles()->attach($article->id);

        $this->delete(route('settings.inventory-tags.destroy', $tag))
            ->assertOk()
            ->assertSessionHas('success', __('Tag deleted'));

        $this->assertModelMissing($tag);
        $this->assertModelExists($article);
        $this->assertDatabaseMissing('inventory_article_inventory_tag', ['inventory_tag_id' => $tag->id]);
    }

    // --- Material-Sets ----------------------------------------------------------------------

    #[Test]
    public function the_material_set_list_delivers_item_count_and_total_quantity(): void
    {
        $this->actingAsUserWith([PermissionEnum::SET_CREATE_EDIT->value]);
        $set = MaterialSet::factory()->create(['name' => 'Lichtset']);
        MaterialSetItem::factory()->create(['material_set_id' => $set->id, 'quantity' => 2]);
        MaterialSetItem::factory()->create(['material_set_id' => $set->id, 'quantity' => 5]);
        $empty = MaterialSet::factory()->create(['name' => 'Leer']);

        $this->get(route('material-sets.index'))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use ($set, $empty): void {
                $sets = collect($page->toArray()['props']['materialSets'])->keyBy('id');

                $this->assertSame(2, $sets[$set->id]['items_count']);
                $this->assertSame(7, (int) $sets[$set->id]['items_quantity']);
                $this->assertSame(0, $sets[$empty->id]['items_count']);
                $this->assertSame(0, (int) $sets[$empty->id]['items_quantity']);
            });
    }

    #[Test]
    public function a_material_set_is_deleted_with_its_items_but_the_articles_stay(): void
    {
        $this->actingAsUserWith([PermissionEnum::SET_DELETE->value]);
        $set = MaterialSet::factory()->create();
        $item = MaterialSetItem::factory()->create(['material_set_id' => $set->id, 'quantity' => 3]);
        $articleId = $item->inventory_article_id;

        $this->delete(route('material-sets.destroy', $set))
            ->assertOk()
            ->assertSessionHas('success', __('Material set deleted'));

        $this->assertModelMissing($set);
        $this->assertModelMissing($item);
        $this->assertDatabaseHas('inventory_articles', ['id' => $articleId, 'deleted_at' => null]);
    }

    #[Test]
    public function deleting_a_material_set_requires_the_delete_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::SET_CREATE_EDIT->value]);
        $set = MaterialSet::factory()->create();

        $this->delete(route('material-sets.destroy', $set))->assertForbidden();

        $this->assertModelExists($set);
    }

    #[Test]
    public function storing_a_material_set_without_fields_returns_validation_errors(): void
    {
        $this->actingAsUserWith([PermissionEnum::SET_CREATE_EDIT->value]);

        $this->post(route('material-sets.store'), [])
            ->assertSessionHasErrors(['name', 'items']);

        $article = InventoryArticle::factory()->create();
        $this->post(route('material-sets.store'), [
            'name' => 'Tonset',
            'items' => [['id' => $article->id, 'quantity' => 2]],
        ])->assertOk()->assertSessionHas('success', __('Material set created'));

        $set = MaterialSet::query()->where('name', 'Tonset')->sole();
        $this->assertNull($set->description);
        $this->assertSame(1, $set->items()->count());
    }

    // --- Artikelstatus ----------------------------------------------------------------------

    #[Test]
    public function status_feedback_is_flashed_in_the_language_of_the_user(): void
    {
        $user = $this->actingAsSettingsUser();
        $user->forceFill(['language' => 'de'])->save();
        $first = InventoryArticleStatus::factory()->create(['color' => '#000000', 'order' => 0]);
        $second = InventoryArticleStatus::factory()->create(['color' => '#000000', 'order' => 1]);

        $this->post(route('inventory.article-status.reorder'), ['ids' => [$second->id, $first->id]])
            ->assertRedirect()
            ->assertSessionHas('success', 'Reihenfolge gespeichert');

        $response = $this->put(route('inventory.article-status.update', $first), [
            'name' => 'In Reparatur',
            'color' => '#ff0000',
        ])->assertRedirect();

        $response->assertSessionHas('success', __('Status saved', [], 'de'));
        $this->assertNotSame('Status updated successfully.', session('success'));
    }

    #[Test]
    public function a_status_update_validates_fields_and_unique_names_without_server_error(): void
    {
        $this->actingAsSettingsUser();
        $status = InventoryArticleStatus::factory()->create(['name' => 'Defekt A', 'color' => '#000000']);
        InventoryArticleStatus::factory()->create(['name' => 'Verliehen A', 'color' => '#000000']);

        $this->put(route('inventory.article-status.update', $status), [])
            ->assertSessionHasErrors(['name', 'color']);

        $this->put(route('inventory.article-status.update', $status), [
            'name' => 'Verliehen A',
            'color' => '#000000',
        ])->assertSessionHasErrors('name');

        $this->put(route('inventory.article-status.update', $status), [
            'name' => 'Defekt A',
            'color' => 'rot',
        ])->assertSessionHasErrors('color');

        $this->post(route('inventory.article-status.reorder'), [])
            ->assertSessionHasErrors('ids');

        $this->assertSame('Defekt A', $status->fresh()->name);
    }

    #[Test]
    public function the_status_list_counts_articles_with_stock_in_each_status(): void
    {
        $this->actingAsSettingsUser();
        $status = InventoryArticleStatus::factory()->create(['color' => '#000000', 'order' => 90]);
        $unused = InventoryArticleStatus::factory()->create(['color' => '#000000', 'order' => 91]);

        $withStock = InventoryArticle::factory()->create(['is_detailed_quantity' => false]);
        $withStock->statusValues()->attach($status->id, ['value' => 3]);
        $withoutStock = InventoryArticle::factory()->create(['is_detailed_quantity' => false]);
        $withoutStock->statusValues()->attach($status->id, ['value' => 0]);
        $trashed = InventoryArticle::factory()->create(['is_detailed_quantity' => false]);
        $trashed->statusValues()->attach($status->id, ['value' => 5]);
        $trashed->delete();

        $detailed = InventoryArticle::factory()->create(['is_detailed_quantity' => true]);
        InventoryDetailedQuantityArticle::factory()->count(2)->create([
            'inventory_article_id' => $detailed->id,
            'inventory_article_status_id' => $status->id,
        ]);

        $this->get(route('inventory-management.settings.status'))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use ($status, $unused): void {
                $statuses = collect($page->toArray()['props']['statuses'])->keyBy('id');

                $this->assertSame(2, $statuses[$status->id]['articles_count']);
                $this->assertSame(0, $statuses[$unused->id]['articles_count']);
            });
    }

    #[Test]
    public function status_settings_require_the_inventory_settings_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::SET_DELETE->value]);
        $status = InventoryArticleStatus::factory()->create(['name' => 'Bleibt', 'color' => '#000000']);

        $this->get(route('inventory-management.settings.status'))->assertForbidden();
        $this->put(route('inventory.article-status.update', $status), ['name' => 'Neu', 'color' => '#ffffff'])
            ->assertForbidden();
        $this->post(route('inventory.article-status.reorder'), ['ids' => [$status->id]])->assertForbidden();

        $this->assertSame('Bleibt', $status->fresh()->name);
    }
}
