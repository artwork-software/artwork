<?php

namespace Artwork\Modules\Inventory\Services;

use App\Rules\InventoryPropertyFileValue;
use Artwork\Modules\Inventory\Enums\InventoryPropertyTypeEnum;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleFilterPreset;
use Artwork\Modules\Inventory\Models\InventoryArticleFilterState;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryPropertyValue;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Models\InventoryUserFilter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Anlegen, Ändern und Löschen von Artikeleigenschaften samt der Folgen für die Werte der Artikel.
 *
 * Die Eigenschaft selbst ist nur eine Definition. Was an ihr hängt, liegt in zwei Tabellen: die Werte
 * der Artikel und Einzelstücke (`inventory_property_values`) und die Zuordnungen zu Kategorien mit
 * ihren Standardwerten (`inventory_category_property_values`). Dieser Service hält beide beim Ändern
 * der Definition stimmig.
 */
class InventoryArticlePropertyService
{
    private const VALUES_TABLE = 'inventory_property_values';

    private const ASSIGNMENTS_TABLE = 'inventory_category_property_values';

    /** So steht eine nicht angehakte Checkbox in der Datenbank (Formulare senden "0", Altbestand "false") */
    private const UNCHECKED_VALUES = ['0', 'false', 'off'];

    public function __construct(private readonly InventoryCategoryService $categoryService)
    {
    }

    /**
     * Legt die Eigenschaft ans Ende der globalen Reihenfolge und ordnet sie auf Wunsch gleich zu.
     *
     * @param array<string, mixed> $attributes
     * @param array<int, int> $categoryIds
     * @param array<int, int> $subCategoryIds
     */
    public function create(
        array $attributes,
        array $categoryIds = [],
        array $subCategoryIds = []
    ): InventoryArticleProperties {
        return DB::transaction(function () use ($attributes, $categoryIds, $subCategoryIds) {
            $property = InventoryArticleProperties::create([
                ...$attributes,
                'order' => ((int) InventoryArticleProperties::query()->max('order')) + 1,
            ]);

            if ($categoryIds !== [] || $subCategoryIds !== []) {
                $this->categoryService->assignProperty($property, $categoryIds, $subCategoryIds);
            }

            return $property;
        });
    }

    /**
     * Speichert die Definition. Umbenannte Auswahlwerte werden an Artikeln, Einzelstücken und in den
     * Standardwerten der Kategorien mitgezogen, damit dort kein Wert stehen bleibt, den es nicht mehr gibt.
     * Bei einem Typwechsel (nur ohne gefüllte Werte erlaubt) werden die Reste des alten Typs geleert.
     *
     * @param array<string, mixed> $attributes
     * @param array<int, array{from: string, to: string}> $renames
     */
    public function update(InventoryArticleProperties $property, array $attributes, array $renames = []): void
    {
        DB::transaction(function () use ($property, $attributes, $renames): void {
            $typeChanged = array_key_exists('type', $attributes) && $attributes['type'] !== $property->type;
            $pricesProvided = array_key_exists('value_prices', $attributes);

            $property->update($attributes);
            $this->reconcileValuePrices($property, $pricesProvided ? [] : $renames);

            if ($typeChanged) {
                $this->clearLeftoversOfFormerType($property);
            }

            $this->renameValues($property, $renames);
        });
    }

    /**
     * Hält die Verleihpreise je Antwort passend zur Definition. Die Preisermittlung findet eine Regel über
     * den Text der Antwort: eine umbenannte Antwort nimmt ihren Preis deshalb mit, eine entfernte verliert
     * ihn, und ein Typ ohne Preise führt keine Regeln mehr.
     *
     * @param array<int, array{from: string, to: string}> $renames nur anwenden, wenn die Preise nicht
     *     mitgeschickt wurden: mitgeschickte Preise tragen schon die neuen Namen
     */
    private function reconcileValuePrices(InventoryArticleProperties $property, array $renames): void
    {
        $rules = $property->value_prices;

        if (!is_array($rules) || $rules === []) {
            return;
        }

        if ($property->type === 'checkbox') {
            $reconciled = [array_values($rules)[0]];
        } elseif ($property->type === 'selection') {
            $newNames = collect($renames)->pluck('to', 'from')->all();
            $selectValues = array_map('strval', (array) ($property->select_values ?? []));
            $seen = [];
            $reconciled = [];

            foreach ($rules as $rule) {
                if (!is_array($rule)) {
                    continue;
                }

                $value = (string) ($rule['value'] ?? '');
                $value = $newNames[$value] ?? $value;

                // jede Antwort höchstens eine Regel, und nur Antworten, die es in der Liste gibt
                if (isset($seen[$value]) || !in_array($value, $selectValues, true)) {
                    continue;
                }

                $seen[$value] = true;
                $reconciled[] = [...$rule, 'value' => $value];
            }
        } else {
            $reconciled = [];
        }

        if ($reconciled !== $rules) {
            $property->update(['value_prices' => $reconciled === [] ? null : $reconciled]);
        }
    }

