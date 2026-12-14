<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hält die Felder der Artikel und das Feldschema ihrer Kategorie zusammen.
 *
 * Artikel kopieren die Eigenschaften ihrer Kategorie und Unterkategorie beim Anlegen. Ändert sich das
 * Schema später, trägt dieser Service fehlende Felder nach, räumt die Felder gestrichener Eigenschaften
 * ab (leere immer, gefüllte auf Wunsch) und liefert die Zahlen, mit denen die Einstellungen die Folgen
 * einer Änderung zeigen.
 */
class InventoryCategorySchemaService
{
    private const VALUES_TABLE = 'inventory_property_values';

    /** So steht eine nicht angehakte Checkbox in der Datenbank (Formulare senden "0", Altbestand "false") */
    private const UNCHECKED_VALUES = ['0', 'false', 'off'];

    /**
     * Anzahl der Artikel mit gefülltem Wert je Kategorie, Unterkategorie und Eigenschaft.
     *
     * Ein Artikel mit Einzelstücken zählt einmal, sobald eines seiner Einzelstücke einen Wert trägt.
     * Leere Werte und nicht angehakte Checkboxen zählen nicht, Artikel im Papierkorb auch nicht. Eine "0"
     * in einem Zahlenfeld ist dagegen ein Wert.
     *
     * @return Collection<int, array{
     *     category_id: int, sub_category_id: int|null, property_id: int, articles: int
     * }>
     */
    public function valueCounts(): Collection
    {
        $simple = DB::table(self::VALUES_TABLE . ' as pv')
            ->join('inventory_articles as a', 'a.id', '=', 'pv.inventory_propertyable_id')
            ->where('pv.inventory_propertyable_type', $this->articleMorph())
            ->whereNull('a.deleted_at')
            ->tap($this->filledOnly(...))
            ->select([
                'a.id as article_id',
                'a.inventory_category_id',
                'a.inventory_sub_category_id',
                'pv.inventory_article_property_id as property_id',
            ]);

        $detailed = DB::table(self::VALUES_TABLE . ' as pv')
            ->join('inventory_detailed_quantity_articles as d', 'd.id', '=', 'pv.inventory_propertyable_id')
            ->join('inventory_articles as a', 'a.id', '=', 'd.inventory_article_id')
            ->where('pv.inventory_propertyable_type', $this->detailMorph())
            ->whereNull('a.deleted_at')
            ->whereNull('d.deleted_at')
            ->tap($this->filledOnly(...))
            ->select([
                'a.id as article_id',
                'a.inventory_category_id',
                'a.inventory_sub_category_id',
                'pv.inventory_article_property_id as property_id',
            ]);

        return DB::query()
            ->fromSub($simple->unionAll($detailed), 'filled')
            ->groupBy('inventory_category_id', 'inventory_sub_category_id', 'property_id')
            ->selectRaw(
                'inventory_category_id, inventory_sub_category_id, property_id, '
                . 'count(distinct article_id) as articles'
            )
            ->get()
            ->map(static fn (object $row): array => [
                'category_id' => (int) $row->inventory_category_id,
                'sub_category_id' => $row->inventory_sub_category_id !== null
                    ? (int) $row->inventory_sub_category_id
                    : null,
                'property_id' => (int) $row->property_id,
                'articles' => (int) $row->articles,
            ]);
    }

