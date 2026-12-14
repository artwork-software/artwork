<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Außensicht des Inventars für den öffentlichen Shop. Nach außen geht nur, was hier ausdrücklich
 * zusammengestellt wird: Artikel freigegebener Kategorien und freigegebene Eigenschaften.
 */
class InventoryShopCatalogService
{
    public const PER_PAGE = 24;

    /** Typen, deren Werte nie nach außen gehen (Dateipfade). */
    private const HIDDEN_PROPERTY_TYPES = ['file'];

    private const SELECTION_PROPERTY_TYPES = ['selection', 'select'];

    /** Zahlenfelder (Maße, Konfektionsgröße als Zahl) werden als Bereich von/bis gefiltert. */
    private const RANGE_PROPERTY_TYPES = ['number'];

    /** So viele Monate ab dem laufenden zeigt der Verfügbarkeitskalender. */
    public const CALENDAR_MONTHS = 14;

    /** Längster Zeitraum, für den der Shop die Verfügbarkeit berechnet. */
    public const MAX_PERIOD_DAYS = 180;

    public const SORT_NAME = 'name';

    public const SORT_NEWEST = 'newest';

    /** Für "nur Verfügbares" wird die Verfügbarkeit in Blöcken dieser Größe berechnet. */
    private const AVAILABILITY_CHUNK = 500;

    /** So lange gilt die gemerkte Liste verfügbarer Artikel höchstens (Statusmengen ändern den Schlüssel nicht). */
    private const AVAILABLE_CACHE_SECONDS = 600;

    /**
     * Alle gemerkten Listen verfügbarer Artikel liegen unter diesem einen Schlüssel. Der Zeitraum kommt von
     * Unbekannten: je Zeitraum ein eigener Eintrag ließe den Cache (beim Datei-Cache dauerhaft) wachsen.
     */
    private const AVAILABLE_CACHE_KEY = 'inventory_shop_available';

    /** So viele Zeiträume merkt sich der Shop gleichzeitig; ältere fallen heraus. */
    private const AVAILABLE_CACHE_PERIODS = 12;

    /** So lange wartet eine Anfrage höchstens darauf, dass eine laufende Bewertung fertig wird. */
    private const AVAILABLE_WAIT_SECONDS = 5;

    /** So lange gilt die Auswahl "ähnliche Artikel" eines Artikels. */
    private const SLOW_CHANGING_CACHE_SECONDS = 600;

    /** Wertebereiche der Zahlenfilter: kurz, damit neu gepflegte Werte bald als Filter erscheinen. */
    private const FILTER_BOUNDS_CACHE_SECONDS = 120;

    /** Als Zahl lesbare Werte einer Eigenschaft; Komma und Punkt als Dezimaltrenner. */
    private const NUMERIC_VALUE_SQL = "CAST(REPLACE(inventory_property_values.value, ',', '.') AS DECIMAL(15,4))";

    private const NUMERIC_VALUE_PATTERN = '^-?[0-9]+([.,][0-9]+)?$';

    /** @var Collection<int, InventoryCategory>|null je Anfrage einmal geladen */
    private ?Collection $visibleCategories = null;

    /** @var Collection<int, InventoryArticleProperties>|null je Anfrage einmal geladen */
    private ?Collection $filterableProperties = null;

    public function __construct(
        private readonly InventoryLendingSettings $settings,
        private readonly InventoryPriceCalculator $priceCalculator,
    ) {
    }

