<?php

namespace Artwork\Modules\Inventory\Repositories;

use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Illuminate\Database\Eloquent\Collection;

class InventoryPropertyRepository
{
    public function all()
    {
        // Ref 1.41: globale Eigenschafts-Reihenfolge anwenden.
        return InventoryArticleProperties::ordered()->get();
    }

    public function filterable()
    {
        return InventoryArticleProperties::filterable()->ordered()->get();
    }

    /**
     * Die Eigenschaften, nach denen die Inventarübersicht filtern lässt: die der Kategorie und
     * Unterkategorie, ohne Kategorie alle filterbaren.
     *
     * @return Collection<int, InventoryArticleProperties>
     */
    public function filterableFor(?InventoryCategory $category, ?InventorySubCategory $subCategory): Collection
    {
        if ($category === null && $subCategory === null) {
            return $this->filterable();
        }

        $properties = new Collection();
        foreach ([$category, $subCategory] as $owner) {
            if ($owner !== null) {
                $properties = $properties->merge(
                    $owner->properties()->filterable()->orderBy('inventory_article_properties.order')->get()
                );
            }
        }

        return $properties->unique('id')->values();
    }

    public function find(int $id)
    {
        return InventoryArticleProperties::find($id);
    }
}