    /**
     * Trägt allen Artikeln der Kategorie die Felder nach, die ihnen laut Schema fehlen.
     *
     * Vorhandene Werte bleiben unberührt. Neue Felder sind leer; nur für die in $defaultPropertyIds
     * genannten Eigenschaften wird der Standardwert der Zuordnung eingetragen. Eigenschaften mit
     * individuellem Wert (z. B. Seriennummern) und Datei-Eigenschaften bleiben immer leer.
     *
     * @param array<int, int> $defaultPropertyIds
     * @return int Anzahl der nachgetragenen Felder
     */
    public function addMissingPropertiesToArticles(InventoryCategory $category, array $defaultPropertyIds = []): int
    {
        $category->load(['properties', 'subCategories.properties']);

        // Kein Standardwert für individuelle Werte und für Dateien (dort stünde sonst Text statt einer Datei)
        $withoutDefaultIds = InventoryArticleProperties::query()
            ->where('individual_value', true)
            ->orWhere('type', 'file')
            ->pluck('id')
            ->all();
        $withDefault = array_diff($defaultPropertyIds, $withoutDefaultIds);

        $valueFor = static function (InventoryArticleProperties $property) use ($withDefault): string {
            if (!in_array($property->id, $withDefault, true)) {
                return '';
            }

            return (string) ($property->pivot->value ?? '');
        };

        $added = 0;
        $categoryPropertyIds = [];

        foreach ($category->properties as $property) {
            $categoryPropertyIds[] = $property->id;
            $added += $this->insertMissing($category->id, null, $property->id, $valueFor($property));
        }

        foreach ($category->subCategories as $subCategory) {
            foreach ($subCategory->properties as $property) {
                if (in_array($property->id, $categoryPropertyIds, true)) {
                    continue;
                }
                $added += $this->insertMissing($category->id, $subCategory->id, $property->id, $valueFor($property));
            }
        }

        return $added;
    }

    /**
     * Legt eine einzelne Eigenschaft als leeres Feld bei den Artikeln der Kategorie an, denen sie fehlt;
     * mit $subCategoryId nur bei den Artikeln dieser Unterkategorie.
     *
     * @return int Anzahl der nachgetragenen Felder
     */
    public function addPropertyToArticles(int $categoryId, ?int $subCategoryId, int $propertyId): int
    {
        return $this->insertMissing($categoryId, $subCategoryId, $propertyId, '');
    }

    /**
     * Entfernt Zuordnungen von Unterkategorien, deren Eigenschaft bereits die Kategorie führt.
     *
     * Altbestand: Früher ließ sich eine Eigenschaft in Kategorie und Unterkategorie zugleich führen, das Feld
     * stand dann doppelt im Artikel. Die Kategorie gilt ohnehin für alle ihre Unterkategorien; die Werte an
     * den Artikeln bleiben unberührt.
     *
     * @return int Anzahl der entfernten Zuordnungen
     */
    public function removeRedundantSubCategoryAssignments(InventoryCategory $category): int
    {
        $category->load(['properties', 'subCategories']);

        $categoryPropertyIds = $category->properties->pluck('id')->all();
        if ($categoryPropertyIds === []) {
            return 0;
        }

        $removed = 0;
        foreach ($category->subCategories as $subCategory) {
            $removed += $subCategory->properties()->detach($categoryPropertyIds);
        }

        return $removed;
    }

    /**
     * Entfernt die Werte der genannten Eigenschaften bei den Artikeln der Kategorie.
     *
     * $subCategoryId grenzt auf eine Unterkategorie ein. Mit $exceptSubCategoryIds bleiben Artikel der
     * genannten Unterkategorien verschont (dort kommt die Eigenschaft weiterhin über die Unterkategorie).
     *
     * Leere Felder (ohne Wert oder nicht angehakt) verschwinden immer, auch bei Artikeln im Papierkorb.
     * Gefüllte Werte fallen nur ohne $onlyEmpty weg, und dann nur bei Artikeln und Einzelstücken außerhalb
     * des Papierkorbs: das sind die, die die Folgen-Anzeige gezählt hat. Wer etwas wiederherstellt, findet
     * den Wert als Altfeld vor. Hochgeladene Dateien bleiben immer am Artikel, sie sollen nicht
     * stillschweigend verwaisen.
     *
     * @param array<int, int> $propertyIds
     * @param array<int, int> $exceptSubCategoryIds
     */
    public function purgePropertyValues(
        int $categoryId,
        array $propertyIds,
        ?int $subCategoryId = null,
        array $exceptSubCategoryIds = [],
        bool $onlyEmpty = false
    ): void {
        $types = InventoryArticleProperties::query()
            ->whereIn('id', $propertyIds)
            ->pluck('type', 'id');

        if ($types->isEmpty()) {
            return;
        }

        $articles = DB::table('inventory_articles')
            ->where('inventory_category_id', $categoryId)
            ->when($subCategoryId !== null, static fn (Builder $q) => $q
                ->where('inventory_sub_category_id', $subCategoryId))
            ->when($exceptSubCategoryIds !== [], static fn (Builder $q) => $q
                ->where(static fn (Builder $inner) => $inner
                    ->whereNull('inventory_sub_category_id')
                    ->orWhereNotIn('inventory_sub_category_id', $exceptSubCategoryIds)))
            ->pluck('deleted_at', 'id');

        foreach ($articles->keys()->chunk(1000) as $articleIds) {
            $details = DB::table('inventory_detailed_quantity_articles')
                ->whereIn('inventory_article_id', $articleIds)
                ->get(['id', 'inventory_article_id', 'deleted_at']);

            $this->deleteValues($this->articleMorph(), $articleIds, $types, false);
            $this->deleteValues($this->detailMorph(), $details->pluck('id'), $types, false);

            if ($onlyEmpty) {
                continue;
            }

            $liveArticleIds = $articleIds
                ->filter(static fn (int $id): bool => $articles->get($id) === null)
                ->values();
            $isLive = $liveArticleIds->flip();
            $liveDetailIds = $details
                ->filter(static fn (object $detail): bool => $detail->deleted_at === null
                    && $isLive->has($detail->inventory_article_id))
                ->pluck('id');

            $this->deleteValues($this->articleMorph(), $liveArticleIds, $types, true);
            $this->deleteValues($this->detailMorph(), $liveDetailIds, $types, true);
        }
    }

