<?php

namespace Artwork\Modules\Inventory\Models;

use Artwork\Modules\Inventory\Enums\InventoryArticleImageRoleEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryArticleImage extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'inventory_article_id',
        'image',
        'thumbnail',
        'is_main_image',
        'role',
        'order',
        'optimized_at',
    ];

    protected $casts = [
        'is_main_image' => 'boolean',
        'role' => InventoryArticleImageRoleEnum::class,
        'optimized_at' => 'datetime',
    ];

    /**
     * Hauptbild zuerst, dann nach Ansicht (Vorderseite, Rückseite, Seite, Detail), Bilder ohne Ansicht zuletzt.
     *
     * @param Builder<InventoryArticleImage> $query
     */
    public function scopeInDisplayOrder(Builder $query): void
    {
        $cases = '';
        $bindings = [];
        foreach (InventoryArticleImageRoleEnum::values() as $position => $role) {
            $cases .= ' WHEN ? THEN ' . $position;
            $bindings[] = $role;
        }

        $query->orderBy('is_main_image', 'desc')
            ->orderByRaw('CASE role' . $cases . ' ELSE ' . count($bindings) . ' END', $bindings)
            ->orderBy('id');
    }

    /**
     * @return BelongsTo<InventoryArticle, $this>
     */
    public function inventoryArticle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(InventoryArticle::class, 'inventory_article_id', 'id');
    }

    /**
     * Get the absolute URL for the image.
     * This method should only be used for API requests.
     *
     * @return string
     */
    public function getAbsoluteImageUrl(): string
    {
        if (!$this->image) {
            return '';
        }

        return url(Storage::url($this->image));
    }
}
