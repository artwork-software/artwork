<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Http\Requests\StoreInventoryShopRequestRequest;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Artwork\Modules\Inventory\Services\InventoryShopRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Öffentlicher Shop: Katalog, Artikelseite, Warenkorb und Anfrage, alles ohne Anmeldung.
 */
class InventoryShopController extends Controller
{
    public function __construct(
        private readonly InventoryShopCatalogService $catalogService,
        private readonly InventoryShopRequestService $requestService,
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $this->catalogFilters($request);
        [$startDate, $endDate] = $this->catalogService->period($filters['start_date'], $filters['end_date']);

        $articles = $this->catalogService->paginate(
            $filters['search'],
            $filters['category'],
            $filters['sub_category'],
            $filters['properties']
        );
        // Raum-/Hersteller-Namen und die Ausgaben des Zeitraums gebündelt vorladen statt je Artikel
        InventoryArticle::preloadPropertyLookupsDeep([$articles]);
        $this->catalogService->preloadStock($articles->items(), $startDate, $endDate);
        $articles->through(
            fn (InventoryArticle $article): array => $this->catalogService->toPublic($article, $startDate, $endDate)
        );

        return Inertia::render('Shop/Catalog', [
            'articles' => $articles,
            'categories' => $this->catalogService->visibleCategories()->map(static fn ($category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'sub_categories' => $category->subCategories
                    ->map(static fn ($subCategory): array => ['id' => $subCategory->id, 'name' => $subCategory->name])
                    ->values(),
            ])->values(),
            'filterableProperties' => $this->catalogService->filterableProperties()
                ->map(static fn ($property): array => [
                    'id' => $property->id,
                    'name' => $property->name,
                    'values' => array_values($property->select_values ?? []),
                ])->values(),
            'filters' => [
                'search' => $filters['search'],
                'category' => $filters['category'],
                'sub_category' => $filters['sub_category'],
                // Zeitraum nur zurückgeben, wenn er aus der Adresse kommt (sonst gilt "heute" ohne Filter-Marke)
                'start_date' => $filters['start_date'] ? $startDate : null,
                'end_date' => $filters['start_date'] ? $endDate : null,
                'properties' => (object) $filters['properties'],
            ],
            'period' => ['start_date' => $startDate, 'end_date' => $endDate],
        ]);
    }

    public function show(Request $request, int $article): Response|SymfonyResponse
    {
        $period = $this->catalogFilters($request);
        $visible = $this->catalogService->findVisible($article);

        // Eigene Seite im Shop statt der Fehlerseite der internen Anwendung (deren Knopf zum Login führt)
        if ($visible === null) {
            return Inertia::render('Shop/NotFound')->toResponse($request)->setStatusCode(404);
        }

        [$startDate, $endDate] = $this->catalogService->period($period['start_date'], $period['end_date']);

        return Inertia::render('Shop/Article', [
            'article' => $this->catalogService->toPublic($visible, $startDate, $endDate),
            'period' => ['start_date' => $startDate, 'end_date' => $endDate],
            'hasExplicitPeriod' => $period['start_date'] !== null,
        ]);
    }

    /**
     * Filter aus der Adresse. Bewusst nachsichtig: ein geteilter oder von Hand veränderter Link mit
     * unbrauchbaren Werten soll die Übersicht zeigen und keinen Fehler auslösen. Unbrauchbares wird übergangen.
     *
     * @return array{
     *     search: string, category: int|null, sub_category: int|null,
     *     start_date: string|null, end_date: string|null, properties: array<int, string>
     * }
     */
    private function catalogFilters(Request $request): array
    {
        $string = static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '';
        $id = static fn (mixed $value): ?int => is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0
            ? (int) $value
            : null;
        $date = static fn (mixed $value): ?string => is_string($value)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
                ? $value
                : null;

        // nur Eigenschaften, die im Shop als Filter angeboten werden: ein alter Link mit einer inzwischen
        // gesperrten Eigenschaft soll keinen unsichtbaren Filter setzen
        $filterableIds = $this->catalogService->filterableProperties()->pluck('id')->all();
        $properties = [];
        $rawProperties = $request->query('properties');
        foreach (is_array($rawProperties) ? array_slice($rawProperties, 0, 20, true) : [] as $propertyId => $value) {
            if (in_array($id($propertyId), $filterableIds, true) && $string($value) !== '') {
                $properties[(int) $propertyId] = mb_substr($string($value), 0, 255);
            }
        }

        $startDate = $date($request->query('start_date'));

        // nur Kategorien, die der Shop zeigt, und nur Unterkategorien dieser Kategorie: sonst filtert ein
        // alter Link auf etwas, das in der Seitenleiste nicht vorkommt und sich nicht abwählen lässt
        $categories = $this->catalogService->visibleCategories();
        $subCategoryId = $id($request->query('sub_category'));
        // eine Unterkategorie allein genügt: ihre Kategorie ergibt sich daraus
        $category = $categories->firstWhere('id', $id($request->query('category')))
            ?? $categories->first(fn ($candidate): bool => $candidate->subCategories->contains('id', $subCategoryId));
        $subCategory = $category?->subCategories->firstWhere('id', $subCategoryId);

        return [
            'search' => mb_substr($string($request->query('search')), 0, 100),
            'category' => $category?->id,
            'sub_category' => $subCategory?->id,
            'start_date' => $startDate,
            'end_date' => $startDate !== null ? $date($request->query('end_date')) : null,
            'properties' => $properties,
        ];
    }

    public function cart(): Response
    {
        return Inertia::render('Shop/Cart');
    }

    /**
     * Aktuelle Daten der Artikel im Warenkorb (der Warenkorb selbst liegt im Browser).
     */
    public function cartItems(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        [$startDate, $endDate] = $this->catalogService->period(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );
        $articles = $this->catalogService->visibleArticlesQuery()
            ->with($this->catalogService->publicRelations())
            ->whereIn('id', $validated['ids'])
            ->get();
        InventoryArticle::preloadPropertyLookupsDeep([$articles]);
        $this->catalogService->preloadStock($articles, $startDate, $endDate);

        return response()->json([
            'articles' => $articles
                ->map(fn (InventoryArticle $article): array => $this->catalogService->toPublic(
                    $article,
                    $startDate,
                    $endDate
                ))
                ->values(),
        ]);
    }

    public function storeRequest(StoreInventoryShopRequestRequest $request): RedirectResponse
    {
        // Bots bekommen dieselbe Antwort wie Menschen, gespeichert wird nichts
        if (!$request->isLikelyBot()) {
            $created = $this->requestService->create($request->validated(), $request->validated('items'));

            if ($created === null) {
                return Redirect::back()->withErrors([
                    'items' => __('The selected articles are no longer available in the shop.'),
                ]);
            }
        }

        return Redirect::route('shop.requests.sent');
    }

    public function requestSent(): Response
    {
        return Inertia::render('Shop/RequestSent');
    }
}
