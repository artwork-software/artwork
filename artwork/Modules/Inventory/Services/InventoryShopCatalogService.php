<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Außensicht des Inventars für den öffentlichen Shop. Nach außen geht nur, was hier ausdrücklich
 * zusammengestellt wird: Artikel freigegebener Kategorien und freigegebene Eigenschaften.
 */
class InventoryShopCatalogService
{
    public const PER_PAGE = 24;

    /** Typen, deren Werte nie nach außen gehen (Dateipfade). */
    private const HIDDEN_PROPERTY_TYPES = ['file'];

    private const FILTERABLE_PROPERTY_TYPES = ['selection', 'select'];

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
            ->whereHas('category', fn (Builder $query) => $query->where('show_in_shop', true));
    }

    /**
     * @param array<int|string, mixed> $propertyFilters Eigenschafts-ID => gewählte Antwort
     * @return LengthAwarePaginator<int, InventoryArticle>
     */
    public function paginate(
        ?string $search,
        ?int $categoryId,
        ?int $subCategoryId,
        array $propertyFilters = []
    ): LengthAwarePaginator {
        $query = $this->visibleArticlesQuery()->with($this->publicRelations());

        if ($search !== null && trim($search) !== '') {
            $pattern = '%' . addcslashes(trim($search), '%_\\') . '%';
            $query->where(function (Builder $inner) use ($pattern): void {
                $inner->where('name', 'like', $pattern)->orWhere('description', 'like', $pattern);
            });
        }

        if ($categoryId) {
            $query->where('inventory_category_id', $categoryId);
        }

        if ($subCategoryId) {
            $query->where('inventory_sub_category_id', $subCategoryId);
        }

        $filterableIds = $this->filterableProperties()->pluck('id')->all();

        foreach ($propertyFilters as $propertyId => $value) {
            if (!is_scalar($value) || (string) $value === '' || !in_array((int) $propertyId, $filterableIds, true)) {
                continue;
            }

            $query->whereHas('properties', function (Builder $inner) use ($propertyId, $value): void {
                $inner->where('inventory_article_properties.id', (int) $propertyId)
                    ->where('inventory_property_values.value', (string) $value);
            });
        }

        return $query->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
    }

    public function findVisible(int $articleId): ?InventoryArticle
    {
        return $this->visibleArticlesQuery()->with($this->publicRelations())->find($articleId);
    }

    /**
     * Freigegebene Auswahl-Eigenschaften als Filter im Shop.
     *
     * @return Collection<int, InventoryArticleProperties>
     */
    public function filterableProperties(): Collection
    {
        return $this->filterableProperties ??= InventoryArticleProperties::query()
            ->where('show_in_shop', true)
            ->where('is_filterable', true)
            ->whereIn('type', self::FILTERABLE_PROPERTY_TYPES)
            ->ordered()
            ->get(['id', 'name', 'type', 'select_values']);
    }

    /**
     * Lädt die Ausgaben des Zeitraums für alle Artikel in zwei Abfragen vor. Ohne das fragt die
     * Verfügbarkeitsberechnung je Artikel zweimal die Datenbank (Übersicht: rund 50 Abfragen je Seite).
     *
     * @param iterable<int, InventoryArticle> $articles
     */
    public function preloadStock(iterable $articles, ?string $startDate, ?string $endDate): void
    {
        [$start, $end] = $this->period($startDate, $endDate);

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
        $start = $this->parseDate($startDate) ?? Carbon::today();
        $end = $this->parseDate($endDate) ?? $start->copy();

        if ($end->lt($start)) {
            $end = $start->copy();
        }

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
            'images' => fn ($query) => $query->orderBy('is_main_image', 'desc')->orderBy('id'),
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
