<?php

namespace Tests\Feature\Modules\Inventory;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Pflichtfelder gelten auch am Server: ein Artikel lässt sich nur mit ausgefülltem Pflichtfeld anlegen
 * und speichern, egal ob die Eigenschaft überall Pflicht ist oder nur in der Kategorie bzw.
 * Unterkategorie. Bisher sperrte allein das Formular den Speichern-Knopf.
 */
final class InventoryRequiredPropertyTest extends FeatureTestCase
{
    private InventoryCategory $category;
    private InventorySubCategory $subCategory;
    private InventoryArticleStatus $ready;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
        $this->category = InventoryCategory::factory()->create(['name' => 'Licht']);
        $this->subCategory = InventorySubCategory::factory()->create([
            'name' => 'Traversen',
            'inventory_category_id' => $this->category->id,
        ]);
        $this->ready = new InventoryArticleStatus(['name' => 'Einsatzbereit', 'color' => '#000000', 'order' => 1]);
        $this->ready->default = true;
        $this->ready->save();
    }

    #[Test]
    public function an_article_cannot_be_created_without_a_value_that_is_required_everywhere(): void
    {
        $serial = $this->property('Seriennummer', ['is_required' => true]);
        $note = $this->property('Notiz');

        foreach ([null, '', '   '] as $empty) {
            $this->post(route('inventory-management.articles.store'), $this->payload([
                'properties' => [
                    ['id' => $note->id, 'value' => null],
                    ['id' => $serial->id, 'value' => $empty],
                ],
            ]))->assertSessionHasErrors([
                'properties.1.value' => __('The required field “:name” is missing.', ['name' => 'Seriennummer']),
            ])->assertSessionDoesntHaveErrors('properties.0.value');
        }

        $this->assertDatabaseMissing('inventory_articles', ['name' => 'Scheinwerfer']);

        $this->post(route('inventory-management.articles.store'), $this->payload([
            'properties' => [
                ['id' => $note->id, 'value' => null],
                ['id' => $serial->id, 'value' => 'SN-1'],
            ],
        ]))->assertSessionHasNoErrors();

        $article = InventoryArticle::query()->where('name', 'Scheinwerfer')->sole();
        $this->assertSame('SN-1', $this->value($article, $serial->id));
    }

    #[Test]
    public function a_value_of_zero_counts_as_filled(): void
    {
        $weight = $this->property('Gewicht', ['is_required' => true, 'type' => 'number']);

        $this->post(route('inventory-management.articles.store'), $this->payload([
            'properties' => [['id' => $weight->id, 'value' => '0']],
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('inventory_articles', ['name' => 'Scheinwerfer']);
    }

    #[Test]
    public function a_property_required_in_the_category_is_only_required_there(): void
    {
        $length = $this->property('Länge');
        $this->assign($this->category, $length, true);
        $other = InventoryCategory::factory()->create(['name' => 'Ton']);
        $this->assign($other, $length, false);

        $this->post(route('inventory-management.articles.store'), $this->payload([
            'properties' => [['id' => $length->id, 'value' => '']],
        ]))->assertSessionHasErrors('properties.0.value');

        $this->post(route('inventory-management.articles.store'), $this->payload([
            'inventory_category_id' => $other->id,
            'properties' => [['id' => $length->id, 'value' => '']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame($other->id, InventoryArticle::query()->where('name', 'Scheinwerfer')->sole()->inventory_category_id);
    }

    #[Test]
    public function a_property_required_in_the_sub_category_is_only_required_there(): void
    {
        $load = $this->property('Tragkraft');
        $this->assign($this->subCategory, $load, true);
        $foreign = InventorySubCategory::factory()->create([
            'inventory_category_id' => InventoryCategory::factory()->create()->id,
        ]);
        $this->assign($foreign, $this->property('Fremd'), true);

        $this->post(route('inventory-management.articles.store'), $this->payload([
            'inventory_sub_category_id' => $this->subCategory->id,
            'properties' => [['id' => $load->id, 'value' => null]],
        ]))->assertSessionHasErrors('properties.0.value');

        // Ohne die Unterkategorie ist das Feld keine Pflicht
        $this->post(route('inventory-management.articles.store'), $this->payload([
            'name' => 'Ohne Unterkategorie',
            'properties' => [['id' => $load->id, 'value' => null]],
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('inventory_articles', ['name' => 'Ohne Unterkategorie']);
    }

    #[Test]
    public function the_assignment_of_the_category_wins_over_the_sub_category(): void
    {
        $length = $this->property('Länge');
        $this->assign($this->category, $length, false);
        $this->assign($this->subCategory, $length, true);

        $this->post(route('inventory-management.articles.store'), $this->payload([
            'inventory_sub_category_id' => $this->subCategory->id,
            'properties' => [['id' => $length->id, 'value' => '']],
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('inventory_articles', ['name' => 'Scheinwerfer']);
    }

    #[Test]
    public function an_unchecked_required_checkbox_is_a_valid_answer(): void
    {
        $checked = $this->property('Geprüft', ['is_required' => true, 'type' => 'checkbox']);

        $this->post(route('inventory-management.articles.store'), $this->payload([
            'properties' => [['id' => $checked->id, 'value' => null]],
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('inventory_articles', ['name' => 'Scheinwerfer']);
    }

    #[Test]
    public function single_pieces_need_the_required_value_each(): void
    {
        $serial = $this->property('Seriennummer', ['is_required' => true, 'individual_value' => true]);
        $piece = fn (string $name, ?string $value): array => [
            'name' => $name,
            'quantity' => 1,
            'description' => '',
            'status' => ['id' => $this->ready->id],
            'properties' => [['id' => $serial->id, 'value' => $value]],
        ];
        $pieces = fn (?string $second): array => $this->payload([
            'is_detailed_quantity' => true,
            'quantity' => 2,
            // Bei Einzelinventar zählen die Felder der Einzelstücke, nicht die des Artikels
            'properties' => [['id' => $serial->id, 'value' => null]],
            'detailed_article_quantities' => [$piece('A', 'SN-1'), $piece('B', $second)],
        ]);

        $this->post(route('inventory-management.articles.store'), $pieces(null))
            ->assertSessionHasErrors('detailed_article_quantities.1.properties.0.value')
            ->assertSessionDoesntHaveErrors([
                'detailed_article_quantities.0.properties.0.value',
                'properties.0.value',
            ]);
        $this->assertDatabaseMissing('inventory_articles', ['name' => 'Scheinwerfer']);

        $this->post(route('inventory-management.articles.store'), $pieces('SN-2'))->assertSessionHasNoErrors();

        $article = InventoryArticle::query()->where('name', 'Scheinwerfer')->sole();
        $this->assertSame(2, $article->detailedArticleQuantities()->count());
    }

    #[Test]
    public function saving_an_article_checks_the_fields_it_sends(): void
    {
        $serial = $this->property('Seriennummer', ['is_required' => true]);
        $article = $this->article();
        $this->setValue($article, $serial->id, 'SN-1');

        $this->patch(route('inventory-management.articles.update', $article), $this->payload([
            'name' => $article->name,
            'properties' => [['id' => $serial->id, 'value' => '']],
        ]))->assertSessionHasErrors('properties.0.value');
        $this->assertSame('SN-1', $this->value($article, $serial->id));

        $this->patch(route('inventory-management.articles.update', $article), $this->payload([
            'name' => $article->name,
            'properties' => [['id' => $serial->id, 'value' => 'SN-2']],
        ]))->assertSessionHasNoErrors();
        $this->assertSame('SN-2', $this->value($article, $serial->id));
    }

    #[Test]
    public function an_update_without_fields_is_not_checked(): void
    {
        $serial = $this->property('Seriennummer', ['is_required' => true]);
        $article = $this->article();
        $this->setValue($article, $serial->id, '');

        $this->patch(route('inventory-management.articles.update', $article), $this->payload([
            'name' => 'Umbenannt',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Umbenannt', $article->fresh()->name);
    }

    #[Test]
    public function the_required_value_of_a_single_piece_cannot_be_emptied_in_the_list(): void
    {
        $serial = $this->property('Seriennummer', ['individual_value' => true]);
        $note = $this->property('Notiz', ['individual_value' => true]);
        $this->assign($this->category, $serial, true);
        $article = $this->article(['is_detailed_quantity' => true]);
        $piece = InventoryDetailedQuantityArticle::factory()->create([
            'inventory_article_id' => $article->id,
            'inventory_article_status_id' => $this->ready->id,
        ]);
        $this->setValue($piece, $serial->id, 'SN-1');
        $this->setValue($piece, $note->id, 'alt');
        $route = route('inventory-management.articles.detailed.update-property', $piece);

        $this->patchJson($route, ['property_id' => $serial->id, 'value' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'value' => __('The required field “:name” is missing.', ['name' => 'Seriennummer']),
            ]);
        $this->assertSame('SN-1', $this->value($piece, $serial->id));

        $this->patchJson($route, ['property_id' => $serial->id, 'value' => 'SN-2'])->assertSuccessful();
        $this->assertSame('SN-2', $this->value($piece, $serial->id));

        // Ein Feld ohne Pflicht lässt sich weiter leeren
        $this->patchJson($route, ['property_id' => $note->id, 'value' => ''])->assertSuccessful();
        $this->assertSame('', $this->value($piece, $note->id));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Scheinwerfer',
            'description' => '',
            'inventory_category_id' => $this->category->id,
            'inventory_sub_category_id' => null,
            'quantity' => 1,
            'is_detailed_quantity' => false,
            'main_image_index' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function property(string $name, array $attributes = []): InventoryArticleProperties
    {
        return InventoryArticleProperties::factory()->create($attributes + [
            'name' => $name,
            'type' => 'text',
            'is_required' => false,
            'individual_value' => false,
            'is_deletable' => true,
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function article(array $attributes = []): InventoryArticle
    {
        return InventoryArticle::factory()->create($attributes + [
            'inventory_category_id' => $this->category->id,
            'inventory_sub_category_id' => null,
            'is_detailed_quantity' => false,
        ]);
    }

    private function assign(
        InventoryCategory|InventorySubCategory $owner,
        InventoryArticleProperties $property,
        bool $required
    ): void {
        DB::table('inventory_category_property_values')->insert([
            'inventory_category_propertyable_type' => $owner->getMorphClass(),
            'inventory_category_propertyable_id' => $owner->id,
            'inventory_article_property_id' => $property->id,
            'value' => '',
            'position' => 0,
            'is_required' => $required,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function setValue(Model $owner, int $propertyId, string $value): void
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

    private function value(Model $owner, int $propertyId): ?string
    {
        return DB::table('inventory_property_values')
            ->where('inventory_propertyable_type', $owner->getMorphClass())
            ->where('inventory_propertyable_id', $owner->id)
            ->where('inventory_article_property_id', $propertyId)
            ->value('value');
    }
}