    /**
     * Löscht bei den genannten Artikeln bzw. Einzelstücken die leeren Felder der Eigenschaften, mit
     * $withFilled auch die gefüllten (Dateien ausgenommen).
     *
     * @param Collection<int, int> $ownerIds
     * @param Collection<int, string> $types Typ je Eigenschafts-ID
     */
    private function deleteValues(string $morph, Collection $ownerIds, Collection $types, bool $withFilled): void
    {
        $checkboxIds = $types->filter(static fn (?string $type): bool => $type === 'checkbox')->keys()->all();
        $deletableIds = $types->reject(static fn (?string $type): bool => $type === 'file')->keys()->all();

        foreach ($ownerIds->chunk(1000) as $chunk) {
            $values = static fn (): Builder => DB::table(self::VALUES_TABLE)
                ->where('inventory_propertyable_type', $morph)
                ->whereIn('inventory_propertyable_id', $chunk);

            if ($withFilled) {
                if ($deletableIds !== []) {
                    $values()->whereIn('inventory_article_property_id', $deletableIds)->delete();
                }
                continue;
            }

            $values()
                ->whereIn('inventory_article_property_id', $types->keys()->all())
                ->where(static fn (Builder $empty) => $empty
                    ->whereNull('value')
                    ->orWhere('value', '')
                    ->when($checkboxIds !== [], static fn (Builder $q) => $q
                        ->orWhere(static fn (Builder $unchecked) => $unchecked
                            ->whereIn('inventory_article_property_id', $checkboxIds)
                            ->whereIn('value', self::UNCHECKED_VALUES))))
                ->delete();
        }
    }

