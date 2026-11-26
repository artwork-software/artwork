<?php

namespace Artwork\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $inventory_shop_request_id
 * @property int $inventory_article_id
 * @property int $quantity
 * @property string|null $unit_price
 */
class InventoryShopRequestItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'inventory_shop_request_id',
        'inventory_article_id',
        'quantity',
        'unit_price',
        'detailed_article_ids',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'detailed_article_ids' => 'array',
        ];
    }

    /**
     * @return BelongsTo<InventoryShopRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(InventoryShopRequest::class, 'inventory_shop_request_id');
    }

    /**
     * Artikel im Papierkorb bleiben in der Anfrage sichtbar.
     *
     * @return BelongsTo<InventoryArticle, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(InventoryArticle::class, 'inventory_article_id')->withTrashed();
    }
}
