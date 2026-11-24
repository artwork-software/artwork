<?php

namespace Artwork\Modules\Inventory\Models;

use Artwork\Core\Casts\TranslatedDateTimeCast;
use Artwork\Core\Database\Models\Model;
use Artwork\Modules\Inventory\Models\Traits\HasCategoryProperties;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $name
 * @property string $description
 * @property int $order
 * @property array $properties
 * @property \Illuminate\Database\Eloquent\Collection<InventorySubCategory> subCategories
 * @property \Illuminate\Database\Eloquent\Collection<\Artwork\Modules\Inventory\Models\InventoryArticle> articles
 * @extends \Illuminate\Database\Eloquent\Model
 */
class InventoryCategory extends Model
{
    use HasFactory;
    use HasCategoryProperties;

    protected $fillable = [
        'name',
        'show_in_shop',
    ];

    protected $casts = [
        'created_at' => TranslatedDateTimeCast::class,
        'show_in_shop' => 'boolean',
    ];

    /**
     * @return HasMany<InventorySubCategory, $this>
     */
    public function subCategories(): HasMany
    {
        return $this->hasMany(InventorySubCategory::class, 'inventory_category_id', 'id');
    }

    /**
     * @return HasMany<InventoryArticle, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(InventoryArticle::class, 'inventory_category_id', 'id');
    }
}
