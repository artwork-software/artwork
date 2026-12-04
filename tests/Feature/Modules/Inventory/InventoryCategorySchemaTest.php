<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Services\InventoryCategorySchemaService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Kategorien-Editor (12/2026): Pflichtfeld pro Zuordnung, Abgleich der Artikelfelder beim Speichern,
 * Folgen-Zahlen, Duplizieren und die Zuordnung von der Eigenschaft aus.
 */
final class InventoryCategorySchemaTest extends FeatureTestCase
{
    private InventoryCategory $category;
    private InventorySubCategory $subCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
        $this->category = InventoryCategory::factory()->create(['name' => 'Licht', 'show_in_shop' => true]);
        $this->subCategory = InventorySubCategory::factory()->create([
            'name' => 'Traversen',
            'inventory_category_id' => $this->category->id,
        ]);
    }

    #[Test]
    public function the_settings_page_delivers_the_whole_tree_with_shop_flag_and_counts(): void
    {
        $property = $this->property('Gewicht');
        $this->category->properties()->attach($property->id, ['value' => '5', 'position' => 0, 'is_required' => true]);
        $this->article(null);
        $this->article($this->subCategory);

        $response = $this->get(route('inventory-management.settings.category', ['category' => $this->category->id]));

        $response->assertOk();
        $this->assertInertiaComponent($response, 'InventorySetting/Categories');
        $categories = collect($response->viewData('page')['props']['categories']);
        $category = $categories->firstWhere('id', $this->category->id);

        $this->assertTrue($category['show_in_shop']);
        $this->assertSame(2, $category['articles_count']);
        $this->assertSame(1, $category['subcategories'][0]['articles_count']);
        $this->assertSame(1, $category['properties'][0]['pivot']['is_required']);
        $this->assertSame($this->category->id, $response->viewData('page')['props']['selectedCategoryId']);
    }

    #[Test]
    public function saving_keeps_the_shop_flag_and_stores_order_default_and_required_per_assignment(): void
    {
        $weight = $this->property('Gewicht');
        $length = $this->property('Länge');

        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'show_in_shop' => true,
            'properties' => [
                ['id' => $length->id, 'defaultValue' => '2', 'isRequired' => true],
                ['id' => $weight->id, 'defaultValue' => '', 'isRequired' => false],
            ],
            'subcategories' => [['id' => $this->subCategory->id, 'name' => 'Traversen', 'properties' => []]],
        ])->assertRedirect();

        $properties = $this->category->fresh()->properties;
        $this->assertTrue($this->category->fresh()->show_in_shop);
        $this->assertSame([$length->id, $weight->id], $properties->modelKeys());
        $this->assertSame('2', $properties[0]->pivot->value);
        $this->assertTrue((bool) $properties[0]->pivot->is_required);
        $this->assertFalse((bool) $properties[1]->pivot->is_required);
    }

    #[Test]
    public function a_property_of_the_category_is_not_kept_in_its_sub_categories(): void
    {
        $length = $this->property('Länge');
        $load = $this->property('Tragkraft');

        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'properties' => [['id' => $length->id]],
            'subcategories' => [[
                'id' => $this->subCategory->id,
                'name' => 'Traversen',
                'properties' => [['id' => $length->id], ['id' => $load->id]],
            ]],
        ])->assertRedirect();

        $this->assertSame([$load->id], $this->subCategory->fresh()->properties->modelKeys());
    }

    #[Test]
    public function saving_adds_new_fields_to_existing_articles_and_single_pieces_without_touching_values(): void
    {
        $weight = $this->property('Gewicht');
        $length = $this->property('Länge');
        $load = $this->property('Tragkraft');
        $this->category->properties()->attach($weight->id, ['value' => '', 'position' => 0]);

        $plain = $this->article(null);
        $plain->properties()->attach($weight->id, ['value' => '12']);
        $inSub = $this->article($this->subCategory);
        $detailed = $this->article($this->subCategory, ['is_detailed_quantity' => true]);
        $piece = InventoryDetailedQuantityArticle::factory()->create(['inventory_article_id' => $detailed->id]);
        $trashedPiece = InventoryDetailedQuantityArticle::factory()->create(['inventory_article_id' => $detailed->id]);
        $trashedPiece->delete();
        $foreign = InventoryArticle::factory()->create();

        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'properties' => [['id' => $weight->id], ['id' => $length->id, 'defaultValue' => '2']],
            'subcategories' => [[
                'id' => $this->subCategory->id,
                'name' => 'Traversen',
                'properties' => [['id' => $load->id]],
            ]],
        ])->assertRedirect();

        $this->assertSame(['12', ''], $this->values($plain, [$weight->id, $length->id]));
        $this->assertNull($this->value($plain, $load->id), 'Unterkategorie-Feld nur für Artikel der Unterkategorie');
        $this->assertSame(['', '', ''], $this->values($inSub, [$weight->id, $length->id, $load->id]));
        $this->assertSame(['', '', ''], $this->values($piece, [$weight->id, $length->id, $load->id]));
        $this->assertSame(0, $detailed->properties()->count(), 'Artikel mit Einzelstücken tragen selbst keine Felder');
        $this->assertSame(
            ['', '', ''],
            $this->values($trashedPiece, [$weight->id, $length->id, $load->id]),
            'Einzelstücke im Papierkorb bekommen die Felder auch: sie kommen mit dem Artikel zurück'
        );
        $this->assertSame(0, $foreign->properties()->count());

        // Zweiter Lauf legt nichts doppelt an
        $this->assertSame(0, app(InventoryCategorySchemaService::class)
            ->addMissingPropertiesToArticles($this->category->fresh()));
    }

    #[Test]
    public function defaults_reach_existing_articles_only_on_request_and_only_for_new_properties(): void
    {
        $weight = $this->property('Gewicht');
        $length = $this->property('Länge');
        $serial = $this->property('Seriennummer', ['individual_value' => true]);
        $this->category->properties()->attach($weight->id, ['value' => '9', 'position' => 0]);
        $article = $this->article(null);

        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'apply_defaults_to_existing' => true,
            'properties' => [
                ['id' => $weight->id, 'defaultValue' => '9'],
                ['id' => $length->id, 'defaultValue' => '2'],
                ['id' => $serial->id, 'defaultValue' => 'X'],
            ],
            'subcategories' => [],
        ])->assertRedirect();

        // Gewicht war schon zugeordnet (nur das Feld fehlte): kein Standardwert; Seriennummer bleibt individuell leer
        $this->assertSame(['', '2', ''], $this->values($article, [$weight->id, $length->id, $serial->id]));
    }

    #[Test]
    public function values_of_removed_properties_stay_unless_the_removal_is_requested(): void
    {
        $weight = $this->property('Gewicht');
        $this->category->properties()->attach($weight->id, ['value' => '', 'position' => 0]);
        $article = $this->article(null);
        $article->properties()->attach($weight->id, ['value' => '12']);

        $payload = ['name' => 'Licht', 'properties' => [], 'subcategories' => [
            ['id' => $this->subCategory->id, 'name' => 'Traversen', 'properties' => []],
        ]];

        $this->patch($this->updateRoute(), $payload)->assertRedirect();
        $this->assertSame('12', $this->value($article, $weight->id));

        $this->category->properties()->attach($weight->id, ['value' => '', 'position' => 0]);
        $this->patch($this->updateRoute(), $payload + ['purge_removed_properties' => true])->assertRedirect();
        $this->assertNull($this->value($article, $weight->id));
    }

    #[Test]
    public function empty_fields_of_removed_properties_always_disappear(): void
    {
        $weight = $this->property('Gewicht');
        $rentable = $this->property('Verleihbar', ['type' => 'checkbox']);
        $length = $this->property('Länge');
        $this->category->properties()->attach([
            $weight->id => ['value' => '', 'position' => 0],
            $rentable->id => ['value' => '', 'position' => 1],
        ]);
        $this->subCategory->properties()->attach($length->id, ['value' => '', 'position' => 0]);

        $empty = $this->article($this->subCategory);
        $empty->properties()->attach([
            $weight->id => ['value' => ''],
            $rentable->id => ['value' => 'false'],
            $length->id => ['value' => ''],
        ]);
        $filled = $this->article($this->subCategory);
        $filled->properties()->attach([
            $weight->id => ['value' => '12'],
            $rentable->id => ['value' => 'true'],
            $length->id => ['value' => '3'],
        ]);

        // Ohne ausdrücklichen Wunsch: leere Felder weg, gefüllte bleiben als Altfelder
        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'properties' => [],
            'subcategories' => [['id' => $this->subCategory->id, 'name' => 'Traversen', 'properties' => []]],
        ])->assertRedirect();

        $ids = [$weight->id, $rentable->id, $length->id];
        $this->assertSame([null, null, null], $this->values($empty, $ids));
        $this->assertSame(['12', 'true', '3'], $this->values($filled, $ids));
    }

    #[Test]
    public function moving_a_property_between_category_and_sub_category_never_deletes_values(): void
    {
        $length = $this->property('Länge');
        $this->subCategory->properties()->attach($length->id, ['value' => '', 'position' => 0]);
        $inSub = $this->article($this->subCategory);
        $inSub->properties()->attach($length->id, ['value' => '3']);
        $plain = $this->article(null);

        // Unterkategorie → Kategorie
        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'purge_removed_properties' => true,
            'properties' => [['id' => $length->id]],
            'subcategories' => [['id' => $this->subCategory->id, 'name' => 'Traversen', 'properties' => []]],
        ])->assertRedirect();

        $this->assertSame('3', $this->value($inSub, $length->id));
        $this->assertSame('', $this->value($plain, $length->id));

        // Kategorie → Unterkategorie: nur die Artikel außerhalb der Unterkategorie verlieren das Feld
        $plain->properties()->updateExistingPivot($length->id, ['value' => '7']);
        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'purge_removed_properties' => true,
            'properties' => [],
            'subcategories' => [[
                'id' => $this->subCategory->id,
                'name' => 'Traversen',
                'properties' => [['id' => $length->id]],
            ]],
        ])->assertRedirect();

        $this->assertSame('3', $this->value($inSub, $length->id));
        $this->assertNull($this->value($plain, $length->id));
    }

    #[Test]
    public function a_removed_sub_category_keeps_its_articles_and_leaves_no_assignments_behind(): void
    {
        $length = $this->property('Länge');
        $file = $this->property('Datenblatt', ['type' => 'file']);
        $this->subCategory->properties()->attach([
            $length->id => ['value' => '', 'position' => 0],
            $file->id => ['value' => '', 'position' => 1],
        ]);
        $article = $this->article($this->subCategory);
        $article->properties()->attach([$length->id => ['value' => '3'], $file->id => ['value' => 'a/b.pdf']]);

        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'purge_removed_properties' => true,
            'properties' => [],
            'subcategories' => [],
        ])->assertRedirect();

        $this->assertModelMissing($this->subCategory);
        $this->assertNull($article->fresh()->inventory_sub_category_id);
        $this->assertSame($this->category->id, $article->fresh()->inventory_category_id);
        $this->assertNull($this->value($article, $length->id));
        $this->assertSame('a/b.pdf', $this->value($article, $file->id), 'Dateien werden nie stillschweigend gelöst');
        $this->assertSame(0, DB::table('inventory_category_property_values')
            ->where('inventory_category_propertyable_type', $this->subCategory->getMorphClass())
            ->where('inventory_category_propertyable_id', $this->subCategory->id)
            ->count());
    }

    #[Test]
    public function a_new_category_is_created_with_sub_categories_and_opened(): void
    {
        $length = $this->property('Länge');

        $response = $this->post(route('inventory-management.settings.categories.create'), [
            'name' => 'Ton',
            'show_in_shop' => false,
            'properties' => [['id' => $length->id, 'isRequired' => true]],
            'subcategories' => [['id' => null, 'name' => 'Mikrofone', 'properties' => [['id' => $length->id]]]],
        ]);

        $created = InventoryCategory::query()->where('name', 'Ton')->firstOrFail();
        $response->assertRedirect(route('inventory-management.settings.category', ['category' => $created->id]));
        $this->assertTrue((bool) $created->properties->first()->pivot->is_required);
        $this->assertSame('Mikrofone', $created->subCategories->first()->name);
        $this->assertCount(0, $created->subCategories->first()->properties);
    }

    #[Test]
    public function duplicating_copies_the_schema_but_no_articles(): void
    {
        $weight = $this->property('Gewicht');
        $length = $this->property('Länge');
        $this->category->properties()->attach($weight->id, ['value' => '5', 'position' => 0, 'is_required' => true]);
        $this->subCategory->properties()->attach($length->id, ['value' => '2', 'position' => 0]);
        $this->article($this->subCategory);

        $response = $this->post(route('inventory-management.settings.categories.duplicate', $this->category));

        $copy = InventoryCategory::query()->where('id', '!=', $this->category->id)->latest('id')->firstOrFail();
        $response->assertRedirect(route('inventory-management.settings.category', ['category' => $copy->id]));
        $this->assertStringStartsWith('Licht', $copy->name);
        $this->assertNotSame('Licht', $copy->name);
        $this->assertFalse($copy->show_in_shop);
        $this->assertSame('5', $copy->properties->first()->pivot->value);
        $this->assertTrue((bool) $copy->properties->first()->pivot->is_required);
        $this->assertSame([$length->id], $copy->subCategories->first()->properties->modelKeys());
        $this->assertSame(0, $copy->articles()->count());
    }

    #[Test]
    public function the_copy_name_fits_the_name_column(): void
    {
        $this->category->update(['name' => str_repeat('ä', 55)]);

        $this->post(route('inventory-management.settings.categories.duplicate', $this->category))->assertRedirect();

        $copy = InventoryCategory::query()->latest('id')->firstOrFail();
        $this->assertLessThanOrEqual(55, mb_strlen($copy->name));
    }

    #[Test]
    public function a_property_can_be_assigned_from_the_property_side(): void
    {
        $length = $this->property('Länge');
        $other = InventoryCategory::factory()->create();
        $otherSub = InventorySubCategory::factory()->create(['inventory_category_id' => $other->id]);
        $this->subCategory->properties()->attach($length->id, ['value' => '2', 'position' => 4, 'is_required' => true]);
        $otherSubArticle = InventoryArticle::factory()->create([
            'inventory_category_id' => $other->id,
            'inventory_sub_category_id' => $otherSub->id,
        ]);
        $otherSubFilled = InventoryArticle::factory()->create([
            'inventory_category_id' => $other->id,
            'inventory_sub_category_id' => $otherSub->id,
        ]);
        $inSub = $this->article($this->subCategory);
        $inSub->properties()->attach($length->id, ['value' => '3']);

        // Unterkategorie bleibt, eine zweite kommt dazu
        $this->patch(route('inventory-management.settings.properties.assignments', $length), [
            'category_ids' => [],
            'sub_category_ids' => [$this->subCategory->id, $otherSub->id],
        ])->assertRedirect();

        $kept = $this->subCategory->fresh()->properties->first()->pivot;
        $this->assertSame(['2', 4, 1], [$kept->value, (int) $kept->position, (int) $kept->is_required]);
        $this->assertSame([$length->id], $otherSub->fresh()->properties->modelKeys());
        $this->assertSame('', $this->value($otherSubArticle, $length->id));
        $otherSubFilled->properties()->updateExistingPivot($length->id, ['value' => '9']);

        // Kategorie gewählt: ihre Unterkategorien führen die Eigenschaft nicht mehr, Werte bleiben
        $this->patch(route('inventory-management.settings.properties.assignments', $length), [
            'category_ids' => [$this->category->id],
            'sub_category_ids' => [$this->subCategory->id],
        ])->assertRedirect();

        $this->assertSame([$length->id], $this->category->fresh()->properties->modelKeys());
        $this->assertCount(0, $this->subCategory->fresh()->properties);
        $this->assertCount(0, $otherSub->fresh()->properties);
        $this->assertSame('3', $this->value($inSub, $length->id));
        $this->assertNull($this->value($otherSubArticle, $length->id), 'Leere Felder verschwinden');
        $this->assertSame('9', $this->value($otherSubFilled, $length->id), 'Wert bleibt als Altfeld erhalten');
    }

    #[Test]
    public function the_properties_page_lists_where_each_property_is_used(): void
    {
        $length = $this->property('Länge');
        $this->subCategory->properties()->attach($length->id, ['value' => '', 'position' => 0]);
        $this->article($this->subCategory)->properties()->attach($length->id, ['value' => '3']);
        $this->article(null)->properties()->attach($length->id, ['value' => '4']);
        $this->article(null)->properties()->attach($length->id, ['value' => '']);

        $response = $this->get(route('inventory-management.settings.properties'));

        $response->assertOk();
        $props = $response->viewData('page')['props'];
        $tree = collect($props['categoryTree'])->firstWhere('id', $this->category->id);
        $this->assertSame([], $tree['property_ids']);
        $this->assertSame([$length->id], $tree['subcategories'][0]['property_ids']);
        $this->assertSame(2, collect($props['valueUsage'])->get($length->id));
    }

    #[Test]
    public function value_counts_count_articles_with_a_filled_value_once(): void
    {
        $length = $this->property('Länge');
        $flag = $this->property('Leihbar', ['type' => 'checkbox']);

        $filled = $this->article($this->subCategory);
        $filled->properties()->attach([$length->id => ['value' => '3'], $flag->id => ['value' => 'false']]);
        $empty = $this->article($this->subCategory);
        $empty->properties()->attach($length->id, ['value' => '']);
        $trashed = $this->article($this->subCategory);
        $trashed->properties()->attach($length->id, ['value' => '4']);
        $trashed->delete();
        $detailed = $this->article(null, ['is_detailed_quantity' => true]);
        foreach (['5', '6'] as $value) {
            InventoryDetailedQuantityArticle::factory()
                ->create(['inventory_article_id' => $detailed->id])
                ->properties()->attach($length->id, ['value' => $value]);
        }

        $counts = app(InventoryCategorySchemaService::class)->valueCounts()
            ->where('category_id', $this->category->id);

        $this->assertCount(2, $counts, 'nicht angehakte Checkbox zählt nicht');
        $this->assertSame(1, $counts->firstWhere('sub_category_id', $this->subCategory->id)['articles']);
        $this->assertSame(1, $counts->firstWhere('sub_category_id', null)['articles']);
    }

    #[Test]
    public function the_sync_command_repairs_articles_that_miss_fields_of_their_category(): void
    {
        $weight = $this->property('Gewicht');
        $this->category->properties()->attach($weight->id, ['value' => '5', 'position' => 0]);
        $article = $this->article(null);

        $this->artisan('artwork:inventory:sync-category-properties')->assertSuccessful();

        $this->assertSame('', $this->value($article, $weight->id));
    }

    #[Test]
    public function the_sync_command_drops_sub_category_assignments_the_category_already_covers(): void
    {
        $length = $this->property('Länge');
        $width = $this->property('Breite');
        $this->category->properties()->attach($length->id, ['value' => '', 'position' => 0]);
        $this->subCategory->properties()->attach($length->id, ['value' => '22', 'position' => 0]);
        $this->subCategory->properties()->attach($width->id, ['value' => '', 'position' => 1]);
        $article = $this->article($this->subCategory);
        $article->properties()->attach($length->id, ['value' => '180']);

        $this->artisan('artwork:inventory:sync-category-properties')->assertSuccessful();
        $this->artisan('artwork:inventory:sync-category-properties')->assertSuccessful();

        $this->assertSame([$width->id], $this->subCategory->fresh()->properties->pluck('id')->all());
        $this->assertSame([$length->id], $this->category->fresh()->properties->pluck('id')->all());
        $this->assertSame(['180', ''], $this->values($article, [$length->id, $width->id]));
        $this->assertSame(
            1,
            DB::table('inventory_property_values')
                ->where('inventory_propertyable_id', $article->id)
                ->where('inventory_article_property_id', $length->id)
                ->count()
        );
    }

    #[Test]
    public function an_unchecked_checkbox_counts_as_empty_but_a_zero_in_a_number_field_is_a_value(): void
    {
        // Formulare speichern eine nicht angehakte Checkbox als "0"
        $rentable = $this->property('Verleihbar', ['type' => 'checkbox']);
        $quantity = $this->property('Ersatzteile', ['type' => 'number']);
        $this->category->properties()->attach([
            $rentable->id => ['value' => '', 'position' => 0],
            $quantity->id => ['value' => '', 'position' => 1],
        ]);
        $unchecked = $this->article(null);
        $unchecked->properties()->attach([$rentable->id => ['value' => '0'], $quantity->id => ['value' => '0']]);
        $checked = $this->article(null);
        $checked->properties()->attach([$rentable->id => ['value' => '1'], $quantity->id => ['value' => '']]);

        $counts = app(InventoryCategorySchemaService::class)->valueCounts()
            ->where('category_id', $this->category->id)
            ->pluck('articles', 'property_id');
        $this->assertSame([$rentable->id => 1, $quantity->id => 1], $counts->all());

        $this->patch($this->updateRoute(), ['name' => 'Licht', 'properties' => [], 'subcategories' => [
            ['id' => $this->subCategory->id, 'name' => 'Traversen', 'properties' => []],
        ]])->assertRedirect();

        $ids = [$rentable->id, $quantity->id];
        $this->assertSame([null, '0'], $this->values($unchecked, $ids), 'nicht angehakt verschwindet, die 0 bleibt');
        $this->assertSame(['1', null], $this->values($checked, $ids));
    }

    #[Test]
    public function deleting_values_spares_the_trash_so_restored_articles_keep_what_was_entered(): void
    {
        $length = $this->property('Länge');
        $weight = $this->property('Gewicht');
        $this->category->properties()->attach([
            $length->id => ['value' => '', 'position' => 0],
            $weight->id => ['value' => '', 'position' => 1],
        ]);
        $live = $this->article(null);
        $live->properties()->attach([$length->id => ['value' => '3'], $weight->id => ['value' => '']]);
        $trashed = $this->article(null);
        $trashed->properties()->attach([$length->id => ['value' => '4'], $weight->id => ['value' => '']]);
        $trashed->delete();
        $detailed = $this->article(null, ['is_detailed_quantity' => true]);
        $piece = InventoryDetailedQuantityArticle::factory()->create(['inventory_article_id' => $detailed->id]);
        $piece->properties()->attach($length->id, ['value' => '5']);
        $trashedPiece = InventoryDetailedQuantityArticle::factory()->create(['inventory_article_id' => $detailed->id]);
        $trashedPiece->properties()->attach([$length->id => ['value' => '6'], $weight->id => ['value' => '']]);
        $trashedPiece->delete();

        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'purge_removed_properties' => true,
            'properties' => [],
            'subcategories' => [['id' => $this->subCategory->id, 'name' => 'Traversen', 'properties' => []]],
        ])->assertRedirect();

        $ids = [$length->id, $weight->id];
        $this->assertSame([null, null], $this->values($live, $ids));
        $this->assertSame([null, null], $this->values($piece, $ids));
        $this->assertSame(['4', null], $this->values($trashed, $ids), 'Papierkorb: Wert bleibt, leeres Feld geht');
        $this->assertSame(['6', null], $this->values($trashedPiece, $ids));
    }

    #[Test]
    public function file_fields_lose_only_their_empty_entries_and_never_get_a_default_value(): void
    {
        $sheet = $this->property('Datenblatt', ['type' => 'file']);
        $manual = $this->property('Anleitung', ['type' => 'file']);
        $this->category->properties()->attach($sheet->id, ['value' => '', 'position' => 0]);
        $withFile = $this->article(null);
        $withFile->properties()->attach($sheet->id, ['value' => 'a/b.pdf']);
        $withoutFile = $this->article(null);
        $withoutFile->properties()->attach($sheet->id, ['value' => '']);

        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'purge_removed_properties' => true,
            'apply_defaults_to_existing' => true,
            'properties' => [['id' => $manual->id, 'defaultValue' => 'kein-pfad']],
            'subcategories' => [['id' => $this->subCategory->id, 'name' => 'Traversen', 'properties' => []]],
        ])->assertRedirect();

        $this->assertSame('a/b.pdf', $this->value($withFile, $sheet->id));
        $this->assertNull($this->value($withoutFile, $sheet->id));
        $this->assertSame('', $this->value($withFile, $manual->id), 'kein Text, wo eine Datei erwartet wird');
    }

    #[Test]
    public function saving_without_the_property_and_sub_category_lists_is_rejected_instead_of_wiping_them(): void
    {
        $length = $this->property('Länge');
        $this->category->properties()->attach($length->id, ['value' => '', 'position' => 0]);

        $this->patch($this->updateRoute(), ['name' => 'Nur der Name'])
            ->assertSessionHasErrors(['properties', 'subcategories']);
        $this->patch($this->updateRoute(), ['name' => 'X', 'properties' => null, 'subcategories' => []])
            ->assertSessionHasErrors(['properties']);

        $this->assertSame('Licht', $this->category->fresh()->name);
        $this->assertSame([$length->id], $this->category->fresh()->properties->modelKeys());
        $this->assertModelExists($this->subCategory);
    }

    #[Test]
    public function default_values_must_fit_the_column_and_properties_must_exist(): void
    {
        $length = $this->property('Länge');

        $this->patch($this->updateRoute(), [
            'name' => 'Licht',
            'properties' => [['id' => $length->id, 'defaultValue' => str_repeat('x', 256)]],
            'subcategories' => [[
                'name' => 'Neu',
                'properties' => [['id' => $length->id + 1000], ['id' => $length->id, 'defaultValue' => str_repeat('y', 256)]],
            ]],
        ])->assertSessionHasErrors([
            'properties.0.defaultValue',
            'subcategories.0.properties.0.id',
            'subcategories.0.properties.1.defaultValue',
        ]);

        $this->post(route('inventory-management.settings.categories.create'), [
            'name' => 'Ton',
            'properties' => [['id' => $length->id + 1000]],
        ])->assertSessionHasErrors(['properties.0.id']);

        $this->assertSame([], $this->category->fresh()->properties->modelKeys());
    }

    #[Test]
    public function assigning_from_the_property_adds_only_that_field_and_only_where_it_is_new(): void
    {
        $length = $this->property('Länge');
        $weight = $this->property('Gewicht');
        // Gewicht steht im Schema, fehlt dem Artikel aber noch (Altbestand): das holt der Abgleich nach, nicht dieser Weg
        $this->category->properties()->attach($weight->id, ['value' => '', 'position' => 0]);
        $inSub = $this->article($this->subCategory);
        $plain = $this->article(null);
        $other = InventoryCategory::factory()->create();
        $foreign = InventoryArticle::factory()->create(['inventory_category_id' => $other->id]);

        DB::enableQueryLog();
        $this->patch(route('inventory-management.settings.properties.assignments', $length), [
            'category_ids' => [],
            'sub_category_ids' => [$this->subCategory->id],
        ])->assertRedirect();
        $writes = collect(DB::getQueryLog())
            ->filter(static fn (array $entry): bool => str_starts_with($entry['query'], 'insert into `inventory_property_values`'))
            ->count();
        DB::disableQueryLog();

        $this->assertSame(2, $writes, 'ein Nachtrag für Artikel, einer für Einzelstücke, nur für die geänderte Unterkategorie');
        $this->assertSame('', $this->value($inSub, $length->id));
        $this->assertNull($this->value($plain, $length->id));
        $this->assertNull($this->value($inSub, $weight->id));
        $this->assertSame(0, $foreign->properties()->count());
    }

    #[Test]
    public function a_draft_based_on_an_outdated_state_is_rejected_until_it_is_sent_against_the_current_one(): void
    {
        $length = $this->property('Länge');
        $staleVersion = $this->versionFromSettingsPage();

        // In der Zwischenzeit ordnet jemand die Eigenschaft von der Eigenschaften-Seite aus zu
        $this->travel(5)->seconds();
        $this->patch(route('inventory-management.settings.properties.assignments', $length), [
            'category_ids' => [$this->category->id],
            'sub_category_ids' => [],
        ])->assertRedirect();

        $payload = [
            'name' => 'Licht (alt)',
            'properties' => [],
            'subcategories' => [['id' => $this->subCategory->id, 'name' => 'Traversen', 'properties' => []]],
        ];
        $this->patch($this->updateRoute(), $payload + ['version' => $staleVersion])
            ->assertSessionHasErrors(['version']);

        $this->assertSame('Licht', $this->category->fresh()->name);
        $this->assertSame([$length->id], $this->category->fresh()->properties->modelKeys());

        // Mit dem aktuellen Stand geht dasselbe Speichern durch und zählt wieder als neuer Stand
        $currentVersion = $this->versionFromSettingsPage();
        $this->assertNotSame($staleVersion, $currentVersion);
        $this->travel(5)->seconds();
        $this->patch($this->updateRoute(), $payload + ['version' => $currentVersion])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Licht (alt)', $this->category->fresh()->name);
        $this->assertNotSame($currentVersion, $this->versionFromSettingsPage());
    }

    #[Test]
    public function every_settings_response_carries_its_own_load_token(): void
    {
        $token = fn (): string => $this->get(route('inventory-management.settings.category'))
            ->viewData('page')['props']['loadToken'];

        $this->assertNotSame($token(), $token());
    }

    #[Test]
    public function the_editor_endpoints_require_the_inventory_settings_permission(): void
    {
        $this->actingAs(\Artwork\Modules\User\Models\User::factory()->create());

        $this->patch($this->updateRoute(), ['name' => 'X'])->assertForbidden();
        $this->post(route('inventory-management.settings.categories.duplicate', $this->category))->assertForbidden();
        $this->patch(
            route('inventory-management.settings.properties.assignments', $this->property('Länge')),
            ['category_ids' => [], 'sub_category_ids' => []]
        )->assertForbidden();
    }

    /**
     * Stand der Kategorie, wie ihn der Editor geliefert bekommt und beim Speichern zurückschickt.
     */
    private function versionFromSettingsPage(): string
    {
        $categories = $this->get(route('inventory-management.settings.category'))
            ->viewData('page')['props']['categories'];

        return collect($categories)->firstWhere('id', $this->category->id)['updated_at'];
    }

    private function updateRoute(): string
    {
        return route('inventory-management.settings.categories.update', $this->category);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function property(string $name, array $attributes = []): InventoryArticleProperties
    {
        return InventoryArticleProperties::factory()->create(
            $attributes + ['name' => $name, 'type' => 'text', 'individual_value' => false]
        );
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function article(?InventorySubCategory $subCategory, array $attributes = []): InventoryArticle
    {
        return InventoryArticle::factory()->create($attributes + [
            'inventory_category_id' => $this->category->id,
            'inventory_sub_category_id' => $subCategory?->id,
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

    /**
     * @param array<int, int> $propertyIds
     * @return array<int, string|null>
     */
    private function values(InventoryArticle|InventoryDetailedQuantityArticle $owner, array $propertyIds): array
    {
        return array_map(fn (int $propertyId): ?string => $this->value($owner, $propertyId), $propertyIds);
    }
}