    /**
     * Löscht die Eigenschaft. Ihre Werte und Zuordnungen entfernt die Datenbank mit; die hochgeladenen
     * Dateien einer Datei-Eigenschaft räumt dieser Aufruf ab, sofern kein anderer Wert mehr auf sie zeigt.
     */
    public function delete(InventoryArticleProperties $property): void
    {
        $paths = $property->type === InventoryPropertyTypeEnum::FILE->value
            ? InventoryPropertyValue::query()
                ->where('inventory_article_property_id', $property->id)
                ->whereNotNull('value')
                ->where('value', '!=', '')
                ->pluck('value')
                ->unique()
            : collect();

        $property->delete();

        if ($paths->isEmpty()) {
            return;
        }

        // Dieselbe Datei hängt nach dem Duplizieren an mehreren Artikeln: was noch ein Wert trägt, bleibt
        $stillUsed = $paths->chunk(500)
            ->flatMap(static fn (Collection $chunk) => InventoryPropertyValue::query()
                ->whereIn('value', $chunk->all())
                ->pluck('value'))
            ->flip();

        foreach ($paths as $path) {
            if ($stillUsed->has($path)) {
                continue;
            }

            // Die Eigenschaft ist schon gelöscht: eine Datei, die sich nicht entfernen lässt, darf das
            // Löschen nicht als Fehler erscheinen lassen
            try {
                $this->deleteUploadedFile((string) $path);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Eigenschaften, für die irgendwo ein Wert eingetragen ist, auch an Artikeln im Papierkorb. Ihr Typ
     * lässt sich nicht mehr ändern: die vorhandenen Werte passten nicht zum neuen Typ.
     *
     * @return list<int>
     */
    public function propertyIdsWithValues(): array
    {
        return DB::table(self::VALUES_TABLE . ' as pv')
            ->tap($this->filledOnly(...))
            ->distinct()
            ->pluck('pv.inventory_article_property_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function hasValues(InventoryArticleProperties $property): bool
    {
        return DB::table(self::VALUES_TABLE . ' as pv')
            ->where('pv.inventory_article_property_id', $property->id)
            ->tap($this->filledOnly(...))
            ->exists();
    }

    /**
     * Wie viele Artikel je Auswahlwert: zeigt vor dem Entfernen eines Werts, wen es trifft.
     *
     * Ein Artikel mit Einzelstücken zählt je Wert einmal. Artikel im Papierkorb zählen nicht.
     *
     * @return array<int, array<string, int>> Eigenschafts-ID → Wert → Anzahl Artikel
     */
    public function selectionValueUsage(): array
    {
        $selectionIds = InventoryArticleProperties::query()->where('type', 'selection')->select('id');

        $simple = DB::table(self::VALUES_TABLE . ' as pv')
            ->join('inventory_articles as a', 'a.id', '=', 'pv.inventory_propertyable_id')
            ->where('pv.inventory_propertyable_type', (new InventoryArticle())->getMorphClass())
            ->whereNull('a.deleted_at')
            ->whereIn('pv.inventory_article_property_id', $selectionIds)
            ->whereNotNull('pv.value')
            ->where('pv.value', '!=', '')
            ->select(['a.id as article_id', 'pv.inventory_article_property_id as property_id', 'pv.value']);

        $detailed = DB::table(self::VALUES_TABLE . ' as pv')
            ->join('inventory_detailed_quantity_articles as d', 'd.id', '=', 'pv.inventory_propertyable_id')
            ->join('inventory_articles as a', 'a.id', '=', 'd.inventory_article_id')
            ->where('pv.inventory_propertyable_type', (new InventoryDetailedQuantityArticle())->getMorphClass())
            ->whereNull('a.deleted_at')
            ->whereNull('d.deleted_at')
            ->whereIn('pv.inventory_article_property_id', $selectionIds)
            ->whereNotNull('pv.value')
            ->where('pv.value', '!=', '')
            ->select(['a.id as article_id', 'pv.inventory_article_property_id as property_id', 'pv.value']);

        $usage = [];

        DB::query()
            ->fromSub($simple->unionAll($detailed), 'chosen')
            // Binär gruppiert: "rot" und "Rot" sind zwei Werte, wie in der Werteliste auch
            ->groupByRaw('property_id, CAST(value AS BINARY)')
            ->selectRaw('property_id, CAST(value AS BINARY) as chosen_value, count(distinct article_id) as articles')
            ->get()
            ->each(static function (object $row) use (&$usage): void {
                $usage[(int) $row->property_id][(string) $row->chosen_value] = (int) $row->articles;
            });

        return $usage;
    }

    /**
     * Benennt Werte in einem einzigen Schritt um, damit auch ein Tausch (A wird B, B wird A) stimmt.
     *
     * @param array<int, array{from: string, to: string}> $renames
     */
    private function renameValues(InventoryArticleProperties $property, array $renames): void
    {
        $renames = collect($renames)->filter(static fn (array $rename): bool => $rename['from'] !== $rename['to']);

        if ($renames->isEmpty()) {
            return;
        }

        $cases = str_repeat('WHEN ? THEN ? ', $renames->count());
        $pairs = $renames->flatMap(static fn (array $rename): array => [$rename['from'], $rename['to']])->all();
        $from = $renames->pluck('from')->values()->all();
        $placeholders = implode(', ', array_fill(0, count($from), '?'));

        // Verglichen wird binär, also genau der Wert aus der Liste: die Kollation der Spalte hielte sonst
        // "Tur" und "Tür" oder "rot" und "Rot" für gleich und zöge fremde Werte mit
        $matches = 'CAST(value AS BINARY) in (' . $placeholders . ')';

        // Kategorien, deren Standardwert sich dabei ändert: ein offener Entwurf im Kategorien-Editor
        // soll beim Speichern merken, dass sein Stand veraltet ist
        $touchedAssignments = DB::table(self::ASSIGNMENTS_TABLE)
            ->where('inventory_article_property_id', $property->id)
            ->whereRaw($matches, $from)
            ->get(['inventory_category_propertyable_type as type', 'inventory_category_propertyable_id as id']);

        $articleIds = $this->articleIdsWithValues($property, $matches, $from);

        foreach ([self::VALUES_TABLE, self::ASSIGNMENTS_TABLE] as $table) {
            DB::update(
                'update ' . DB::getTablePrefix() . $table
                . ' set value = CASE CAST(value AS BINARY) ' . $cases . 'ELSE value END '
                . 'where inventory_article_property_id = ? and ' . $matches,
                [...$pairs, $property->id, ...$from]
            );
        }

        $this->touchCategories($touchedAssignments);
        $this->renameInSavedFilters($property, $renames->pluck('to', 'from')->all());

        // Die Werte stehen im Suchindex der Artikel: ohne neuen Eintrag fände die Suche weiter den alten Namen
        if ($articleIds !== []) {
            DB::afterCommit(static function () use ($articleIds): void {
                InventoryArticle::query()->whereIn('id', $articleIds)->searchable();
            });
        }
    }

    /**
     * Gespeicherte Filter der Inventarübersicht merken sich den Wert als Text. Ohne diesen Schritt suchte
     * ein Filter nach dem alten Namen und fände nichts mehr.
     *
     * @param array<string, string> $renames alter Wert → neuer Wert
     */
    private function renameInSavedFilters(InventoryArticleProperties $property, array $renames): void
    {
        $renamed = static fn (mixed $value): mixed => is_string($value) && array_key_exists($value, $renames)
            ? $renames[$value]
            : $value;

        // Filter je Person: Eigenschafts-ID → Wert (ältere Einträge als ['value' => Wert])
        InventoryUserFilter::query()->whereNotNull('property_filters')->lazyById()
            ->each(static function (InventoryUserFilter $filter) use ($property, $renamed): void {
                $filters = $filter->property_filters;
                $key = (string) $property->id;

                if (!is_array($filters) || !array_key_exists($key, $filters)) {
                    return;
                }

                $before = $filters[$key];
                $filters[$key] = is_array($before) && array_key_exists('value', $before)
                    ? [...$before, 'value' => $renamed($before['value'])]
                    : $renamed($before);

                if ($filters[$key] !== $before) {
                    $filter->property_filters = $filters;
                    $filter->saveQuietly();
                }
            });

        // Filtervorlagen und der zuletzt gesetzte Filter: Liste aus [property_id, operator, value]
        foreach ([InventoryArticleFilterPreset::class, InventoryArticleFilterState::class] as $model) {
            $model::query()->whereNotNull('filters')->lazyById()
                ->each(static function (Model $saved) use ($property, $renamed): void {
                    $filters = $saved->filters;

                    if (!is_array($filters)) {
                        return;
                    }

                    $after = array_map(
                        static fn (mixed $filter): mixed => is_array($filter)
                            && (int) ($filter['property_id'] ?? 0) === (int) $property->id
                            && array_key_exists('value', $filter)
                                ? [...$filter, 'value' => $renamed($filter['value'])]
                                : $filter,
                        $filters
                    );

                    if ($after !== $filters) {
                        $saved->filters = $after;
                        $saved->saveQuietly();
                    }
                });
        }
    }

    /**
     * Artikel, die einen der Werte selbst oder an einem Einzelstück tragen.
     *
     * @param array<int, string> $bindings
     * @return list<int>
     */
    private function articleIdsWithValues(InventoryArticleProperties $property, string $matches, array $bindings): array
    {
        $owners = DB::table(self::VALUES_TABLE)
            ->where('inventory_article_property_id', $property->id)
            ->whereRaw($matches, $bindings)
            ->get(['inventory_propertyable_type as type', 'inventory_propertyable_id as id']);

        $detailedMorph = (new InventoryDetailedQuantityArticle())->getMorphClass();
        [$detailed, $articles] = $owners->partition(static fn (object $owner): bool => $owner->type === $detailedMorph);

        return $articles->pluck('id')
            ->merge(DB::table('inventory_detailed_quantity_articles')
                ->whereIn('id', $detailed->pluck('id'))
                ->pluck('inventory_article_id'))
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Nach einem Typwechsel: nicht angehakte Checkboxen ("0") und Standardwerte der Kategorien stammen
     * vom alten Typ und stünden sonst als Text im neuen Feld.
     */
    private function clearLeftoversOfFormerType(InventoryArticleProperties $property): void
    {
        DB::table(self::VALUES_TABLE)
            ->where('inventory_article_property_id', $property->id)
            ->whereIn('value', self::UNCHECKED_VALUES)
            ->update(['value' => '']);

        $defaults = DB::table(self::ASSIGNMENTS_TABLE)
            ->where('inventory_article_property_id', $property->id)
            ->whereNotNull('value')
            ->where('value', '!=', '');

        $touchedAssignments = (clone $defaults)
            ->get(['inventory_category_propertyable_type as type', 'inventory_category_propertyable_id as id']);

        if ($touchedAssignments->isEmpty()) {
            return;
        }

        $defaults->update(['value' => '']);
        $this->touchCategories($touchedAssignments);
    }

    /**
     * @param Collection<int, object{type: string, id: int}> $assignments
     */
    private function touchCategories(Collection $assignments): void
    {
        $subCategoryMorph = (new InventorySubCategory())->getMorphClass();
        [$subCategories, $categories] = $assignments->partition(
            static fn (object $assignment): bool => $assignment->type === $subCategoryMorph
        );

        $categoryIds = $categories->pluck('id')
            ->merge(InventorySubCategory::query()
                ->whereIn('id', $subCategories->pluck('id'))
                ->pluck('inventory_category_id'))
            ->unique();

        InventoryCategory::query()->whereIn('id', $categoryIds)->get()->each->touch();
    }

    /**
     * Rührt nur genau eine Datei in einem Upload-Ordner der Eigenschafts-Uploads an.
     */
    private function deleteUploadedFile(string $path): void
    {
        if (!InventoryPropertyFileValue::isSafePath($path)) {
            return;
        }

        if (Storage::exists($path)) {
            Storage::delete($path);
            Storage::deleteDirectory(dirname($path));
        }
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
}
