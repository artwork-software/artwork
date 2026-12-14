<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\InternalIssue\Models\InternalIssue;
use Carbon\Carbon;
use Illuminate\Notifications\DatabaseNotification;
use Artwork\Modules\Inventory\Enums\InventoryArticleImageRoleEnum;
use Artwork\Modules\Inventory\Http\Requests\StoreInventoryArticleRequest;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryArticleRequest;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Inventory\Repositories\InventoryArticleRepository;
use Artwork\Modules\Inventory\Services\TypeNumberGenerator;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Repositories\InventoryCategoryRepository;
use Artwork\Modules\MaterialSet\Models\MaterialSetItem;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class InventoryArticleService
{
    /**
     * @param InventoryArticleRepository $articleRepository
     */
    public function __construct(
        protected readonly InventoryArticleRepository $articleRepository,
        protected readonly AuthManager $auth,
    ) {
    }

    /**
     * Get paginated list of articles with optional filters
     *
     * @param InventoryCategory|null $category
     * @param InventorySubCategory|null $subCategory
     * @param string|null $search
     * @return LengthAwarePaginator
     * @throws \JsonException
     */
    /**
     * Ein einzelner Artikel in derselben Form wie ein Eintrag der Artikelliste, etwa für das
     * Artikel-Detail nach einem Scan.
     */
    public function findForDetail(int $articleId): ?InventoryArticle
    {
        return InventoryArticle::query()
            ->with([
                'category.properties',
                'subCategory.properties',
                'properties',
                'images' => function ($query): void {
                    $query->orderBy('is_main_image', 'desc')->orderBy('id');
                },
                'statusValues',
                'detailedArticleQuantities.status',
                'detailedArticleQuantities.properties',
                'tags',
                // nur die IDs: die Antwort geht an jede angemeldete Person
                'tags.allowedUsers:id',
                'tags.allowedDepartments:id',
            ])
            ->find($articleId);
    }

    /**
     * Von Hand gesetzter Verleihpreis aus dem Formular; ein leeres Feld entfernt ihn.
     */
    private function priceOverrideFrom(\Illuminate\Http\Request $request): ?float
    {
        $value = $request->input('price_override');

        return $value === null || $value === '' ? null : round((float) $value, 2);
    }

    public function getArticleList(
        ?InventoryCategory $category = null,
        ?InventorySubCategory $subCategory = null,
        ?string $search = '',
        ?array $resolvedFilters = null,
        ?array $resolvedTagIds = null,
        ?int $statusId = null,
        ?int $searchPropertyId = null,
        ?int $perPage = null,
        ?string $sort = null,
        ?string $direction = null,
        ?int $roomId = null
    ): LengthAwarePaginator {
        $query = $this->filteredListQuery(
            $category,
            $subCategory,
            $search,
            $resolvedFilters,
            $resolvedTagIds,
            $statusId,
            $searchPropertyId,
            $sort,
            $direction,
            $roomId
        );

        $query->with([
            'category.properties',
            'subCategory.properties',
            'properties',
            'images' => function ($query): void {
                $query->orderBy('is_main_image', 'desc')->orderBy('id');
            },
            'statusValues',
            'detailedArticleQuantities.status',
            'detailedArticleQuantities.properties',
            'tags',
            'tags.allowedUsers',
            'tags.allowedDepartments',
        ]);

        // Cap page size to avoid loading the whole inventory incl. relations at once.
        $perPage ??= (int) Request::get('per_page', Request::integer('entitiesPerPage', 50));
        $perPage = min(max($perPage, 1), 100);
        $articles = $query->paginate($perPage);

        // Seite hinter dem Ende (Filter geändert, Artikel gelöscht, alter Link): letzte vorhandene Seite
        // liefern statt einer leeren Liste, die wie "keine Treffer" aussieht.
        if ($articles->isEmpty() && $articles->total() > 0 && $articles->currentPage() > $articles->lastPage()) {
            $articles = $query->paginate($perPage, ['*'], 'page', $articles->lastPage());
        }

        return $articles;
    }

    /**
     * Spalten, nach denen die Artikelübersicht sortiert werden darf (Anfragewert => Tabellenspalte).
     */
    public const array SORTABLE_COLUMNS = [
        'name' => 'inventory_articles.name',
        'quantity' => 'inventory_articles.quantity',
        'inventory_number' => 'inventory_articles.inventory_number',
        'created_at' => 'inventory_articles.created_at',
    ];

    /**
     * Gefilterte und sortierte Artikel: gemeinsame Grundlage für Übersicht und Excel-Export, damit
     * beide dieselben Filter anwenden.
     *
     * @param array<int, mixed>|null $resolvedFilters
     * @param array<int, int>|null $resolvedTagIds
     * @throws \JsonException
     */
    protected function filteredListQuery(
        ?InventoryCategory $category,
        ?InventorySubCategory $subCategory,
        ?string $search,
        ?array $resolvedFilters,
        ?array $resolvedTagIds,
        ?int $statusId,
        ?int $searchPropertyId,
        ?string $sort = null,
        ?string $direction = null,
        ?int $roomId = null
    ): Builder {
        $query = $this->buildArticleQuery($category, $subCategory, $search, $searchPropertyId);

        // Property-Filter
        $query = $this->articleRepository->applyFilters($query, $resolvedFilters ?? []);

        // Tag-Filter
        $tagIds = $resolvedTagIds ?? [];
        if (!empty($tagIds)) {
            $query->whereHas('tags', function ($q) use ($tagIds): void {
                $q->whereIn('inventory_tags.id', $tagIds);
            });
        }

        // Status-Filter: nur Artikel mit mindestens Menge 1 bei diesem Status
        $this->applyStatusFilter($query, $statusId);
        $this->applyRoomFilter($query, $roomId);

        if ($sort !== null && array_key_exists($sort, self::SORTABLE_COLUMNS)) {
            // Gewählte Sortierung gilt über alle Kategorien hinweg; unbekannte Werte fallen auf die
            // Standardreihenfolge zurück, die Spalte kommt nie ungeprüft aus der Anfrage.
            $query->orderBy(self::SORTABLE_COLUMNS[$sort], $direction === 'desc' ? 'desc' : 'asc')
                ->orderBy('inventory_articles.id', 'asc');
        } else {
            $this->applyStableOrdering($query, $category, $subCategory);
        }

        return $query;
    }

    /**
     * Alle Artikel der gefilterten Übersicht (ohne Seitenaufteilung) für den Excel-Export,
     * wahlweise eingeschränkt auf eine Auswahl.
     *
     * @param array<int, mixed>|null $resolvedFilters
     * @param array<int, int>|null $resolvedTagIds
     * @param array<int, int> $ids
     * @return Collection<int, InventoryArticle>
     * @throws \JsonException
     */
    public function getArticlesForExport(
        ?InventoryCategory $category,
        ?InventorySubCategory $subCategory,
        ?string $search,
        ?array $resolvedFilters,
        ?array $resolvedTagIds,
        ?int $statusId,
        ?int $searchPropertyId,
        ?string $sort = null,
        ?string $direction = null,
        array $ids = []
    ): Collection {
        $query = $this->filteredListQuery(
            $category,
            $subCategory,
            $search,
            $resolvedFilters,
            $resolvedTagIds,
            $statusId,
            $searchPropertyId,
            $sort,
            $direction
        );

        if ($ids !== []) {
            $query->whereIn('inventory_articles.id', $ids);
        }

        return $query->with(['category', 'subCategory', 'properties', 'statusValues',
            'detailedArticleQuantities', 'tags'])->get();
    }

    /**
     * Status-Filter anwenden: nur Artikel mit mindestens Menge 1 bei diesem Status
     * (Haupt-Artikel per Pivot-Wert oder Detail-Artikel per Menge).
     */
    protected function applyStatusFilter(Builder $query, ?int $statusId): void
    {
        if ($statusId === null) {
            return;
        }

        $query->where(function (Builder $q) use ($statusId): void {
            $q->whereHas('statusValues', function ($sq) use ($statusId): void {
                $sq->where('inventory_article_status_id', $statusId)
                   ->where('inventory_article_status_values.value', '>=', 1);
            })
            ->orWhereHas('detailedArticleQuantities', function ($sq) use ($statusId): void {
                $sq->where('inventory_article_status_id', $statusId)
                   ->where('quantity', '>=', 1);
            });
        });
    }

    /**
     * Raum-Filter: Artikel, deren Raum-Eigenschaft (am Artikel oder an einer Einzelposition) auf diesen
     * Raum zeigt.
     */
    protected function applyRoomFilter(Builder $query, ?int $roomId): void
    {
        if ($roomId === null) {
            return;
        }

        $inRoom = static function ($properties) use ($roomId): void {
            $properties->where('inventory_article_properties.type', 'room')
                ->where('inventory_property_values.value', (string) $roomId);
        };

        $query->where(static function (Builder $q) use ($inRoom): void {
            $q->whereHas('properties', $inRoom)
                ->orWhereHas('detailedArticleQuantities.properties', $inRoom);
        });
    }

    /**
     * Liefert die IDs ALLER Artikel (über alle Kategorien hinweg), die den aktuell
     * aufgelösten Filtern/Tags/Status/der Suche entsprechen. Wird genutzt, um die
     * Kategorie-Sidebar auf relevante Kategorien einzuschränken.
     *
     * @return array<int, int>
     * @throws \JsonException
     */
    public function getFilteredArticleIds(
        ?string $search = '',
        ?array $resolvedFilters = null,
        ?array $resolvedTagIds = null,
        ?int $statusId = null,
        ?int $searchPropertyId = null
    ): array {
        // Bewusst OHNE Kategorie/Subkategorie: die Sidebar zeigt alle Kategorien,
        // daher muss die Filter-Menge global (kategorieübergreifend) bestimmt werden.
        $query = $this->buildArticleQuery(null, null, $search, $searchPropertyId);

        $filters = $resolvedFilters ?? [];
        $query = $this->articleRepository->applyFilters($query, $filters);

        $tagIds = $resolvedTagIds ?? [];
        if (!empty($tagIds)) {
            $query->whereHas('tags', function ($q) use ($tagIds): void {
                $q->whereIn('inventory_tags.id', $tagIds);
            });
        }

        $this->applyStatusFilter($query, $statusId);

        return $query->pluck('inventory_articles.id')->all();
    }

    protected function applyStableOrdering(
        Builder $query,
        ?InventoryCategory $category,
        ?InventorySubCategory $subCategory
    ): void {
        // Wenn eine Subkategorie fix ist: innerhalb einfach nach Name
        if ($subCategory) {
            $query->orderBy('inventory_articles.name', 'asc')
                ->orderBy('inventory_articles.id', 'asc');
            return;
        }

        // Wenn Kategorie fix ist: nach Subkategorie-Name, dann Artikelname
        if ($category) {
            $query->leftJoin(
                'inventory_sub_categories as isc',
                'isc.id',
                '=',
                'inventory_articles.inventory_sub_category_id'
            )
                ->select('inventory_articles.*')
                ->orderBy('isc.name', 'asc')
                ->orderBy('inventory_articles.name', 'asc')
                ->orderBy('inventory_articles.id', 'asc');
            return;
        }

        // Global: Kategorie -> Subkategorie -> Artikelname
        $query->leftJoin('inventory_categories as ic', 'ic.id', '=', 'inventory_articles.inventory_category_id')
            ->leftJoin('inventory_sub_categories as isc', 'isc.id', '=', 'inventory_articles.inventory_sub_category_id')
            ->select('inventory_articles.*')
            ->orderBy('ic.name', 'asc')
            ->orderBy('isc.name', 'asc')
            ->orderBy('inventory_articles.name', 'asc')
            ->orderBy('inventory_articles.id', 'asc');
    }


    /**
     * Build the base query for article list with filters
     *
     * @param InventoryCategory|null $category
     * @param InventorySubCategory|null $subCategory
     * @param string|null $search
     * @return Builder|HasMany
     */
    protected function buildArticleQuery(
        ?InventoryCategory $category = null,
        ?InventorySubCategory $subCategory = null,
        ?string $search = '',
        ?int $searchPropertyId = null
    ): Builder {
        $query = $this->articleRepository->baseQuery()->withoutTrashed();

        // Kategorie/Subkategorie IMMER anwenden (auch bei Search)
        if ($category) {
            $query->where('inventory_articles.inventory_category_id', $category->id);
        }

        if ($subCategory) {
            $query->where('inventory_articles.inventory_sub_category_id', $subCategory->id);
        }

        // Search anwenden (innerhalb der gewählten Kategorie/Subkategorie)
        if (!empty($search)) {
            // Ref 1.28: Wildcard- oder attribut-scoped Suche per SQL, sonst Meilisearch.
            if ($searchPropertyId !== null || str_contains($search, '*')) {
                $ids = $this->articleRepository->searchAdvanced($search, $searchPropertyId)->pluck('id');
            } else {
                $ids = $this->articleRepository->search($search)->pluck('id');
            }
            $query->whereIn('inventory_articles.id', $ids);
        }

        return $query;
    }

    /**
     * Count all inventory articles
     *
     * @return int
     */
    public function count(): int
    {
        return $this->articleRepository->count();
    }

    /**
     * Volltextsuche für die Artikelauswahl; fällt auf SQL zurück, solange der Meilisearch-Index fehlt.
     *
     * @return Collection<int, InventoryArticle>
     */
    public function searchArticles(string $term, int $limit): Collection
    {
        return $this->articleRepository->search($term, $limit);
    }

    /**
     * Summiert Status-Zähler:
     * - Haupt-Artikel:  pivot->value
     * - Detail-Artikel: detailedArticleQuantities.quantity (gruppiert nach deren Status)
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCountsByStatus($articles): array
    {

        // 1) Aggregation Haupt-Artikel (Pivot->value)
        $main = $articles
            ->flatMap(static fn ($article) => $article->statusValues->map(static fn ($status) => [
                'id'    => (int) $status->id,
                'name'  => $status->name,
                'color' => $status->color ?? '#ccc',
                'count' => (int) ($status->pivot->value ?? 0),
            ]))
            ->groupBy('id')
            ->map(static fn ($rows) => [
                'name'  => $rows->first()['name'],
                'color' => $rows->first()['color'] ?? '#ccc',
                'count' => $rows->sum('count'),
            ]);

        // 2) Aggregation Detail-Artikel (quantity pro Detail-Status)
        $detail = $articles
            ->flatMap(static fn ($article) => $article->detailedArticleQuantities
                ->filter(static fn ($d) => $d->status !== null)
                ->map(static fn ($d) => [
                    'id'    => (int) $d->status->id,
                    'name'  => $d->status->name,
                    'color' => $d->status->color ?? '#ccc',
                    'count' => (int) ($d->quantity ?? 0),
                ]))
            ->groupBy('id')
            ->map(static fn ($rows) => [
                'name'  => $rows->first()['name'],
                'color' => $rows->first()['color'] ?? '#ccc',
                'count' => $rows->sum('count'),
            ]);

        // 3) Mergen: Haupt-Artikel + Detail-Artikel addieren
        $merged = $main->toArray();
        foreach ($detail as $id => $row) {
            if (!isset($merged[$id])) {
                $merged[$id] = ['name' => $row['name'], 'count' => 0];
            }
            $merged[$id]['count'] += $row['count'];
        }

        ksort($merged, SORT_NUMERIC);
        return $merged;
    }

    /**
     * Performante SQL-Aggregation der Status-Zähler über ALLE gefilterten Artikel.
     */
    public function getCountsByStatusAggregated(
        ?InventoryCategory $category = null,
        ?InventorySubCategory $subCategory = null,
        ?string $search = '',
        ?array $resolvedFilters = null,
        ?array $resolvedTagIds = null,
        ?int $searchPropertyId = null,
    ): array {
        $query = $this->buildArticleQuery($category, $subCategory, $search, $searchPropertyId);

        $filters = $resolvedFilters ?? [];
        $query = $this->articleRepository->applyFilters($query, $filters);

        $tagIds = $resolvedTagIds ?? [];
        if (!empty($tagIds)) {
            $query->whereHas('tags', fn($q) => $q->whereIn('inventory_tags.id', $tagIds));
        }

        $articleIds = $query->select('inventory_articles.id');

        // 1) Haupt-Artikel: Pivot-Tabelle summieren
        $main = DB::table('inventory_article_status_values as sv')
            ->join('inventory_article_statuses as s', 's.id', '=', 'sv.inventory_article_status_id')
            ->whereIn('sv.inventory_article_id', $articleIds)
            ->groupBy('s.id', 's.name', 's.color', 's.order')
            ->select([
                's.id',
                's.name',
                's.color',
                's.order',
                DB::raw('COALESCE(SUM(sv.value), 0) as total'),
            ])
            ->get()
            ->keyBy('id');

        // 2) Detail-Artikel: detailed_quantity summieren
        $detail = DB::table('inventory_detailed_quantity_articles as dq')
            ->join('inventory_article_statuses as s', 's.id', '=', 'dq.inventory_article_status_id')
            ->whereIn('dq.inventory_article_id', $articleIds)
            ->whereNotNull('dq.inventory_article_status_id')
            ->groupBy('s.id', 's.name', 's.color', 's.order')
            ->select([
                's.id',
                's.name',
                's.color',
                's.order',
                DB::raw('COALESCE(SUM(dq.quantity), 0) as total'),
            ])
            ->get()
            ->keyBy('id');

        // 3) Mergen
        $merged = [];
        foreach ($main as $id => $row) {
            $merged[$id] = [
                'name'  => $row->name,
                'color' => $row->color ?? '#ccc',
                'order' => (int) ($row->order ?? 0),
                'count' => (int) $row->total,
            ];
        }
        foreach ($detail as $id => $row) {
            if (!isset($merged[$id])) {
                $merged[$id] = [
                    'name'  => $row->name,
                    'color' => $row->color ?? '#ccc',
                    'order' => (int) ($row->order ?? 0),
                    'count' => 0,
                ];
            }
            $merged[$id]['count'] += (int) $row->total;
        }

        // Ref 1.29: nach konfigurierbarer Status-Reihenfolge (`order`) sortieren,
        // Schlüssel (Status-IDs) bleiben erhalten.
        uasort($merged, fn($a, $b) => ($a['order'] <=> $b['order']));
        return $merged;
    }



    /**
     * Store a new inventory article with all related data
     *
     * @param StoreInventoryArticleRequest $request
     * @return InventoryArticle
     */
    /**
     * Gesamtmenge bei Einzelinventar-Artikeln IMMER aus der Summe der eingereichten
     * Einzelbestände ableiten — der manuelle Abgleich soll entfallen und ein manipulierter
     * quantity-Wert im Request darf die Summe nicht überschreiben (Abnahme MAT-05 Ref. 1.24).
     */
    private function resolveArticleQuantity(\Illuminate\Http\Request $request): int
    {
        // Fehlt der Array-Key komplett (Partial-Request), darf die Summe 0 die
        // gespeicherte Menge nicht überschreiben — dann gilt der quantity-Wert.
        if (!$request->boolean('is_detailed_quantity') || !$request->has('detailed_article_quantities')) {
            return $request->integer('quantity');
        }

        return (int) $request->collect('detailed_article_quantities')
            ->sum(static fn ($detailed) => (int) ($detailed['quantity'] ?? 0));
    }

    public function store(StoreInventoryArticleRequest $request): InventoryArticle
    {
        // Nutze Datenbank-Transaktionen für Konsistenz
        return DB::transaction(function () use ($request) {
            $article = $this->articleRepository->create([
                'name' => $request->get('name'),
                'description' => $request->get('description'),
                'inventory_category_id' => $request->integer('inventory_category_id'),
                'inventory_sub_category_id' => $request->filled('inventory_sub_category_id')
                    ? $request->integer('inventory_sub_category_id')
                    : null,
                'quantity' => $this->resolveArticleQuantity($request),
                'is_detailed_quantity' => $request->boolean('is_detailed_quantity'),
                'price_override' => $this->priceOverrideFrom($request),
                // ohne Angabe gilt die Freigabe der Kategorie
                'show_in_shop' => !$request->has('show_in_shop') || $request->boolean('show_in_shop'),
            ]);

            $this->assignInventoryNumber($article);

            $this->processArticleImages($article, $request);
            $this->processArticleProperties($article, $request);
            $this->processStatusValues($article, $request->get('statusValues', []));

            // 🔹 NEU: Tags verarbeiten & Berechtigungen prüfen
            $this->processArticleTags($article, $request->input('tag_ids', []));

            return $article->load(['properties', 'images', 'statusValues', 'tags']);
        });
    }

    /**
     * Vergibt die fortlaufende Inventarnummer (z. B. "00042").
     * external_id wird automatisch im Model-Boot gesetzt.
     */
    protected function assignInventoryNumber(InventoryArticle $article): void
    {
        if (!empty($article->inventory_number)) {
            return;
        }

        $article->update([
            'inventory_number' => TypeNumberGenerator::generateInventoryNumber(),
        ]);
    }

    /**
     * Update an existing inventory article
     *
     * @param InventoryArticle $article
     * @param UpdateInventoryArticleRequest $request
     * @return InventoryArticle
     */
    public function update(InventoryArticle $article, UpdateInventoryArticleRequest $request): InventoryArticle
    {

        if (!$article->exists) {
            throw new \InvalidArgumentException('Article not found');
        }

        return DB::transaction(function () use ($article, $request) {
            // Vorherige Werte sichern mit Null-Handling
            $oldQuantity = $article->quantity ?? null;

            // Standard-Status (default-Flag) statt Namensvergleich – Status sind umbenennbar
            $oldStatus1 = null;
            if (
                $article->statusValues
                 && ($readyStatus = $article->statusValues->firstWhere('id', InventoryArticleStatus::defaultStatusId()))
            ) {
                $oldStatus1 = $readyStatus->pivot->value ?? null;
            }

            // Detailed Articles: Einsatzbereit-Mengen sichern
            $oldDetailedStatus1 = [];
            if ($article->detailedArticleQuantities) {
                foreach ($article->detailedArticleQuantities as $detailed) {
                    if ((int) $detailed->inventory_article_status_id === InventoryArticleStatus::defaultStatusId()) {
                        $oldDetailedStatus1[$detailed->id] = $detailed->quantity;
                    }
                }
            }

            $data = [
                'name' => $request->get('name'),
                'description' => $request->get('description'),
                'inventory_category_id' => $request->integer('inventory_category_id'),
                'quantity' => $this->resolveArticleQuantity($request),
                'is_detailed_quantity' => $request->boolean('is_detailed_quantity'),
            ];

            if ($request->exists('inventory_sub_category_id')) {
                // Explicitly sent null clears the sub category (previously it could never be removed).
                $data['inventory_sub_category_id'] = $request->filled('inventory_sub_category_id')
                    ? $request->integer('inventory_sub_category_id')
                    : null;
            }

            // Consistency: the sub category must belong to the (possibly changed) category.
            $subCategoryId = array_key_exists('inventory_sub_category_id', $data)
                ? $data['inventory_sub_category_id']
                : $article->inventory_sub_category_id;
            if (
                $subCategoryId !== null &&
                !InventorySubCategory::query()
                    ->where('id', $subCategoryId)
                    ->where('inventory_category_id', $data['inventory_category_id'])
                    ->exists()
            ) {
                $data['inventory_sub_category_id'] = null;
            }

            // Nur ändern, wenn das Formular den Preis mitschickt (leer = Preis aus den Eigenschaften)
            if ($request->has('price_override')) {
                $data['price_override'] = $this->priceOverrideFrom($request);
            }

            if ($request->has('show_in_shop')) {
                $data['show_in_shop'] = $request->boolean('show_in_shop');
            }

            $this->articleRepository->update($article, $data);
            $this->processRemovedImages($article, $request);
            $this->processImageRoles($article, $request);
            $this->processArticleImages($article, $request);

            // Nur ersetzen, was der Request mitschickt: ein fehlendes Feld leerte vorher Eigenschaften,
            // Statusmengen, Tags bzw. löschte alle Einzelartikel. Das Bearbeiten-Modal schickt das ganze
            // Formular (complete_form) – dort heißt ein fehlendes Feld „leer“, weil FormData leere
            // Listen weglässt (letzter Tag / letzter Einzelartikel ließ sich sonst nicht entfernen).
            $article = $article->fresh();
            if ($request->has('properties') || $request->boolean('complete_form')) {
                $this->articleRepository->detachAllProperties($article);
            }
            $this->processArticleProperties($article, $request);
            if ($request->has('statusValues') || $article->is_detailed_quantity) {
                $this->articleRepository->detachAllStatusValues($article);
                $this->processStatusValues($article, $request->input('statusValues', []));
            }

            // 🔹 NEU: Tags verarbeiten + Berechtigungen prüfen
            if ($request->has('tag_ids') || $request->boolean('complete_form')) {
                $this->processArticleTags($article, $request->input('tag_ids', []));
            }

            // Artikel neu laden inkl. Status, Detailed-Status und Tags
            $article = $article->fresh(['detailedArticleQuantities.status', 'statusValues', 'tags']);

            // Nachherige Werte prüfen mit verbessertem Null-Handling
            $newQuantity = $article ? ($article->quantity ?? null) : null;

            // Nachherige Statuswerte prüfen (Standard-Status)
            $newStatus1 = null;
            if (
                $article
                 && $article->statusValues
                 && ($readyStatus = $article->statusValues->firstWhere('id', InventoryArticleStatus::defaultStatusId()))
            ) {
                $newStatus1 = $readyStatus->pivot->value ?? null;
            }

            $detailedStatus1Changed = false;
            if ($article && $article->detailedArticleQuantities) {
                foreach ($article->detailedArticleQuantities as $detailed) {
                    if ((int) $detailed->inventory_article_status_id === InventoryArticleStatus::defaultStatusId()) {
                        $old = $oldDetailedStatus1[$detailed->id] ?? null;
                        $new = $detailed->quantity;

                        if (is_numeric($old) && is_numeric($new) && $new < $old) {
                            $detailedStatus1Changed = true;
                            break;
                        }
                    }
                }
            }

            // Null-safe comparison of quantities and status values
            $quantityChanged = $oldQuantity !== null && $newQuantity !== null && $oldQuantity != $newQuantity;
            $status1Changed = $oldStatus1 !== null && $newStatus1 !== null && $oldStatus1 != $newStatus1;

            if ($quantityChanged || $status1Changed || $detailedStatus1Changed) {
                $this->notifyResponsibleUsersOnArticleChange($article);
            }

            return $article;
        });
    }

    /**
     * Benachrichtige verantwortliche User bei Mengen-/Statusänderung
     */
    protected function notifyResponsibleUsersOnArticleChange(InventoryArticle $article): void
    {
        $notificationService = app(\Artwork\Modules\Notification\Services\NotificationService::class);
        $internalIssues = $article->internalIssues()
            ->where('end_date', '>=', now()->toDateString())
            ->get();
        foreach ($internalIssues as $issue) {
            foreach ($issue->responsibleUsers as $user) {
                $notificationTitle = __(
                    'notification.inventory_article_changed_title',
                    ['articleName' => $article->name],
                    $user->language
                );
                $notificationDescription = [
                    1 => [
                        'type' => 'string',
                        'title' => __(
                            'notification.inventory_article_changed_description',
                            ['articleName' => $article->name],
                            $user->language
                        )
                    ],
                    2 => [
                        'type' => 'link',
                        'title' => __('notification.material_issue', ['issueName' => $issue->name], $user->language),
                        'href' => route('issue-of-material.index', ['issue' => $issue->id])
                    ]
                ];
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'warning',
                    'message' => $notificationTitle
                ];
                $notificationService->setTitle($notificationTitle);
                $notificationService->setDescription($notificationDescription);
                $notificationService->setIcon('warning');
                $notificationService->setPriority(3);
                $notificationService->setNotificationConstEnum(
                    \Artwork\Modules\Notification\Enums\NotificationEnum::NOTIFICATION_INVENTORY_ARTICLE_CHANGED
                );
                $notificationService->setBroadcastMessage($broadcastMessage);
                $notificationService->setNotificationTo($user);
                $notificationService->setModelId($issue->id);
                $notificationService->createNotification();
            }
        }
        $externalIssues = $article->externalIssues()
            ->reservedOnOrAfter(now()->toDateString())
            ->get();
        foreach ($externalIssues as $issue) {
            if ($issue->issuedBy) {
                $user = $issue->issuedBy;
                $notificationTitle = __(
                    'notification.inventory_article_changed_title',
                    ['articleName' => $article->name],
                    $user->language
                );
                $notificationDescription = [
                    1 => [
                        'type' => 'string',
                        'title' => __(
                            'notification.inventory_article_changed_description',
                            ['articleName' => $article->name],
                            $user->language
                        )
                    ],
                    2 => [
                        'type' => 'link',
                        'title' => __('notification.material_issue', ['issueName' => $issue->name], $user->language),
                        'href' => route('extern-issue-of-material.index', ['issue' => $issue->id])
                    ]
                ];
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'warning',
                    'message' => $notificationTitle
                ];
                $notificationService->setTitle($notificationTitle);
                $notificationService->setDescription($notificationDescription);
                $notificationService->setIcon('warning');
                $notificationService->setPriority(3);
                $notificationService->setNotificationConstEnum(
                    \Artwork\Modules\Notification\Enums\NotificationEnum::NOTIFICATION_INVENTORY_ARTICLE_CHANGED
                );
                $notificationService->setBroadcastMessage($broadcastMessage);
                $notificationService->setNotificationTo($user);
                $notificationService->setModelId($issue->id);
                $notificationService->createNotification();
            }
        }
    }

    /**
     * Benachrichtigt die Verantwortlichen künftiger Ausgaben, deren Zeitraum für diesen Artikel
     * überbucht ist. Je Ausgabe zählt die gleichzeitige Nutzung im Zeitraum über interne UND
     * externe Ausgaben gegen die einsatzbereite Menge (wie getAvailableStock). Pro Person und
     * Ausgabe nur eine ungelesene Meldung.
     *
     * Artikel, Ausgaben und Belegungsintervalle werden einmal geladen und je Ausgabe nur noch im
     * Speicher ausgewertet – vorher je Ausgabe fresh() samt zwei Overlap-Queries, Statuswerten
     * und lazy geladenen Verantwortlichen (bei vielen Ausgaben tausende Queries beim Speichern).
     */
    public function checkAndNotifyOverbooking(InventoryArticle $article): void
    {
        $freshArticle = $article->fresh();
        if ($freshArticle === null) {
            return;
        }

        $today = now()->toDateString();
        $futureInternalIssues = $freshArticle->internalIssues()
            ->where('end_date', '>=', $today)
            ->with('responsibleUsers')
            ->get();
        $futureExternalIssues = $freshArticle->externalIssues()
            ->reservedOnOrAfter($today)
            ->with('issuedBy')
            ->get();
        if ($futureInternalIssues->isEmpty() && $futureExternalIssues->isEmpty()) {
            return;
        }

        /** @var list<array{issue: InternalIssue|ExternalIssue, type: string, window: array{0: int, 1: int}}> $checks */
        $checks = [];
        $firstDay = null;
        $lastDay = null;
        foreach ($futureInternalIssues as $issue) {
            $startDay = Carbon::parse($issue->start_date)->toDateString();
            $endDay = Carbon::parse($issue->end_date ?? $issue->start_date)->toDateString();
            $checks[] = [
                'issue' => $issue,
                'type' => 'intern',
                'window' => InventoryArticle::availabilityWindow(
                    $startDay . ' ' . ($issue->start_time ?? '00:00:00'),
                    $endDay . ' ' . ($issue->end_time ?? '23:59:59')
                ),
            ];
            $firstDay = $firstDay === null ? $startDay : min($firstDay, $startDay);
            $lastDay = $lastDay === null ? $endDay : max($lastDay, $endDay);
        }
        foreach ($futureExternalIssues as $issue) {
            if ($issue->issuedBy === null) {
                continue;
            }
            $startDay = Carbon::parse($issue->issue_date)->toDateString();
            $endDay = ($issue->effectiveReturnDate() ?? Carbon::parse($issue->issue_date))->toDateString();
            $checks[] = [
                'issue' => $issue,
                'type' => 'extern',
                'window' => InventoryArticle::availabilityWindow($startDay, $endDay),
            ];
            $firstDay = $firstDay === null ? $startDay : min($firstDay, $startDay);
            $lastDay = $lastDay === null ? $endDay : max($lastDay, $endDay);
        }
        if ($checks === []) {
            return;
        }

        // Alle Ausgaben, die eines der Prüffenster berühren können – gleiche Vorauswahl wie
        // getAvailableStock, nur über den gesamten Prüfzeitraum statt je Ausgabe
        $internalIssues = $freshArticle->internalIssues()
            ->where('start_date', '<=', $lastDay)
            ->where(function ($query) use ($firstDay): void {
                $query->where('end_date', '>=', $firstDay)
                    ->orWhere(function ($openEnd) use ($firstDay): void {
                        $openEnd->whereNull('end_date')->where('start_date', '>=', $firstDay);
                    });
            })
            ->get();
        $externalIssues = $freshArticle->externalIssues()
            ->where('issue_date', '<=', $lastDay)
            ->reservedOnOrAfter($firstDay)
            ->get();
        $intervals = InventoryArticle::usageIntervals($internalIssues, $externalIssues);
        $readyQuantity = $freshArticle->readyQuantity();

        foreach ($checks as ['issue' => $issue, 'type' => $type, 'window' => [$windowStart, $windowEnd]]) {
            if (InventoryArticle::peakUsageOfIntervals($intervals, $windowStart, $windowEnd) <= $readyQuantity) {
                continue;
            }

            if ($type === 'intern') {
                foreach ($issue->responsibleUsers as $user) {
                    $this->sendOverbookingNotification(
                        $freshArticle,
                        $user,
                        $issue->id,
                        $issue->name,
                        route('issue-of-material.index', ['issue' => $issue->id]),
                        'intern'
                    );
                }

                continue;
            }

            $this->sendOverbookingNotification(
                $freshArticle,
                $issue->issuedBy,
                $issue->id,
                $issue->name,
                route('extern-issue-of-material.index', ['issue' => $issue->id]),
                'extern'
            );
        }
    }

    private function sendOverbookingNotification(
        InventoryArticle $article,
        User $user,
        int $issueId,
        ?string $issueName,
        string $href,
        string $issueType
    ): void {
        $notificationKey = sprintf('inventory-overbooked-%d-%s-%d', $article->id, $issueType, $issueId);
        $alreadyNotified = DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->whereJsonContains('data->notificationKey', $notificationKey)
            ->exists();
        if ($alreadyNotified) {
            return;
        }

        $notificationTitle = __('notification.inventory_article_overbooked_title', [
            'issueName' => $issueName,
            'articleName' => $article->name,
        ], $user->language);

        $notificationService = app(\Artwork\Modules\Notification\Services\NotificationService::class);
        $notificationService->setTitle($notificationTitle);
        $notificationService->setDescription([
            1 => [
                'type' => 'string',
                'title' => __('notification.inventory_article_overbooked_description', [
                    'issueName' => $issueName,
                    'articleName' => $article->name,
                ], $user->language),
            ],
            2 => [
                'type' => 'link',
                'title' => __('notification.material_issue', ['issueName' => $issueName], $user->language),
                'href' => $href,
            ],
        ]);
        $notificationService->setIcon('red');
        $notificationService->setPriority(3);
        $notificationService->setNotificationConstEnum(
            \Artwork\Modules\Notification\Enums\NotificationEnum::NOTIFICATION_INVENTORY_OVERBOOKED
        );
        $notificationService->setBroadcastMessage([
            'id' => Str::uuid()->toString(),
            'type' => 'error',
            'message' => $notificationTitle,
        ]);
        $notificationService->setNotificationTo($user);
        $notificationService->setModelId($issueId);
        $notificationService->setNotificationKey($notificationKey);
        $notificationService->createNotification();
        $notificationService->clearNotificationData();
    }

    /**
     * Process and store article images
     *
     * @param InventoryArticle $article
     * @param StoreInventoryArticleRequest|UpdateInventoryArticleRequest $request
     * @return void
     */
    protected function processArticleImages(
        InventoryArticle $article,
        StoreInventoryArticleRequest|UpdateInventoryArticleRequest $request
    ): void {
        $images = $request->file('newImages') ?? [];
        if (count($images) > 0) {
            // Only treat main_image_index as set when it was actually sent —
            // integer() would silently default to 0 (= first new image).
            $mainImageIndex = $request->filled('main_image_index')
                ? $request->integer('main_image_index')
                : null;
            $this->articleRepository->addImages(
                $article,
                $images,
                $mainImageIndex,
                (array) $request->input('new_image_roles', [])
            );
        }
    }

    /**
     * Ansicht (Vorderseite, Rückseite …) der vorhandenen Bilder: Bild-ID => Ansicht, leer = keine.
     */
    protected function processImageRoles(InventoryArticle $article, UpdateInventoryArticleRequest $request): void
    {
        $roles = $request->input('image_roles');

        if (!is_array($roles) || $roles === []) {
            return;
        }

        foreach ($article->images()->whereIn('id', array_keys($roles))->get() as $image) {
            $image->update(['role' => InventoryArticleImageRoleEnum::tryFrom((string) ($roles[$image->id] ?? ''))]);
        }
    }

    /**
     * Process and store article properties and detailed articles.
     *
     * @param InventoryArticle $article
     * @param StoreInventoryArticleRequest|UpdateInventoryArticleRequest $request
     * @return void
     */
    protected function processArticleProperties(
        InventoryArticle $article,
        StoreInventoryArticleRequest|UpdateInventoryArticleRequest $request
    ): void {
        $this->articleRepository->attachProperties($article, $request->collect('properties'));
        // Ohne Feld im Request bleiben vorhandene Einzelartikel stehen (vorher: alle soft-gelöscht);
        // Artikel ohne Einzelinventar dürfen keine haben.
        if (
            $request->has('detailed_article_quantities')
            || $request->boolean('complete_form')
            || !$article->is_detailed_quantity
        ) {
            $this->syncDetailedArticles($article, $request->collect('detailed_article_quantities'));
        }
    }

    /**
     * Synchronisiert DetailArticles per ID:
     * - vorhandene IDs => Update + Property-Sync
     * - fehlende IDs (im Request nicht mehr vorhanden) => Soft-Delete (Properties detachen, inventory_number bleibt
     * belegt)
     * - ohne ID => Neu anlegen mit nächster freier detail_number (max+1, inkl. trashed)
     */
    protected function syncDetailedArticles(InventoryArticle $article, SupportCollection $incoming): void
    {
        $incomingIds = $incoming
            ->pluck('id')
            ->filter(static fn ($id): bool => $id !== null && $id !== '')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        // 1) Fehlende DetailArticles soft-deleten (deren Properties detachen)
        $toDelete = $article->detailedArticleQuantities()
            ->when(!empty($incomingIds), static fn ($q) => $q->whereNotIn('id', $incomingIds))
            ->get();

        foreach ($toDelete as $detail) {
            $detail->properties()->detach();
            $detail->delete();
        }

        // 2) Vorhandene updaten / neue anlegen
        $nextDetailNumber = (int) $article->detailedArticleQuantities()
            ->withTrashed()
            ->max('detail_number') + 1;

        foreach ($incoming as $detailData) {
            if (!empty($detailData['id'])) {
                /** @var InventoryDetailedQuantityArticle|null $detail */
                $detail = $article->detailedArticleQuantities()
                    ->whereKey((int) $detailData['id'])
                    ->first();

                if ($detail === null) {
                    continue;
                }

                $detail->update([
                    'name' => $detailData['name'],
                    'description' => $detailData['description'] ?? null,
                    'quantity' => $detailData['quantity'],
                    'inventory_article_status_id' => $detailData['status']['id'] ?? null,
                ]);
            } else {
                /** @var InventoryDetailedQuantityArticle $detail */
                $detail = $article->detailedArticleQuantities()->create([
                    'name' => $detailData['name'],
                    'description' => $detailData['description'] ?? null,
                    'quantity' => $detailData['quantity'],
                    'inventory_article_status_id' => $detailData['status']['id'] ?? null,
                    'detail_number' => $nextDetailNumber,
                    'external_id' => TypeNumberGenerator::generateDetailExternalId(
                        $article->external_id,
                        $nextDetailNumber
                    ),
                    'inventory_number' => TypeNumberGenerator::generateDetailInventoryNumber(
                        $article->inventory_number,
                        $nextDetailNumber
                    ),
                ]);
                $nextDetailNumber++;
            }

            $this->syncDetailedArticleProperties($detail, $detailData['properties'] ?? []);
        }
    }

    /**
     * Synchronisiert die Property-Pivot-Werte eines DetailArticles per Property-ID.
     *
     * @param array<int, array<string, mixed>> $properties
     */
    protected function syncDetailedArticleProperties(InventoryDetailedQuantityArticle $detail, array $properties): void
    {
        $syncData = [];

        foreach ($properties as $property) {
            if (!isset($property['id'])) {
                continue;
            }

            $syncData[(int) $property['id']] = [
                'value' => isset($property['value']) ? (string) $property['value'] : '',
            ];
        }

        $detail->properties()->sync($syncData);
    }

    /**
     * Process removed images
     *
     * @param InventoryArticle $article
     * @param UpdateInventoryArticleRequest $request
     * @return void
     */
    protected function processRemovedImages(InventoryArticle $article, UpdateInventoryArticleRequest $request): void
    {
        $removedImageIds = $request->get('removed_image_ids');
        if (is_array($removedImageIds) && !empty($removedImageIds)) {
            $article->images()->whereIn('id', $removedImageIds)->delete();
        }
    }

    /**
     * Process and attach status values
     *
     * @param InventoryArticle $article
     * @param array $statusValues
     * @return void
     */
    protected function processStatusValues(InventoryArticle $article, array $statusValues): void
    {
        // Bei Einzelinventar tragen die Einzelartikel den Status; zusätzliche Mengen am Hauptartikel
        // wurden sonst in Statuszählung und -filter doppelt gezählt.
        if ($article->is_detailed_quantity) {
            return;
        }

        if (!empty($statusValues)) {
            $this->articleRepository->attachStatusValues($article, $statusValues);
        }
    }

    /**
     * Delete an inventory article (soft delete)
     *
     * @param InventoryArticle $article
     * @return void
     */
    public function delete(InventoryArticle $article): void
    {
        $this->articleRepository->delete($article);
        // Material-Set-Items des Artikels mitbereinigen — Sets sollen keine Papierkorb-Artikel referenzieren
        // (bewusst auch ohne Restore-Rückweg; Wiederherstellen legt die Set-Zugehörigkeit nicht neu an).
        MaterialSetItem::query()->where('inventory_article_id', $article->id)->delete();
        Cache::forget('inventory_article_count');
    }

    /**
     * Get all soft-deleted articles
     *
     * @return Collection
     */
    public function getAllTrashed(): Collection
    {
        return $this->articleRepository->getAllTrashed();
    }

    /**
     * Force delete an article
     *
     * @param InventoryArticle $article
     * @return void
     */
    public function forceDelete(InventoryArticle $article): void
    {
        $this->articleRepository->forceDelete($article);
    }

    /**
     * Restore a soft-deleted article
     *
     * @param InventoryArticle $article
     * @return void
     */
    public function restore(InventoryArticle $article): void
    {
        $this->articleRepository->restore($article);
    }

    /**
     * Attach status values to an article
     *
     * @param InventoryArticle $article
     * @param array $statusValues
     * @return void
     */
    public function attachStatusValues(InventoryArticle $article, array $statusValues): void
    {
        $this->articleRepository->attachStatusValues($article, $statusValues);
    }

    /**
     * Get available stock information for an article in a date range
     *
     * @param InventoryArticle $article
     * @param string $startDate
     * @param string $endDate
     * @return array<string, mixed>
     */
    public function getAvailableStock(InventoryArticle $article, string $startDate, string $endDate): array
    {
        return $this->articleRepository->getAvailableStock($article, $startDate, $endDate);
    }

    /**
     * Verknüpft Tags mit dem Artikel und prüft, ob der aktuelle User diese Tags verwenden darf.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function processArticleTags(InventoryArticle $article, array $tagIds): void
    {
        // Kein Tag übergeben → alles detach(en)
        if (empty($tagIds)) {
            if (method_exists($article, 'tags')) {
                $article->tags()->sync([]);
            }
            return;
        }

        /** @var \Artwork\Modules\User\Models\User|null $user */
        $user = $this->auth->user();

        if (! $user) {
            throw ValidationException::withMessages([
                'tag_ids' => [__('You must be logged in to assign tags.')],
            ]);
        }

        // Tags + Berechtigungs-Beziehungen laden
        $tags = InventoryTag::query()
            ->with([
                'allowedUsers:id',
                'allowedDepartments:id',
            ])
            ->whereIn('id', $tagIds)
            ->get();

        // Departments des aktuellen Users (Relation-Namen bitte ggf. anpassen)
        $userDepartmentIds = method_exists($user, 'departments')
            ? $user->departments()->pluck('departments.id')->all()
            : [];

        // Admins dürfen immer alle Tags verwenden
        if ($user->hasRole('artwork admin')) {
            if (method_exists($article, 'tags')) {
                $article->tags()->sync($tags->pluck('id')->all());
            }
            return;
        }

        $unauthorized = [];

        foreach ($tags as $tag) {
            // Unrestricted Tags → immer erlaubt
            if (! $tag->has_restricted_permissions) {
                continue;
            }

            $allowedUserIds = $tag->allowedUsers->pluck('id')->all();
            $allowedDepartmentIds = $tag->allowedDepartments->pluck('id')->all();

            $isUserExplicitlyAllowed = in_array($user->id, $allowedUserIds, true);
            $hasMatchingDepartment = ! empty(array_intersect($userDepartmentIds, $allowedDepartmentIds));

            if (! $isUserExplicitlyAllowed && ! $hasMatchingDepartment) {
                $unauthorized[] = $tag;
            }
        }

        if (! empty($unauthorized)) {
            throw ValidationException::withMessages([
                'tag_ids' => [__('You are not allowed to use one or more selected tags.')],
            ]);
        }

        // Alles OK → Tags syncen
        if (method_exists($article, 'tags')) {
            $article->tags()->sync($tags->pluck('id')->all());
        }
    }
}