    /**
     * Legt das Feld bei allen Artikeln (bzw. Einzelstücken) des Bereichs an, die es noch nicht haben.
     * Der Papierkorb zählt mit: wer etwas wiederherstellt, bekommt dieselben Felder wie alle anderen.
     */
    private function insertMissing(int $categoryId, ?int $subCategoryId, int $propertyId, string $value): int
    {
        $now = now();
        $columns = [
            'inventory_article_property_id',
            'inventory_propertyable_type',
            'inventory_propertyable_id',
            'value',
            'created_at',
            'updated_at',
        ];

        $scope = static fn (Builder $query): Builder => $query
            ->where('a.inventory_category_id', $categoryId)
            ->when($subCategoryId !== null, static fn (Builder $q) => $q
                ->where('a.inventory_sub_category_id', $subCategoryId));

        $missing = static fn (Builder $query, string $morph, string $idColumn): Builder => $query
            ->whereNotExists(static fn (Builder $exists) => $exists
                ->selectRaw('1')
                ->from(self::VALUES_TABLE . ' as pv')
                ->whereColumn('pv.inventory_propertyable_id', $idColumn)
                ->where('pv.inventory_propertyable_type', $morph)
                ->where('pv.inventory_article_property_id', $propertyId));

        // Artikel ohne Einzelstücke tragen ihre Eigenschaften selbst
        $simple = $missing(
            $scope(DB::table('inventory_articles as a'))->where('a.is_detailed_quantity', false),
            $this->articleMorph(),
            'a.id'
        )->selectRaw('?, ?, a.id, ?, ?, ?', [$propertyId, $this->articleMorph(), $value, $now, $now]);

        // Bei Artikeln mit Einzelstücken hängen die Eigenschaften an jedem Einzelstück
        $detailed = $missing(
            $scope(DB::table('inventory_articles as a'))
                ->join('inventory_detailed_quantity_articles as d', 'd.inventory_article_id', '=', 'a.id')
                ->where('a.is_detailed_quantity', true),
            $this->detailMorph(),
            'd.id'
        )->selectRaw('?, ?, d.id, ?, ?, ?', [$propertyId, $this->detailMorph(), $value, $now, $now]);

        return DB::table(self::VALUES_TABLE)->insertUsing($columns, $simple)
            + DB::table(self::VALUES_TABLE)->insertUsing($columns, $detailed);
    }

    /**
     * Grenzt auf Werte ein, die als gefüllt gelten. Erwartet die Werte-Tabelle unter dem Alias `pv`.
     */
    private function filledOnly(Builder $query): void
    {
        $checkboxIds = InventoryArticleProperties::query()->where('type', 'checkbox')->select('id');

        $query
            ->whereNotNull('pv.value')
            ->where('pv.value', '!=', '')
            ->where(static fn (Builder $filled) => $filled
                ->whereNotIn('pv.inventory_article_property_id', $checkboxIds)
                ->orWhereNotIn('pv.value', self::UNCHECKED_VALUES));
    }

    private function articleMorph(): string
    {
        return (new InventoryArticle())->getMorphClass();
    }

    /**
     * Welche der genannten Eigenschaften für einen Artikel dieser Kategorie Pflicht sind: überall Pflicht
     * (Schalter an der Eigenschaft) oder Pflicht in der Zuordnung zur Kategorie bzw. Unterkategorie.
     * Führen beide die Eigenschaft (Altbestand), gilt die Zuordnung der Kategorie, wie im Artikelformular.
     * Checkboxen sind ausgenommen: nicht angehakt ist dort eine gültige Angabe.
     *
     * @param array<int, int|string> $propertyIds
     * @return list<int>
     */
    public function requiredPropertyIds(?int $categoryId, ?int $subCategoryId, array $propertyIds): array
    {
        $propertyIds = array_values(array_unique(array_map('intval', $propertyIds)));

        if ($propertyIds === []) {
            return [];
        }

        $requiredIn = static fn (string $morphClass, ?int $ownerId): Collection => $ownerId === null
            ? collect()
            : DB::table('inventory_category_property_values')
                ->where('inventory_category_propertyable_type', $morphClass)
                ->where('inventory_category_propertyable_id', $ownerId)
                ->whereIn('inventory_article_property_id', $propertyIds)
                ->pluck('is_required', 'inventory_article_property_id');

        $inCategory = $requiredIn((new InventoryCategory())->getMorphClass(), $categoryId);
        $inSubCategory = $requiredIn((new InventorySubCategory())->getMorphClass(), $subCategoryId);

        return InventoryArticleProperties::query()
            ->whereIn('id', $propertyIds)
            ->whereNotIn('type', ['checkbox', 'boolean'])
            ->get(['id', 'is_required'])
            ->filter(static fn (InventoryArticleProperties $property): bool => $property->is_required
                || (bool) ($inCategory->has($property->id)
                    ? $inCategory->get($property->id)
                    : $inSubCategory->get($property->id, false)))
            ->map(static fn (InventoryArticleProperties $property): int => (int) $property->id)
            ->values()
            ->all();
    }

    private function detailMorph(): string
    {
        return (new InventoryDetailedQuantityArticle())->getMorphClass();
    }
}
