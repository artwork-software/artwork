<?php

namespace Artwork\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $inventory_category_id
 * @property int|null $inventory_sub_category_id
 * @property string $name
 * @property bool $is_default
 * @property array<mixed>|null $filters
 * @property array<mixed>|null $tag_ids
 */
class InventoryArticleFilterPreset extends Model
{
    protected $fillable = [
        'user_id',
        'inventory_category_id',
        'inventory_sub_category_id',
        'name',
        'is_default',
        'filters',
        'tag_ids',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'filters' => 'array',
        'tag_ids' => 'array',
    ];
}
