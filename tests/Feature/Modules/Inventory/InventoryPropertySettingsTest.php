<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleFilterPreset;
use Artwork\Modules\Inventory\Models\InventoryArticleFilterState;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Models\InventoryUserFilter;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Eigenschaften-Einstellungen (12/2026): Liste ohne Seitenumbruch, Anlegen mit Zuordnung, strengere
 * Regeln für Namen, Typ und Schalter, Umbenennen von Auswahlwerten samt Artikelwerten und das
 * Aufräumen hochgeladener Dateien beim Löschen.
 */
final class InventoryPropertySettingsTest extends FeatureTestCase
{
    private InventoryCategory $category;
    private InventorySubCategory $subCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
        $this->category = InventoryCategory::factory()->create(['name' => 'Licht']);
        $this->subCategory = InventorySubCategory::factory()->create([
            'name' => 'Traversen',
            'inventory_category_id' => $this->category->id,
        ]);
    }

    #[Test]
    public function the_page_delivers_every_property_with_type_lock_and_selection_usage(): void
    {
        $color = $this->property('Farbe', ['type' => 'selection', 'select_values' => ['Rot', 'Blau']]);
        $empty = $this->property('Leer');
        $unchecked = $this->property('Geprüft', ['type' => 'checkbox']);
        InventoryArticleProperties::factory()->count(55)->create();

        $this->setValue($this->article(), $color->id, 'Rot');
        $this->setValue($this->article(), $color->id, 'Rot');
        $this->setValue($this->article(), $color->id, 'Blau');
        $this->setValue($this->article(), $empty->id, '');
        $this->setValue($this->article(), $unchecked->id, '0');
        $trashed = $this->article();
        $this->setValue($trashed, $color->id, 'Blau');
        $trashed->delete();

        $response = $this->get(route('inventory-management.settings.properties'));

        $response->assertOk();
        $props = $response->viewData('page')['props'];
        $this->assertGreaterThanOrEqual(58, count($props['properties']));
        $this->assertContains($color->id, $props['typeLockedIds']);
        $this->assertNotContains($empty->id, $props['typeLockedIds']);
        $this->assertNotContains($unchecked->id, $props['typeLockedIds']);
        $usage = json_decode(json_encode($props['selectionValueUsage']), true);
        $this->assertEquals(['Rot' => 2, 'Blau' => 1], $usage[$color->id]);
    }

    #[Test]
    public function a_new_property_goes_to_the_end_and_is_assigned_right_away(): void
    {
        $this->property('Vorhanden', ['order' => 7]);
        $other = InventoryCategory::factory()->create(['name' => 'Ton']);
        $inCategory = $this->article();
        $inSub = $this->article($this->subCategory);
        $elsewhere = InventoryArticle::factory()->create(['inventory_category_id' => $other->id]);

        $this->post(route('inventory-management.settings.properties.create'), $this->payload([
            'name' => 'Tragkraft',
            'category_ids' => [$this->category->id],
            'sub_category_ids' => [],
        ]))->assertOk();

        $property = InventoryArticleProperties::query()->where('name', 'Tragkraft')->sole();
        $this->assertSame(8, $property->order);
        $this->assertSame([$property->id], $this->category->fresh()->properties->modelKeys());
        $this->assertSame('', $this->value($inCategory, $property->id));
        $this->assertSame('', $this->value($inSub, $property->id));
        $this->assertNull($this->value($elsewhere, $property->id));
    }

    #[Test]
    public function a_new_property_can_be_limited_to_single_sub_categories(): void
    {
        $inCategory = $this->article();
        $inSub = $this->article($this->subCategory);

        $this->post(route('inventory-management.settings.properties.create'), $this->payload([
            'name' => 'Länge',
            'sub_category_ids' => [$this->subCategory->id],
        ]))->assertOk();

        $property = InventoryArticleProperties::query()->where('name', 'Länge')->sole();
        $this->assertSame([], $this->category->fresh()->properties->modelKeys());
        $this->assertSame([$property->id], $this->subCategory->fresh()->properties->modelKeys());
        $this->assertNull($this->value($inCategory, $property->id));
        $this->assertSame('', $this->value($inSub, $property->id));
    }

    #[Test]
    public function only_the_offered_types_can_be_created(): void
    {
        foreach (['room', 'manufacturer', 'irgendwas', ''] as $type) {
            $this->post(
                route('inventory-management.settings.properties.create'),
                $this->payload(['name' => 'Typ ' . $type, 'type' => $type])
            )->assertSessionHasErrors('type');
        }

        $this->assertDatabaseMissing('inventory_article_properties', ['name' => 'Typ room']);
    }

    #[Test]
    public function names_are_unique_but_duplicates_from_before_stay_editable(): void
    {
        $first = $this->property('Gewicht');
        $second = $this->property('Gewicht');

        $this->post(route('inventory-management.settings.properties.create'), $this->payload(['name' => ' gewicht ']))
            ->assertSessionHasErrors('name');

        // Übrige Felder eines Altbestand-Duplikats bleiben änderbar
        $this->patch($this->updateRoute($second), $this->payload(['id' => $second->id, 'name' => 'Gewicht', 'show_in_list' => true]))
            ->assertOk();
        $this->assertTrue($second->fresh()->show_in_list);

        // Ein anderer Name darf keinem bestehenden gleichen
        $third = $this->property('Länge');
        $this->patch($this->updateRoute($third), $this->payload(['id' => $third->id, 'name' => 'Gewicht']))
            ->assertSessionHasErrors('name');
        $this->assertSame('Gewicht', $first->fresh()->name);
        $this->assertSame('Länge', $third->fresh()->name);
    }

    #[Test]
    public function a_selection_needs_distinct_values_and_empty_ones_are_dropped(): void
    {
        $route = route('inventory-management.settings.properties.create');

        $this->post($route, $this->payload(['name' => 'Ohne', 'type' => 'selection', 'select_values' => ['', '  ']]))
            ->assertSessionHasErrors('select_values');
        $this->post($route, $this->payload(['name' => 'Doppelt', 'type' => 'selection', 'select_values' => ['Rot', 'rot']]))
            ->assertSessionHasErrors();
        $this->assertDatabaseMissing('inventory_article_properties', ['name' => 'Doppelt']);

        $this->post($route, $this->payload([
            'name' => 'Farbe',
            'type' => 'selection',
            'select_values' => [' Rot ', '', 'Blau'],
        ]))->assertOk();

        $this->assertSame(
            ['Rot', 'Blau'],
            InventoryArticleProperties::query()->where('name', 'Farbe')->sole()->select_values
        );
    }

    #[Test]
    public function other_types_carry_no_value_list_and_files_are_never_filterable(): void
    {
        $this->post(route('inventory-management.settings.properties.create'), $this->payload([
            'name' => 'Plan',
            'type' => 'file',
            'is_filterable' => true,
            'select_values' => ['Rest', 'einer Auswahl'],
        ]))->assertOk();

        $property = InventoryArticleProperties::query()->where('name', 'Plan')->sole();
        $this->assertFalse($property->is_filterable);
        $this->assertNull($property->select_values);
    }

    #[Test]
    public function cross_article_and_individual_value_exclude_each_other(): void
    {
        $this->post(route('inventory-management.settings.properties.create'), $this->payload([
            'name' => 'Widerspruch',
            'across_articles' => true,
            'individual_value' => true,
        ]))->assertSessionHasErrors('individual_value');

        $this->assertDatabaseMissing('inventory_article_properties', ['name' => 'Widerspruch']);
    }

    #[Test]
    public function the_request_cannot_make_a_property_undeletable_or_set_its_order(): void
    {
        $this->post(route('inventory-management.settings.properties.create'), $this->payload([
            'name' => 'Normal',
            'is_deletable' => false,
            'order' => 0,
        ]))->assertOk();

        $property = InventoryArticleProperties::query()->where('name', 'Normal')->sole();
        $this->assertTrue($property->fresh()->is_deletable);
        $this->assertGreaterThan(0, $property->order);
    }

    #[Test]
    public function the_type_is_fixed_once_values_exist_even_in_the_trash(): void
    {
        $free = $this->property('Frei');
        $filled = $this->property('Gefüllt');
        $trashedOnly = $this->property('Papierkorb');
        $this->setValue($this->article(), $free->id, '');
        $this->setValue($this->article(), $filled->id, '12');
        $trashed = $this->article();
        $this->setValue($trashed, $trashedOnly->id, '3');
        $trashed->delete();

        $this->patch($this->updateRoute($free), $this->payload(['id' => $free->id, 'name' => 'Frei', 'type' => 'date']))
            ->assertOk();
        $this->assertSame('date', $free->fresh()->type);

        foreach ([$filled, $trashedOnly] as $property) {
            $this->patch(
                $this->updateRoute($property),
                $this->payload(['id' => $property->id, 'name' => $property->name, 'type' => 'date'])
            )->assertSessionHasErrors('type');
            $this->assertSame('text', $property->fresh()->type);
        }

        // Ohne Typwechsel bleibt alles andere änderbar
        $this->patch(
            $this->updateRoute($filled),
            $this->payload(['id' => $filled->id, 'name' => 'Gefüllt', 'type' => 'text', 'is_required' => true])
        )->assertOk();
        $this->assertTrue($filled->fresh()->is_required);
    }

    #[Test]
    public function a_value_on_a_single_piece_fixes_the_type_too(): void
    {
        $serial = $this->property('Seriennummer');
        $article = $this->article(null, ['is_detailed_quantity' => true]);
        $piece = InventoryDetailedQuantityArticle::factory()->create(['inventory_article_id' => $article->id]);
        $this->setValue($piece, $serial->id, 'SN-1');

        $this->patch(
            $this->updateRoute($serial),
            $this->payload(['id' => $serial->id, 'name' => 'Seriennummer', 'type' => 'number'])
        )->assertSessionHasErrors('type');
    }

    #[Test]
    public function the_type_of_a_system_property_never_changes(): void
    {
        $room = $this->property('Raum', ['type' => 'room', 'is_deletable' => false]);

        $this->patch($this->updateRoute($room), $this->payload(['id' => $room->id, 'name' => 'Raum', 'type' => 'text']))
            ->assertSessionHasErrors('type');
        $this->patch($this->updateRoute($room), $this->payload(['id' => $room->id, 'name' => 'Standort', 'type' => 'room']))
            ->assertOk();

        $room->refresh();
        $this->assertSame('room', $room->type);
        $this->assertSame('Standort', $room->name);
    }

    #[Test]
    public function renaming_a_selection_value_takes_articles_pieces_and_category_defaults_along(): void
    {
        $color = $this->property('Farbe', ['type' => 'selection', 'select_values' => ['Rot', 'Blau', 'Grün']]);
        $other = $this->property('Lack', ['type' => 'selection', 'select_values' => ['Rot']]);
        $this->category->properties()->attach($color->id, ['value' => 'Rot', 'position' => 0]);
        $this->subCategory->properties()->attach($other->id, ['value' => 'Rot', 'position' => 0]);
        $categoryBefore = $this->category->fresh()->updated_at;

        $red = $this->article();
        $this->setValue($red, $color->id, 'Rot');
        $this->setValue($red, $other->id, 'Rot');
        $blue = $this->article();
        $this->setValue($blue, $color->id, 'Blau');
        $detailed = $this->article(null, ['is_detailed_quantity' => true]);
        $piece = InventoryDetailedQuantityArticle::factory()->create(['inventory_article_id' => $detailed->id]);
        $this->setValue($piece, $color->id, 'Rot');
        $trashed = $this->article();
        $this->setValue($trashed, $color->id, 'Rot');
        $trashed->delete();

        $this->travel(5)->seconds();
        $this->patch($this->updateRoute($color), $this->payload([
            'id' => $color->id,
            'name' => 'Farbe',
            'type' => 'selection',
            'select_values' => ['Dunkelrot', 'Blau', 'Grün'],
            'select_value_renames' => [['from' => 'Rot', 'to' => 'Dunkelrot']],
        ]))->assertOk();

        $this->assertSame(['Dunkelrot', 'Blau', 'Grün'], $color->fresh()->select_values);
        $this->assertSame('Dunkelrot', $this->value($red, $color->id));
        $this->assertSame('Dunkelrot', $this->value($piece, $color->id));
        $this->assertSame('Dunkelrot', $this->value($trashed, $color->id));
        $this->assertSame('Blau', $this->value($blue, $color->id));
        // Eine andere Eigenschaft mit demselben Wert bleibt unberührt
        $this->assertSame('Rot', $this->value($red, $other->id));
        $this->assertSame('Dunkelrot', $this->category->fresh()->properties->first()->pivot->value);
        $this->assertSame('Rot', $this->subCategory->fresh()->properties->first()->pivot->value);
        // Ein offener Entwurf im Kategorien-Editor merkt beim Speichern, dass sein Stand veraltet ist
        $this->assertTrue($this->category->fresh()->updated_at->gt($categoryBefore));
    }

    #[Test]
    public function two_values_can_swap_their_names(): void
    {
        $size = $this->property('Größe', ['type' => 'selection', 'select_values' => ['A', 'B']]);
        $first = $this->article();
        $this->setValue($first, $size->id, 'A');
        $second = $this->article();
        $this->setValue($second, $size->id, 'B');

        $this->patch($this->updateRoute($size), $this->payload([
            'id' => $size->id,
            'name' => 'Größe',
            'type' => 'selection',
            'select_values' => ['B', 'A'],
            'select_value_renames' => [['from' => 'A', 'to' => 'B'], ['from' => 'B', 'to' => 'A']],
        ]))->assertOk();

        $this->assertSame('B', $this->value($first, $size->id));
        $this->assertSame('A', $this->value($second, $size->id));
    }

    #[Test]
    public function renames_must_fit_the_old_and_the_new_list(): void
    {
        $color = $this->property('Farbe', ['type' => 'selection', 'select_values' => ['Rot', 'Blau']]);
        $article = $this->article();
        $this->setValue($article, $color->id, 'Rot');
        $base = ['id' => $color->id, 'name' => 'Farbe', 'type' => 'selection'];

        // Unbekannter Ausgangswert
        $this->patch($this->updateRoute($color), $this->payload($base + [
            'select_values' => ['Rot', 'Blau', 'Gelb'],
            'select_value_renames' => [['from' => 'Lila', 'to' => 'Gelb']],
        ]))->assertSessionHasErrors('select_values');

        // Zielwert steht nicht in der neuen Liste
        $this->patch($this->updateRoute($color), $this->payload($base + [
            'select_values' => ['Rot', 'Blau'],
            'select_value_renames' => [['from' => 'Rot', 'to' => 'Gelb']],
        ]))->assertSessionHasErrors('select_values');

        $this->assertSame(['Rot', 'Blau'], $color->fresh()->select_values);
        $this->assertSame('Rot', $this->value($article, $color->id));
    }

    #[Test]
    public function a_removed_selection_value_stays_on_the_articles(): void
    {
        $color = $this->property('Farbe', ['type' => 'selection', 'select_values' => ['Rot', 'Blau']]);
        $article = $this->article();
        $this->setValue($article, $color->id, 'Rot');

        $this->patch($this->updateRoute($color), $this->payload([
            'id' => $color->id,
            'name' => 'Farbe',
            'type' => 'selection',
            'select_values' => ['Blau'],
        ]))->assertOk();

        $this->assertSame(['Blau'], $color->fresh()->select_values);
        $this->assertSame('Rot', $this->value($article, $color->id));
    }

    #[Test]
    public function deleting_a_file_property_removes_its_uploads_unless_another_value_uses_them(): void
    {
        Storage::fake();
        $plan = $this->property('Plan', ['type' => 'file', 'is_deletable' => true]);
        $manual = $this->property('Anleitung', ['type' => 'file', 'is_deletable' => true]);
        $own = 'uploads/inventory-properties/11111111-1111-1111-1111-111111111111/plan.pdf';
        $shared = 'uploads/inventory-properties/22222222-2222-2222-2222-222222222222/beides.pdf';
        Storage::put($own, 'a');
        Storage::put($shared, 'b');
        Storage::put('uploads/fremd.txt', 'c');

        $article = $this->article();
        $this->setValue($article, $plan->id, $own);
        $second = $this->article();
        $this->setValue($second, $plan->id, $shared);
        $this->setValue($second, $manual->id, $shared);
        // Ein Wert, der wie ein Pfad nach oben aussieht, darf nichts löschen
        $third = $this->article();
        $this->setValue($third, $plan->id, 'uploads/inventory-properties/../fremd.txt');

        $this->delete(route('inventory-management.settings.properties.delete', $plan))->assertOk();

        $this->assertModelMissing($plan);
        Storage::assertMissing($own);
        Storage::assertExists($shared);
        Storage::assertExists('uploads/fremd.txt');
        $this->assertNull($this->value($article, $plan->id));
        $this->assertSame($shared, $this->value($second, $manual->id));
    }

    #[Test]
    public function the_order_is_saved_with_a_translated_message(): void
    {
        $first = $this->property('Eins');
        $second = $this->property('Zwei');

        $this->post(route('inventory-management.settings.properties.reorder'), [
            'ids' => [$second->id, $first->id],
            'start' => 0,
        ])->assertRedirect()->assertSessionHas('success', __('Property order saved.'));

        $this->assertSame(0, $second->fresh()->order);
        $this->assertSame(1, $first->fresh()->order);
    }

    #[Test]
    public function an_update_cannot_make_a_system_property_deletable_or_move_it(): void
    {
        $room = $this->property('Raum', ['type' => 'room', 'is_deletable' => false, 'order' => 3]);

        $this->patch($this->updateRoute($room), $this->payload([
            'id' => $room->id,
            'name' => 'Raum',
            'type' => 'room',
            'is_deletable' => true,
            'order' => 99,
        ]))->assertOk();

        $room->refresh();
        $this->assertFalse((bool) $room->is_deletable);
        $this->assertSame(3, $room->order);
    }

    #[Test]
    public function the_id_in_the_body_must_be_the_property_of_the_route(): void
    {
        $first = $this->property('Eins');
        $second = $this->property('Zwei');

        $this->patch($this->updateRoute($first), $this->payload(['id' => $second->id, 'name' => 'Eins']))
            ->assertSessionHasErrors('id');
    }

    #[Test]
    public function the_type_of_the_manufacturer_property_never_changes(): void
    {
        $manufacturer = $this->property('Hersteller', ['type' => 'manufacturer', 'is_deletable' => false]);

        $this->patch($this->updateRoute($manufacturer), $this->payload([
            'id' => $manufacturer->id,
            'name' => 'Hersteller',
            'type' => 'text',
        ]))->assertSessionHasErrors('type');

        $this->assertSame('manufacturer', $manufacturer->fresh()->type);
    }

    #[Test]
    public function a_type_change_clears_unchecked_boxes_and_category_defaults(): void
    {
        $checked = $this->property('Geprüft', ['type' => 'checkbox']);
        $this->category->properties()->attach($checked->id, ['value' => '1', 'position' => 0]);
        $this->subCategory->properties()->attach($checked->id, ['value' => '', 'position' => 0]);
        $categoryBefore = $this->category->fresh()->updated_at;
        $zero = $this->article();
        $this->setValue($zero, $checked->id, '0');
        $legacy = $this->article();
        $this->setValue($legacy, $checked->id, 'false');

        $this->travel(5)->seconds();
        $this->patch($this->updateRoute($checked), $this->payload([
            'id' => $checked->id,
            'name' => 'Geprüft',
            'type' => 'text',
        ]))->assertOk();

        $this->assertSame('text', $checked->fresh()->type);
        // Sonst stünde "0" als Text im Feld und der Typ ließe sich nie mehr zurückstellen
        $this->assertSame('', $this->value($zero, $checked->id));
        $this->assertSame('', $this->value($legacy, $checked->id));
        $this->assertSame('', $this->category->fresh()->properties->first()->pivot->value);
        $this->assertTrue($this->category->fresh()->updated_at->gt($categoryBefore));

        $this->patch($this->updateRoute($checked), $this->payload([
            'id' => $checked->id,
            'name' => 'Geprüft',
            'type' => 'checkbox',
        ]))->assertOk();
        $this->assertSame('checkbox', $checked->fresh()->type);
    }

    #[Test]
    public function saving_without_a_type_change_keeps_category_defaults(): void
    {
        $color = $this->property('Farbe', ['type' => 'selection', 'select_values' => ['Rot', 'Blau']]);
        $this->category->properties()->attach($color->id, ['value' => 'Rot', 'position' => 0]);

        $this->patch($this->updateRoute($color), $this->payload([
            'id' => $color->id,
            'name' => 'Farbe',
            'type' => 'selection',
            'select_values' => ['Rot', 'Blau'],
            'is_filterable' => true,
        ]))->assertOk();

        $this->assertSame('Rot', $this->category->fresh()->properties->first()->pivot->value);
    }

    #[Test]
    public function a_rename_matches_the_exact_value_only(): void
    {
        $part = $this->property('Teil', ['type' => 'selection', 'select_values' => ['Tür', 'Tur', 'rot']]);
        $door = $this->article();
        $this->setValue($door, $part->id, 'Tür');
        $tour = $this->article();
        $this->setValue($tour, $part->id, 'Tur');
        $upper = $this->article();
        $this->setValue($upper, $part->id, 'ROT');

        $this->patch($this->updateRoute($part), $this->payload([
            'id' => $part->id,
            'name' => 'Teil',
            'type' => 'selection',
            'select_values' => ['Tor', 'Tur', 'Rot'],
            'select_value_renames' => [['from' => 'Tür', 'to' => 'Tor'], ['from' => 'rot', 'to' => 'Rot']],
        ]))->assertOk();

        $this->assertSame('Tor', $this->value($door, $part->id));
        // Für die Kollation der Spalte sind "Tur" und "Tür" sowie "rot" und "ROT" gleich: sie bleiben trotzdem stehen
        $this->assertSame('Tur', $this->value($tour, $part->id));
        $this->assertSame('ROT', $this->value($upper, $part->id));
    }

    #[Test]
    public function a_rename_cannot_move_articles_onto_another_value_of_the_list(): void
    {
        $color = $this->property('Farbe', ['type' => 'selection', 'select_values' => ['Rot', 'Blau', 'Grün']]);
        $red = $this->article();
        $this->setValue($red, $color->id, 'Rot');
        $base = ['id' => $color->id, 'name' => 'Farbe', 'type' => 'selection'];

        // "Rot" bliebe in der Liste, seine Artikel hingen danach aber an "Blau"
        $this->patch($this->updateRoute($color), $this->payload($base + [
            'select_values' => ['Rot', 'Blau', 'Grün'],
            'select_value_renames' => [['from' => 'Rot', 'to' => 'Blau']],
        ]))->assertSessionHasErrors('select_values');

        // Zwei Werte auf denselben Namen
        $this->patch($this->updateRoute($color), $this->payload($base + [
            'select_values' => ['Gelb', 'Grün'],
            'select_value_renames' => [['from' => 'Rot', 'to' => 'Gelb'], ['from' => 'Blau', 'to' => 'Gelb']],
        ]))->assertSessionHasErrors('select_values');

        $this->assertSame('Rot', $this->value($red, $color->id));

        // Ein Wert übernimmt den Namen eines entfernten: das ist gewollt und zeigt das Formular an
        $this->patch($this->updateRoute($color), $this->payload($base + [
            'select_values' => ['Blau', 'Grün'],
            'select_value_renames' => [['from' => 'Rot', 'to' => 'Blau']],
        ]))->assertOk();
        $this->assertSame('Blau', $this->value($red, $color->id));
    }

    #[Test]
    public function renaming_a_default_of_a_sub_category_touches_its_category(): void
    {
        $color = $this->property('Farbe', ['type' => 'selection', 'select_values' => ['Rot', 'Blau']]);
        $this->subCategory->properties()->attach($color->id, ['value' => 'Rot', 'position' => 0]);
        $categoryBefore = $this->category->fresh()->updated_at;

        $this->travel(5)->seconds();
        $this->patch($this->updateRoute($color), $this->payload([
            'id' => $color->id,
            'name' => 'Farbe',
            'type' => 'selection',
            'select_values' => ['Dunkelrot', 'Blau'],
            'select_value_renames' => [['from' => 'Rot', 'to' => 'Dunkelrot']],
        ]))->assertOk();

        $this->assertSame('Dunkelrot', $this->subCategory->fresh()->properties->first()->pivot->value);
        $this->assertTrue($this->category->fresh()->updated_at->gt($categoryBefore));
    }

    #[Test]
    public function renames_are_ignored_when_the_property_is_no_selection(): void
    {
        $text = $this->property('Notiz');
        $article = $this->article();
        $this->setValue($article, $text->id, 'Rot');

        $this->patch($this->updateRoute($text), $this->payload([
            'id' => $text->id,
            'name' => 'Notiz',
            'type' => 'text',
            'select_value_renames' => [['from' => 'Rot', 'to' => 'Blau']],
        ]))->assertOk();

        $this->assertSame('Rot', $this->value($article, $text->id));
    }

    #[Test]
    public function file_properties_never_count_as_filterable(): void
    {
        $legacy = $this->property('Datenblatt', ['type' => 'file', 'is_filterable' => true]);
        $text = $this->property('Farbe', ['is_filterable' => true]);

        $filterable = InventoryArticleProperties::filterable()->pluck('id');

        $this->assertContains($text->id, $filterable);
        $this->assertNotContains($legacy->id, $filterable);
    }

    #[Test]
    public function the_order_only_accepts_existing_properties_once(): void
    {
        $first = $this->property('Eins', ['order' => 0]);
        $second = $this->property('Zwei', ['order' => 1]);

        $this->post(route('inventory-management.settings.properties.reorder'), [
            'ids' => [$second->id, 999999],
        ])->assertSessionHasErrors('ids.1');
        $this->post(route('inventory-management.settings.properties.reorder'), [
            'ids' => [$second->id, $second->id],
        ])->assertSessionHasErrors();

        $this->assertSame(0, $first->fresh()->order);
        $this->assertSame(1, $second->fresh()->order);
    }

    #[Test]
    public function renaming_a_selection_value_follows_into_saved_filters(): void
    {
        $color = $this->property('Farbe', ['type' => 'selection', 'select_values' => ['Rot', 'Blau']]);
        $size = $this->property('Größe', ['type' => 'selection', 'select_values' => ['Rot', 'Klein']]);
        $user = auth()->user();
        $plain = InventoryUserFilter::query()->create([
            'user_id' => $user->id,
            'property_filters' => [$color->id => 'Rot', $size->id => 'Rot'],
        ]);
        $wrapped = InventoryUserFilter::query()->create([
            'user_id' => User::factory()->create()->id,
            'property_filters' => [$color->id => ['value' => 'Rot'], $size->id => ['value' => 'Klein']],
        ]);
        $filters = [
            ['property_id' => $color->id, 'operator' => 'like', 'value' => 'Rot'],
            ['property_id' => $color->id, 'operator' => 'like', 'value' => 'Ro'],
            ['property_id' => $size->id, 'operator' => 'like', 'value' => 'Rot'],
        ];
        $preset = InventoryArticleFilterPreset::query()->create([
            'user_id' => $user->id,
            'name' => 'Rote Sachen',
            'filters' => $filters,
        ]);
        $state = InventoryArticleFilterState::query()->create([
            'user_id' => $user->id,
            'inventory_category_id' => $this->category->id,
            'filters' => $filters,
        ]);

        $this->patch($this->updateRoute($color), $this->payload([
            'id' => $color->id,
            'name' => 'Farbe',
            'type' => 'selection',
            'select_values' => ['Dunkelrot', 'Blau'],
            'select_value_renames' => [['from' => 'Rot', 'to' => 'Dunkelrot']],
        ]))->assertOk();

        $this->assertEquals(
            [$color->id => 'Dunkelrot', $size->id => 'Rot'],
            $plain->fresh()->property_filters
        );
        $this->assertEquals(
            [$color->id => ['value' => 'Dunkelrot'], $size->id => ['value' => 'Klein']],
            $wrapped->fresh()->property_filters
        );
        $expected = [
            ['property_id' => $color->id, 'operator' => 'like', 'value' => 'Dunkelrot'],
            ['property_id' => $color->id, 'operator' => 'like', 'value' => 'Ro'],
            ['property_id' => $size->id, 'operator' => 'like', 'value' => 'Rot'],
        ];
        $this->assertEquals($expected, $preset->fresh()->filters);
        $this->assertEquals($expected, $state->fresh()->filters);
    }

    #[Test]
    public function swapping_two_selection_values_swaps_them_in_saved_filters(): void
    {
        $grade = $this->property('Klasse', ['type' => 'selection', 'select_values' => ['A', 'B']]);
        $first = InventoryUserFilter::query()->create([
            'user_id' => auth()->id(),
            'property_filters' => [$grade->id => 'A'],
        ]);
        $preset = InventoryArticleFilterPreset::query()->create([
            'user_id' => auth()->id(),
            'name' => 'Klassen',
            'filters' => [
                ['property_id' => $grade->id, 'operator' => 'like', 'value' => 'A'],
                ['property_id' => $grade->id, 'operator' => 'like', 'value' => 'B'],
            ],
        ]);

        $this->patch($this->updateRoute($grade), $this->payload([
            'id' => $grade->id,
            'name' => 'Klasse',
            'type' => 'selection',
            'select_values' => ['B', 'A'],
            'select_value_renames' => [['from' => 'A', 'to' => 'B'], ['from' => 'B', 'to' => 'A']],
        ]))->assertOk();

        $this->assertEquals([$grade->id => 'B'], $first->fresh()->property_filters);
        $this->assertSame(['B', 'A'], array_column($preset->fresh()->filters, 'value'));
    }

    #[Test]
    public function shopFlagsAndRentalPricesAreStoredWithTheProperty(): void
    {
        $this->post(route('inventory-management.settings.properties.create'), $this->payload([
            'name' => 'Preisklasse',
            'type' => 'selection',
            'select_values' => ['PK 1', 'PK 2'],
            'show_in_shop' => true,
            'shop_quick_filter' => true,
            'value_prices' => [['value' => 'PK 1', 'type' => 'amount', 'amount' => 20]],
        ]))->assertSessionHasNoErrors();

        $property = InventoryArticleProperties::query()->where('name', 'Preisklasse')->firstOrFail();
        $this->assertTrue($property->show_in_shop);
        $this->assertTrue($property->shop_quick_filter);
        $this->assertSame([['value' => 'PK 1', 'type' => 'amount', 'amount' => 20]], $property->value_prices);
    }

    #[Test]
    public function aRenamedAnswerKeepsItsRentalPriceAndARemovedAnswerLosesIt(): void
    {
        $property = $this->property('Preisklasse', [
            'type' => 'selection',
            'select_values' => ['PK 1', 'PK 2', 'PK 3'],
            'value_prices' => [
                ['value' => 'PK 1', 'type' => 'amount', 'amount' => 20],
                ['value' => 'PK 2', 'type' => 'amount', 'amount' => 30],
                ['value' => 'PK 3', 'type' => 'percent', 'amount' => 10],
            ],
        ]);

        // ohne mitgeschickte Preise (Preisermittlung aus): der Server zieht die gespeicherten nach
        $this->patch($this->updateRoute($property), $this->payload([
            'id' => $property->id,
            'name' => 'Preisklasse',
            'type' => 'selection',
            'select_values' => ['Preisklasse 1', 'PK 3'],
            'select_value_renames' => [['from' => 'PK 1', 'to' => 'Preisklasse 1']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(
            [
                ['value' => 'Preisklasse 1', 'type' => 'amount', 'amount' => 20],
                ['value' => 'PK 3', 'type' => 'percent', 'amount' => 10],
            ],
            $property->fresh()->value_prices
        );
    }

    #[Test]
    public function sentRentalPricesAreKeptOnlyForAnswersOfTheList(): void
    {
        $property = $this->property('Preisklasse', ['type' => 'selection', 'select_values' => ['PK 1']]);

        $this->patch($this->updateRoute($property), $this->payload([
            'id' => $property->id,
            'name' => 'Preisklasse',
            'type' => 'selection',
            'select_values' => ['PK 1'],
            'value_prices' => [
                ['value' => 'PK 1', 'type' => 'amount', 'amount' => 20],
                ['value' => 'Gibt es nicht', 'type' => 'amount', 'amount' => 99],
            ],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(
            [['value' => 'PK 1', 'type' => 'amount', 'amount' => 20]],
            $property->fresh()->value_prices
        );
    }

    #[Test]
    public function aTypeWithoutPricesDropsTheRentalPrices(): void
    {
        $property = $this->property('Preisklasse', [
            'type' => 'selection',
            'select_values' => ['PK 1'],
            'value_prices' => [['value' => 'PK 1', 'type' => 'amount', 'amount' => 20]],
        ]);

        $this->patch($this->updateRoute($property), $this->payload([
            'id' => $property->id,
            'name' => 'Preisklasse',
            'type' => 'text',
        ]))->assertSessionHasNoErrors();

        $this->assertNull($property->fresh()->value_prices);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Leistung',
            'tooltip_text' => null,
            'type' => 'text',
            'is_filterable' => false,
            'show_in_list' => false,
            'is_required' => false,
            'select_values' => [],
            'across_articles' => false,
            'individual_value' => false,
        ];
    }

    private function updateRoute(InventoryArticleProperties $property): string
    {
        return route('inventory-management.settings.properties.update', $property);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function property(string $name, array $attributes = []): InventoryArticleProperties
    {
        return InventoryArticleProperties::factory()->create($attributes + [
            'name' => $name,
            'type' => 'text',
            'individual_value' => false,
            'is_deletable' => true,
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function article(?InventorySubCategory $subCategory = null, array $attributes = []): InventoryArticle
    {
        return InventoryArticle::factory()->create($attributes + [
            'inventory_category_id' => $this->category->id,
            'inventory_sub_category_id' => $subCategory?->id,
        ]);
    }

    private function setValue(InventoryArticle|InventoryDetailedQuantityArticle $owner, int $propertyId, string $value): void
    {
        DB::table('inventory_property_values')->insert([
            'inventory_propertyable_type' => $owner->getMorphClass(),
            'inventory_propertyable_id' => $owner->id,
            'inventory_article_property_id' => $propertyId,
            'value' => $value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function value(InventoryArticle|InventoryDetailedQuantityArticle $owner, int $propertyId): ?string
    {
        return DB::table('inventory_property_values')
            ->where('inventory_propertyable_type', $owner->getMorphClass())
            ->where('inventory_propertyable_id', $owner->id)
            ->where('inventory_article_property_id', $propertyId)
            ->value('value');
    }
}
