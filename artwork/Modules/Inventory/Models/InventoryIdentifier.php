<?php

namespace Artwork\Modules\Inventory\Models;

use Artwork\Modules\Inventory\Enums\InventoryIdentifierContentModeEnum;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property string $identifiable_type
 * @property int $identifiable_id
 * @property InventoryIdentifierTypeEnum $type
 * @property string $value
 * @property InventoryIdentifierContentModeEnum $content_mode
 * @property bool $is_generated
 * @property int|null $created_by_id
 * @property-read InventoryArticle|InventoryDetailedQuantityArticle|null $identifiable
 */
class InventoryIdentifier extends Model
{
    use HasFactory;

    protected $fillable = [
        'identifiable_type',
        'identifiable_id',
        'type',
        'value',
        'content_mode',
        'is_generated',
        'created_by_id',
    ];

    protected $attributes = [
        'content_mode' => 'plain',
        'is_generated' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InventoryIdentifierTypeEnum::class,
            'content_mode' => InventoryIdentifierContentModeEnum::class,
            'is_generated' => 'boolean',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function identifiable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * Der Artikel, zu dem die Kennung gehört: bei einem Einzelstück dessen Hauptartikel.
     */
    public function article(): ?InventoryArticle
    {
        $owner = $this->identifiable;

        if ($owner instanceof InventoryDetailedQuantityArticle) {
            return $owner->article;
        }

        return $owner instanceof InventoryArticle ? $owner : null;
    }
}
