<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Core\Localization\SupportedLocales;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Http\Middleware\SetShopLocale;
use Artwork\Modules\Inventory\Http\Requests\StoreInventoryShopRequestRequest;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Services\InventoryIdentifierService;
use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Artwork\Modules\Inventory\Services\InventoryShopRequestService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\Inventory\Support\ShopSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
        private readonly InventoryLendingSettings $lendingSettings,
        private readonly GeneralSettings $generalSettings,
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $this->catalogFilters($request);
        [$startDate, $endDate] = $this->catalogService->period($filters['start_date'], $filters['end_date']);

        $articles = $this->catalogService->paginate($filters, $startDate, $endDate);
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
            'filterableProperties' => $this->catalogService->publicFilters(),
            'filters' => [
                'search' => $filters['search'],
                'category' => $filters['category'],
                'sub_category' => $filters['sub_category'],
                // Zeitraum nur zurückgeben, wenn er aus der Adresse kommt (sonst gilt "heute" ohne Filter-Marke)
                'start_date' => $filters['start_date'] ? $startDate : null,
                'end_date' => $filters['start_date'] ? $endDate : null,
                'properties' => (object) $filters['properties'],
                'ranges' => (object) $filters['ranges'],
                'sort' => $filters['sort'],
                'only_available' => $filters['only_available'],
            ],
            'period' => ['start_date' => $startDate, 'end_date' => $endDate],
        ])->withViewData(['meta' => $this->meta(
            $this->catalogService->shopTitle(),
            $this->lendingSettings->shop_intro_text
                ?: __('Browse the articles, collect them in the cart and send a request.'),
            $this->generalSettings->banner_path ?: $this->generalSettings->big_logo_path,
            route('shop.index')
        )]);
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

        $related = $this->catalogService->related($visible);
        InventoryArticle::preloadPropertyLookupsDeep([$related]);
        $this->catalogService->preloadStock($related, $startDate, $endDate);

        return Inertia::render('Shop/Article', [
            'article' => $this->catalogService->toPublic($visible, $startDate, $endDate),
            'related' => $related
                ->map(fn (InventoryArticle $article): array => $this->catalogService->toPublic(
                    $article,
                    $startDate,
                    $endDate
                ))
                ->values(),
            'period' => ['start_date' => $startDate, 'end_date' => $endDate],
            'hasExplicitPeriod' => $period['start_date'] !== null,
        ])->withViewData(['meta' => $this->meta(
            $visible->name . ' · ' . $this->catalogService->shopTitle(),
            $visible->description
                ?: implode(' · ', array_filter([$visible->category?->name, $visible->subCategory?->name])),
            $visible->images->first()?->image,
            route('shop.articles.show', ['article' => $visible->id])
        )]);
    }

    /**
     * Angaben für Suchmaschinen und die Vorschau geteilter Links. Die Seite selbst entsteht erst im Browser,
     * diese Zeilen stehen schon in der Antwort des Servers.
     *
     * @return array{title: string, description: string, image: string|null, url: string}
     */
    private function meta(string $title, ?string $description, ?string $imagePath, string $url): array
    {
        return [
            'title' => $title,
            'description' => Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) $description)), 160),
            'image' => $imagePath ? url(Storage::disk('public')->url($imagePath)) : null,
            'url' => $url,
        ];
    }

    /**
     * Filter aus der Adresse. Bewusst nachsichtig: ein geteilter oder von Hand veränderter Link mit
     * unbrauchbaren Werten soll die Übersicht zeigen und keinen Fehler auslösen. Unbrauchbares wird übergangen.
     *
     * @return array{
     *     search: string, category: int|null, sub_category: int|null,
     *     start_date: string|null, end_date: string|null, properties: array<int, string>,
     *     ranges: array<int, array{min: float|null, max: float|null}>, sort: string, only_available: bool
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
        $filterable = $this->catalogService->filterableProperties()->keyBy('id');
        $properties = [];
        $rawProperties = $request->query('properties');
        foreach (is_array($rawProperties) ? array_slice($rawProperties, 0, 20, true) : [] as $propertyId => $value) {
            $property = $filterable->get($id($propertyId));
            if ($property && $this->catalogService->isSelection($property) && $string($value) !== '') {
                $properties[(int) $propertyId] = mb_substr($string($value), 0, 255);
            }
        }

        // Zahlenfelder: von/bis; ein vertauschter Bereich wird gedreht statt nichts zu finden
        $number = static fn (mixed $value): ?float => is_scalar($value)
            && preg_match('/^-?\d{1,9}([.,]\d{1,4})?$/', trim((string) $value)) === 1
                ? (float) str_replace(',', '.', trim((string) $value))
                : null;
        $ranges = [];
        $rawRanges = $request->query('ranges');
        foreach (is_array($rawRanges) ? array_slice($rawRanges, 0, 20, true) : [] as $propertyId => $range) {
            $property = $filterable->get($id($propertyId));
            $min = is_array($range) ? $number($range['min'] ?? null) : null;
            $max = is_array($range) ? $number($range['max'] ?? null) : null;
            if (!$property || $this->catalogService->isSelection($property) || ($min === null && $max === null)) {
                continue;
            }
            if ($min !== null && $max !== null && $min > $max) {
                [$min, $max] = [$max, $min];
            }
            $ranges[(int) $propertyId] = ['min' => $min, 'max' => $max];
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
            'ranges' => $ranges,
            'sort' => $request->query('sort') === InventoryShopCatalogService::SORT_NEWEST
                ? InventoryShopCatalogService::SORT_NEWEST
                : InventoryShopCatalogService::SORT_NAME,
            // "nur Verfügbares" bewertet den ganzen sichtbaren Bestand: je Adresse nur begrenzt oft, danach
            // zeigt die Übersicht wieder alles (statt einer Fehlerseite)
            'only_available' => $request->query('available') === '1'
                && RateLimiter::attempt(
                    'shop-available:' . ShopSender::key($request->ip()),
                    40,
                    static fn (): bool => true,
                    60
                ),
        ];
    }

    /**
     * Verfügbarkeit je Tag für den Kalender der Artikelseite. Monate außerhalb des gezeigten Bereichs und
     * unbrauchbare Angaben fallen auf den laufenden Monat zurück.
     */
    public function availability(Request $request, int $article): JsonResponse
    {
        $visible = $this->catalogService->findVisibleForStock($article);
        abort_if($visible === null, 404);

        [$firstMonth, $lastMonth] = $this->catalogService->calendarRange();
        $month = $request->query('month');
        $month = is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
            && $month >= $firstMonth && $month <= $lastMonth
                ? $month
                : $firstMonth;

        return response()->json([
            'month' => $month,
            'first_month' => $firstMonth,
            'last_month' => $lastMonth,
            'total' => (int) $visible->readyQuantity(),
            'days' => $this->catalogService->monthAvailability($visible, $month),
        ]);
    }

    /**
     * Sprache des Shops wählen. Gilt nur im Shop, in der Sitzung und per Cookie auch beim nächsten Besuch.
     */
    public function locale(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(SupportedLocales::codes())],
        ]);

        $request->session()->put(SetShopLocale::KEY, $validated['locale']);

        return response()
            ->json(['locale' => $validated['locale']])
            ->withCookie(cookie()->forever(SetShopLocale::KEY, $validated['locale']));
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
            // Grenzen je Absender und eine Notbremse über alle: eine Flut soll die Verwaltung nicht lahmlegen
            if ($this->requestService->dailyLimitReached($request->validated('email'), $request->ip())) {
                return Redirect::back()->withErrors([
                    'items' => __('Too many requests have been sent today. Please try again tomorrow or contact us directly.'),
                ]);
            }

            $created = $this->requestService->create(
                $request->validated(),
                $request->validated('items'),
                $request->ip()
            );

            if ($created === null) {
                return Redirect::back()->withErrors([
                    'items' => __('The selected articles are no longer available in the shop.'),
                ]);
            }

            $receiptSent = $this->requestService->sendReceipt($created, $request->ip());
        }

        // Nummer und Angaben der Anfrage einmalig für die Bestätigungsseite: an der Kasse nennt man die Nummer
        return Redirect::route('shop.requests.sent')->with('shop_request_sent', isset($created) ? [
            'number' => $created->id,
            'name' => $created->name,
            // ob eine Eingangsbestätigung unterwegs ist (nicht bei Anfragen ohne Adresse oder über der Tagesgrenze)
            'has_email' => $receiptSent ?? false,
            'status_url' => route('shop.requests.status', ['token' => $created->public_token]),
        ] : null);
    }

    public function requestSent(Request $request): Response
    {
        return Inertia::render('Shop/RequestSent', [
            'sent' => $request->session()->get('shop_request_sent'),
        ]);
    }

    /**
     * Stand der eigenen Anfrage über den Link aus Bestätigungsseite und E-Mail. Der Link ist lang und zufällig;
     * wer ihn nicht kennt, bekommt die Seite "nicht gefunden".
     */
    public function requestStatus(Request $request, string $token): Response|SymfonyResponse
    {
        $shopRequest = InventoryShopRequest::query()
            ->where('public_token', $token)
            ->with(['items.article', 'externalIssue:id,issue_date,return_date,return_status,received_by_id'])
            ->first();

        if ($shopRequest === null || $this->requestService->statusLinkExpired($shopRequest)) {
            return Inertia::render('Shop/NotFound')->toResponse($request)->setStatusCode(404);
        }

        return Inertia::render('Shop/RequestStatus', [
            'request' => [
                'number' => $shopRequest->id,
                'name' => $shopRequest->name,
                'status' => $shopRequest->status->value,
                'created_at' => $shopRequest->created_at?->toIso8601String(),
                'start_date' => $shopRequest->start_date?->toDateString(),
                'end_date' => $shopRequest->end_date?->toDateString(),
                // ohne Benachrichtigung ist der Grund eine interne Notiz des Hauses
                'decline_reason' => $shopRequest->decline_reason_shared ? $shopRequest->decline_reason : null,
                // nach der Zusage gilt der Zeitraum der Ausleihe (die Kasse kann ihn angepasst haben)
                'rental' => $shopRequest->externalIssue ? [
                    'issue_date' => $shopRequest->externalIssue->issue_date?->toDateString(),
                    'return_date' => $shopRequest->externalIssue->return_date?->toDateString(),
                    'returned' => $shopRequest->externalIssue->counts_as_returned,
                ] : null,
                'items' => $shopRequest->items
                    ->filter(fn ($item): bool => $item->article !== null)
                    ->map(fn ($item): array => [
                        'name' => $item->article->name,
                        'quantity' => $item->quantity,
                    ])->values(),
            ],
            'note' => $this->lendingSettings->shop_request_note,
        ]);
    }

    /**
     * Code am Stück mit der Kamera des Telefons gescannt: liefert den Artikel, wenn er im Shop steht.
     * Nur echte Kennungen zählen (keine Inventarnummern), und jede andere Eingabe bekommt dieselbe Antwort:
     * über den Scan lässt sich nichts über nicht freigegebene Artikel herausfinden.
     */
    public function scan(Request $request, InventoryIdentifierService $identifierService): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['required', 'string', 'max:2000'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        // ohne eingeschaltetes Kennungsverfahren gibt es den Scan nicht
        abort_if($this->lendingSettings->enabledIdentifierTypes() === [], 404);

        $resolved = $identifierService->resolve($validated['content'], true);
        $visible = $resolved ? $this->catalogService->findVisible($resolved['article']->id) : null;

        if ($visible === null) {
            return response()->json(['message' => __('No article of the shop belongs to this code.')], 404);
        }

        [$startDate, $endDate] = $this->catalogService->period(
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null
        );
        InventoryArticle::preloadPropertyLookupsDeep([[$visible]]);
        $this->catalogService->preloadStock([$visible], $startDate, $endDate);

        return response()->json([
            'article' => $this->catalogService->toPublic($visible, $startDate, $endDate),
            // der Code hängt an einem bestimmten Stück: es wandert mit in den Warenkorb
            // der Name eines Einzelstücks kann interne Notizen tragen und geht nicht nach außen: nach außen
            // heißt es nach dem Artikel und seiner laufenden Nummer
            'piece' => $resolved['detailed_article'] ? [
                'id' => $resolved['detailed_article']->id,
                'name' => trim($visible->name . ' #' . ($resolved['detailed_article']->detail_number ?? '')),
            ] : null,
        ]);
    }
}
