<?php

namespace Database\Factories\Artwork\Modules\Inventory\Models;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Models\InventoryShopRequestItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Artwork\Modules\Inventory\Models\InventoryShopRequestItem>
 */
class InventoryShopRequestItemFactory extends Factory
{
    protected $model = InventoryShopRequestItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inventory_shop_request_id' => InventoryShopRequest::factory(),
            'inventory_article_id' => InventoryArticle::factory(),
            'quantity' => 1,
            'unit_price' => null,
        ];
    }
}