    /**
     * @return Collection<int, InventoryCategory>
     */
    public function visibleCategories(): Collection
    {
        return $this->visibleCategories ??= InventoryCategory::query()
            ->where('show_in_shop', true)
            ->with(['subCategories' => fn ($query) => $query->orderBy('name')])
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Builder<InventoryArticle>
     */
    public function visibleArticlesQuery(): Builder
    {
        return InventoryArticle::query()
            ->where('inventory_articles.show_in_shop', true)
            ->whereHas('category', fn (Builder $query) => $query->where('show_in_shop', true));
    }

    /**
     * Name des Shops: der eigene Titel, sonst der Name des Hauses.
     */
    public function shopTitle(): string
    {
        $general = app(GeneralSettings::class);

        return $this->settings->shop_title
            ?: ($general->business_name ?: ($general->page_title ?: (string) config('app.name')));
    }

    /**
     * @param array{
     *     search?: string|null, category?: int|null, sub_category?: int|null,
     *     properties?: array<int, string>, ranges?: array<int, array{min: float|null, max: float|null}>,
     *     sort?: string, only_available?: bool
     * } $filters
     * @return LengthAwarePaginator<int, InventoryArticle>
     */
    public function paginate(array $filters, string $startDate, string $endDate): LengthAwarePaginator
    {
        $query = $this->visibleArticlesQuery();
        $search = $filters['search'] ?? null;

        if ($search !== null && trim($search) !== '') {
            $pattern = '%' . addcslashes(trim($search), '%_\\') . '%';
            $query->where(function (Builder $inner) use ($pattern): void {
                $inner->where('name', 'like', $pattern)->orWhere('description', 'like', $pattern);
            });
        }

        if ($filters['category'] ?? null) {
            $query->where('inventory_category_id', $filters['category']);
        }

        if ($filters['sub_category'] ?? null) {
            $query->where('inventory_sub_category_id', $filters['sub_category']);
        }

        $filterable = $this->filterableProperties()->keyBy('id');

        foreach ($filters['properties'] ?? [] as $propertyId => $value) {
            $property = $filterable->get((int) $propertyId);

            if (!$property || !$this->isSelection($property) || !is_scalar($value) || (string) $value === '') {
                continue;
            }

            $query->whereHas('properties', function (Builder $inner) use ($propertyId, $value): void {
                $inner->where('inventory_article_properties.id', (int) $propertyId)
                    ->where('inventory_property_values.value', (string) $value);
            });
        }

        foreach ($filters['ranges'] ?? [] as $propertyId => $range) {
            $property = $filterable->get((int) $propertyId);
            $min = $range['min'] ?? null;
            $max = $range['max'] ?? null;

            if (!$property || $this->isSelection($property) || ($min === null && $max === null)) {
                continue;
            }

            $query->whereHas('properties', function (Builder $inner) use ($propertyId, $min, $max): void {
                $inner->where('inventory_article_properties.id', (int) $propertyId)
                    ->where('inventory_property_values.value', 'regexp', self::NUMERIC_VALUE_PATTERN);

                if ($min !== null) {
                    $inner->whereRaw(self::NUMERIC_VALUE_SQL . ' >= ?', [$min]);
                }
                if ($max !== null) {
                    $inner->whereRaw(self::NUMERIC_VALUE_SQL . ' <= ?', [$max]);
                }
            });
        }

        if (($filters['sort'] ?? self::SORT_NAME) === self::SORT_NEWEST) {
            $query->orderByDesc('inventory_articles.created_at')->orderByDesc('inventory_articles.id');
        } else {
            $query->orderBy('name')->orderBy('id');
        }

        if ($filters['only_available'] ?? false) {
            return $this->paginateAvailable($query, $startDate, $endDate);
        }

        return $query->with($this->publicRelations())->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * "Nur Verfügbares": Die Verfügbarkeit hängt von Ausgaben, Status und Einzelstücken ab und lässt sich
     * nicht in einer Abfrage ausdrücken. Deshalb werden alle Treffer schlank geladen, blockweise bewertet
     * und erst die Artikel der gezeigten Seite vollständig geladen.
     *
     * @param Builder<InventoryArticle> $query
     * @return LengthAwarePaginator<int, InventoryArticle>
     */
    private function paginateAvailable(Builder $query, string $startDate, string $endDate): LengthAwarePaginator
    {
        $available = $this->availableArticleIds($startDate, $endDate);

        // Die Bewertung ist gerade für andere belegt: lieber alles zeigen als die Seite warten lassen
        if ($available === null) {
            return $query->with($this->publicRelations())->paginate(self::PER_PAGE)->withQueryString();
        }

        $orderedIds = (clone $query)->pluck('inventory_articles.id');
        $availableIds = array_flip($available);

        $ids = $orderedIds->filter(static fn (int $id): bool => isset($availableIds[$id]))->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $pageIds = $ids->forPage($page, self::PER_PAGE)->values();
        $position = $pageIds->flip();
        $items = InventoryArticle::query()
            ->whereIn('id', $pageIds)
            ->with($this->publicRelations())
            ->get()
            ->sortBy(static fn (InventoryArticle $article): int => $position[$article->id])
            ->values();

        return (new LengthAwarePaginator($items, $ids->count(), self::PER_PAGE, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]))->withQueryString();
    }

    /**
     * Weitere Artikel derselben Unterkategorie (sonst Kategorie) für die Artikelseite. Die Auswahl ist je
     * Artikel fest, damit die Seite bei jedem Aufruf gleich aussieht.
     *
     * @return Collection<int, InventoryArticle>
     */
    public function related(InventoryArticle $article, int $limit = 4): Collection
    {
        // die Auswahl sortiert die ganze Kategorie: nur die IDs merken, Sichtbarkeit und Daten kommen frisch
        $ids = Cache::remember(
            'inventory_shop_related:' . $article->id . ':' . $limit,
            self::SLOW_CHANGING_CACHE_SECONDS,
            fn (): array => $this->visibleArticlesQuery()
                ->whereKeyNot($article->id)
                ->when(
                    $article->inventory_sub_category_id,
                    fn (Builder $query) => $query
                        ->where('inventory_sub_category_id', $article->inventory_sub_category_id),
                    fn (Builder $query) => $query->where('inventory_category_id', $article->inventory_category_id)
                )
                ->inRandomOrder((string) $article->id)
                ->limit($limit)
                ->pluck('inventory_articles.id')
                ->all()
        );

        if ($ids === []) {
            return new Collection();
        }

        $position = array_flip($ids);

        return $this->visibleArticlesQuery()
            ->with($this->publicRelations())
            ->whereKey($ids)
            ->get()
            ->sortBy(static fn (InventoryArticle $related): int => $position[$related->id])
            ->values();
    }

    /**
     * IDs aller im Zeitraum verfügbaren Shop-Artikel. Die Bewertung läuft über den ganzen sichtbaren Bestand
     * und wird kurz gemerkt: Blättern und Filtern rechnen dann nicht jedes Mal neu. Der Stand von Ausgaben und
     * Artikeln gehört zum gemerkten Eintrag, eine neue Ausleihe oder Rückgabe gilt deshalb sofort. Gemerkt
     * werden nur die zuletzt gefragten Zeiträume unter einem festen Schlüssel, damit beliebige Zeiträume aus
     * der Adresse keine unbegrenzte Zahl von Cache-Einträgen erzeugen.
     *
     * Neu bewertet wird immer nur einmal zugleich: wechselnde Zeiträume aus vielen Anfragen können so nicht
     * alle Worker mit derselben schweren Rechnung belegen. Wer nicht warten kann, bekommt null.
     *
     * @return array<int, int>|null
     */
    public function availableArticleIds(string $startDate, string $endDate): ?array
    {
        $known = $this->rememberedAvailable($startDate, $endDate);

        if ($known !== null) {
            return $known;
        }

        try {
            return Cache::lock(self::AVAILABLE_CACHE_KEY . ':compute', 120)->block(
                self::AVAILABLE_WAIT_SECONDS,
                // inzwischen kann eine andere Anfrage denselben Zeitraum bewertet haben
                fn (): array => $this->rememberedAvailable($startDate, $endDate)
                    ?? $this->computeAvailable($startDate, $endDate)
            );
        } catch (LockTimeoutException) {
            return null;
        }
    }

    /**
     * @return array<int, int>|null
     */
    private function rememberedAvailable(string $startDate, string $endDate): ?array
    {
        $cached = Cache::get(self::AVAILABLE_CACHE_KEY);
        $periods = is_array($cached) && ($cached['fingerprint'] ?? null) === $this->availabilityFingerprint()
            && is_array($cached['periods'] ?? null)
                ? $cached['periods']
                : [];
        $known = $periods[$startDate . '|' . $endDate] ?? null;

        return is_array($known) ? $known : null;
    }

    private function availabilityFingerprint(): string
    {
        return sha1(implode('|', [
            // überfällige Ausleihen bleiben "bis heute" reserviert: das Ergebnis gilt nur für den Tag
            Carbon::today()->toDateString(),
            (string) DB::table('external_issues')->max('updated_at'),
            (string) DB::table('external_issues')->count(),
            (string) DB::table('internal_issues')->max('updated_at'),
            (string) DB::table('internal_issues')->count(),
            (string) DB::table('inventory_articles')->max('updated_at'),
            (string) DB::table('inventory_detailed_quantity_articles')->max('updated_at'),
            (string) DB::table('inventory_categories')->max('updated_at'),
        ]));
    }

    /**
     * @return array<int, int>
     */
    private function computeAvailable(string $startDate, string $endDate): array
    {
        $fingerprint = $this->availabilityFingerprint();
        $period = $startDate . '|' . $endDate;

        $cached = Cache::get(self::AVAILABLE_CACHE_KEY);
        $periods = is_array($cached) && ($cached['fingerprint'] ?? null) === $fingerprint
            && is_array($cached['periods'] ?? null)
                ? $cached['periods']
                : [];

        $available = [];

        $this->visibleArticlesQuery()
            ->with([
                'statusValues',
                'detailedArticleQuantities:id,inventory_article_id,inventory_article_status_id,quantity',
            ])
            ->select(['inventory_articles.id', 'quantity', 'is_detailed_quantity'])
            ->chunkById(self::AVAILABILITY_CHUNK, function ($articles) use (&$available, $startDate, $endDate): void {
                $this->preloadStock($articles, $startDate, $endDate);

                foreach ($articles as $article) {
                    if ($article->getAvailableStock($startDate, $endDate)['available'] > 0) {
                        $available[] = $article->id;
                    }
                }
            }, 'inventory_articles.id', 'id');

        $periods[$period] = $available;
        Cache::put(self::AVAILABLE_CACHE_KEY, [
            'fingerprint' => $fingerprint,
            'periods' => array_slice($periods, -self::AVAILABLE_CACHE_PERIODS, preserve_keys: true),
        ], self::AVAILABLE_CACHE_SECONDS);

        return $available;
    }

    public function findVisible(int $articleId): ?InventoryArticle
    {
        return $this->visibleArticlesQuery()->with($this->publicRelations())->find($articleId);
    }

    /**
     * Sichtbarer Artikel nur mit dem, was die Bestandsrechnung braucht (Kalender der Artikelseite).
     */
    public function findVisibleForStock(int $articleId): ?InventoryArticle
    {
        return $this->visibleArticlesQuery()
            ->with([
                'statusValues',
                'detailedArticleQuantities:id,inventory_article_id,inventory_article_status_id,quantity',
            ])
            ->find($articleId);
    }

    /**
     * Freigegebene Auswahl- und Zahlen-Eigenschaften als Filter im Shop.
     *
     * @return Collection<int, InventoryArticleProperties>
     */
    public function filterableProperties(): Collection
    {
        return $this->filterableProperties ??= InventoryArticleProperties::query()
            ->where('show_in_shop', true)
            ->where('is_filterable', true)
            ->whereIn('type', [...self::SELECTION_PROPERTY_TYPES, ...self::RANGE_PROPERTY_TYPES])
            ->ordered()
            ->get(['id', 'name', 'type', 'select_values', 'shop_quick_filter']);
    }

    public function isSelection(InventoryArticleProperties $property): bool
    {
        return in_array($property->type, self::SELECTION_PROPERTY_TYPES, true);
    }

    /**
     * Filter in der Form, in der die Übersicht sie anbietet. Zahlenfelder bringen den kleinsten und größten
     * Wert der sichtbaren Artikel mit (als Anhaltspunkt in den Eingabefeldern).
     *
     * @return array<int, array<string, mixed>>
     */
    public function publicFilters(): array
    {
        $properties = $this->filterableProperties();
        $rangeIds = $properties->reject(fn ($property): bool => $this->isSelection($property))->pluck('id');
        $morphClass = (new InventoryArticle())->getMorphClass();
        // kleinster und größter Wert sind nur ein Anhaltspunkt: kurz merken statt bei jedem Aufruf alle Werte lesen
        $bounds = $rangeIds->isEmpty() ? collect() : collect(Cache::remember(
            'inventory_shop_filter_bounds:' . sha1($rangeIds->implode(',')),
            self::FILTER_BOUNDS_CACHE_SECONDS,
            fn (): array => $this->visibleArticlesQuery()
                ->join('inventory_property_values', function ($join) use ($morphClass): void {
                    $join->on('inventory_property_values.inventory_propertyable_id', '=', 'inventory_articles.id')
                        ->where('inventory_property_values.inventory_propertyable_type', $morphClass);
                })
                ->whereIn('inventory_property_values.inventory_article_property_id', $rangeIds)
                ->where('inventory_property_values.value', 'regexp', self::NUMERIC_VALUE_PATTERN)
                ->groupBy('inventory_property_values.inventory_article_property_id')
                ->toBase()
                ->selectRaw(
                    'inventory_property_values.inventory_article_property_id as property_id, '
                    . 'MIN(' . self::NUMERIC_VALUE_SQL . ') as min_value, '
                    . 'MAX(' . self::NUMERIC_VALUE_SQL . ') as max_value'
                )
                ->get()
                ->map(static fn (object $row): array => [
                    'property_id' => (int) $row->property_id,
                    'min_value' => (float) $row->min_value,
                    'max_value' => (float) $row->max_value,
                ])
                ->all()
        ))->keyBy('property_id');

        $filters = [];

        foreach ($properties as $property) {
            if ($this->isSelection($property)) {
                $filters[] = [
                    'id' => $property->id,
                    'name' => $property->name,
                    'kind' => 'selection',
                    'values' => array_values($property->select_values ?? []),
                    // als Schnellwahl direkt über den Ergebnissen (z. B. Konfektionsgröße)
                    'quick' => (bool) $property->shop_quick_filter,
                ];
                continue;
            }

            $bound = $bounds->get($property->id);

            // ohne einen einzigen Zahlenwert gäbe es nichts zu filtern
            if ($bound !== null) {
                $filters[] = [
                    'id' => $property->id,
                    'name' => $property->name,
                    'kind' => 'range',
                    'min' => $bound['min_value'],
                    'max' => $bound['max_value'],
                ];
            }
        }

        return $filters;
    }

    /**
     * Lädt die Ausgaben des Zeitraums für alle Artikel in zwei Abfragen vor. Ohne das fragt die
     * Verfügbarkeitsberechnung je Artikel zweimal die Datenbank (Übersicht: rund 50 Abfragen je Seite).
     *
     * @param iterable<int, InventoryArticle> $articles
     */
    public function preloadStock(iterable $articles, string $start, string $end): void
    {
        // die Daten gelten genau so, wie sie kommen: begrenzt wird nur Eingabe von außen (period())

        (new Collection(collect($articles)->all()))->load([
            'internalIssues' => function ($query) use ($start, $end): void {
                $query->where('start_date', '<=', $end)
                    ->where(function ($inner) use ($start): void {
                        $inner->where('end_date', '>=', $start)->orWhereNull('end_date');
                    });
            },
            'externalIssues' => function ($query) use ($start, $end): void {
                $query->where('issue_date', '<=', $end)->reservedOnOrAfter($start);
            },
        ]);
    }

    /**
     * Erster und letzter Monat (Y-m), den der Verfügbarkeitskalender zeigt: ab heute, ein gutes Jahr voraus.
     *
     * @return array{0: string, 1: string}
     */
    public function calendarRange(): array
    {
        $today = Carbon::today();

        return [
            $today->format('Y-m'),
            $today->copy()->startOfMonth()->addMonths(self::CALENDAR_MONTHS - 1)->format('Y-m'),
        ];
    }

    /**
     * Verfügbarkeit je Tag eines Monats. Die Ausgaben des Monats werden einmal geladen, die Tage daraus
     * berechnet. Vergangene Tage tragen null: für sie lässt sich nichts mehr anfragen.
     *
     * @return array<int, array{date: string, available: int|null}>
     */
    public function monthAvailability(InventoryArticle $article, string $month): array
    {
        $first = Carbon::createFromFormat('!Y-m', $month);
        $last = $first->copy()->endOfMonth()->startOfDay();
        $today = Carbon::today();
        $from = $first->lt($today) ? $today->copy() : $first->copy();

        if ($from->lte($last)) {
            $this->preloadStock([$article], $from->toDateString(), $last->toDateString());
        }

        $days = [];
        for ($day = $first->copy(); $day->lte($last); $day->addDay()) {
            $date = $day->toDateString();
            $days[] = [
                'date' => $date,
                'available' => $day->lt($today) ? null : (int) $article->getAvailableStock($date, $date)['available'],
            ];
        }

        return $days;
    }

    /**
     * Öffentliche Darstellung eines Artikels.
     *
     * @return array<string, mixed>
     */
    public function toPublic(InventoryArticle $article, ?string $startDate = null, ?string $endDate = null): array
    {
        [$start, $end] = $this->period($startDate, $endDate);
        $stock = $article->getAvailableStock($start, $end);

        return [
            'id' => $article->id,
            'name' => $article->name,
            'description' => $article->description,
            'category' => $article->category?->name,
            'sub_category' => $article->subCategory?->name,
            'images' => $article->images->map(static fn ($image): array => [
                'image' => $image->image,
                'thumbnail' => $image->thumbnail ?: $image->image,
                'role' => $image->role?->value,
            ])->values()->all(),
            'properties' => $this->publicProperties($article),
            'price' => $this->publicPrice($article),
            'availability' => [
                'available' => (int) $stock['available'],
                'total' => (int) $stock['total'],
            ],
        ];
    }

    /**
     * Zeitraum der Verfügbarkeitsanzeige; ohne Angabe gilt heute.
     *
     * @return array{0: string, 1: string}
     */
    public function period(?string $startDate, ?string $endDate): array
    {
        // Der Zeitraum kommt aus der Adresse und damit von Unbekannten: auf heute bis zum Ende des Kalenders
        // und eine Höchstdauer begrenzen. Sonst ließen sich mit beliebigen Daten beliebig viele Berechnungen
        // und gemerkte Ergebnisse erzeugen.
        $today = Carbon::today();
        $latest = $today->copy()->startOfMonth()->addMonths(self::CALENDAR_MONTHS)->subDay();
        $start = $this->parseDate($startDate) ?? $today->copy();
        $start = $start->lt($today) ? $today->copy() : ($start->gt($latest) ? $latest->copy() : $start);
        $end = $this->parseDate($endDate) ?? $start->copy();

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        $maxEnd = $start->copy()->addDays(self::MAX_PERIOD_DAYS - 1);
        $end = $end->gt($maxEnd) ? $maxEnd : $end;

        return [$start->toDateString(), $end->toDateString()];
    }

    /**
     * @return array{amount: float, mode: string}|null
     */
    private function publicPrice(InventoryArticle $article): ?array
    {
        if (!$this->settings->pricing_enabled) {
            return null;
        }

        $pricing = $this->priceCalculator->forArticle($article);

        return $pricing['has_price']
            ? ['amount' => $pricing['effective'], 'mode' => $this->settings->priceMode()->value]
            : null;
    }

    /**
     * @return array<int, array{id: int, name: string, type: string, value: string|bool}>
     */
    private function publicProperties(InventoryArticle $article): array
    {
        $properties = [];

        foreach ($article->properties->sortBy([['order', 'asc'], ['id', 'asc']]) as $property) {
            if (!$property->show_in_shop || in_array($property->type, self::HIDDEN_PROPERTY_TYPES, true)) {
                continue;
            }

            $value = $this->publicValue($article, $property);

            if ($value === null || $value === '') {
                continue;
            }

            $properties[] = [
                'id' => $property->id,
                'name' => (string) $property->name,
                'type' => (string) $property->type,
                'value' => $value,
            ];
        }

        return $properties;
    }

    private function publicValue(InventoryArticle $article, InventoryArticleProperties $property): string|bool|null
    {
        $raw = $property->getRelationValue('pivot')?->value;

        return match ($property->type) {
            'room' => $article->room['name'] ?? null,
            'manufacturer' => $article->manufacturer['name'] ?? null,
            'checkbox' => !in_array(strtolower(trim((string) $raw)), ['', '0', 'false', 'off'], true),
            default => $raw === null ? null : (string) $raw,
        };
    }

    /**
     * @return array<int|string, mixed>
     */
    public function publicRelations(): array
    {
        return [
            'category',
            'subCategory',
            'properties',
            'statusValues',
            'detailedArticleQuantities.status',
            'images' => fn ($query) => $query->inDisplayOrder(),
        ];
    }

    private function parseDate(?string $date): ?Carbon
    {
        if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        return rescue(static fn (): Carbon => Carbon::createFromFormat('Y-m-d', $date)->startOfDay(), null, false);
    }
}
