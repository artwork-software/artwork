<?php

namespace Artwork\Modules\Inventory\Models\Traits;

use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasInventoryIdentifiers
{
    /**
     * Kennungen bleiben im Papierkorb erhalten und verschwinden erst mit dem endgültigen Löschen.
     */
    public static function bootHasInventoryIdentifiers(): void
    {
        static::forceDeleted(function (self $model): void {
            $model->identifiers()->delete();
        });
    }

    /**
     * @return MorphMany<InventoryIdentifier, $this>
     */
    public function identifiers(): MorphMany
    {
        return $this->morphMany(InventoryIdentifier::class, 'identifiable');
    }
}
