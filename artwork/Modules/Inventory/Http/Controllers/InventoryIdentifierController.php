<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierContentModeEnum;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Artwork\Modules\Inventory\Http\Requests\PrintInventoryLabelsRequest;
use Artwork\Modules\Inventory\Http\Requests\StoreInventoryIdentifierRequest;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryIdentifierSettingsRequest;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Artwork\Modules\Inventory\Services\InventoryIdentifierService;
use Artwork\Modules\Inventory\Services\InventoryLabelService;
use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Artwork\Modules\Inventory\Services\InventoryTagPermissionService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redirect;
use Symfony\Component\HttpFoundation\HeaderUtils;

class InventoryIdentifierController extends Controller
{
    public function __construct(
        private readonly InventoryIdentifierService $identifierService,
        private readonly InventoryLabelService $labelService,
        private readonly InventoryLendingSettings $settings,
        private readonly InventoryShopCatalogService $shopCatalog,
        private readonly InventoryTagPermissionService $tagPermissions,
    ) {
    }

    /**
     * Kennungen eines Artikels und seiner Einzelstücke.
     */
    public function index(InventoryArticle $inventoryArticle): JsonResponse
    {
        $inventoryArticle->load(['identifiers', 'detailedArticleQuantities.identifiers']);

        return response()->json([
            'article' => $inventoryArticle->identifiers->map($this->identifierPayload(...))->values(),
            'detailed_articles' => $inventoryArticle->detailedArticleQuantities
                ->map(fn (InventoryDetailedQuantityArticle $detailedArticle): array => [
                    'id' => $detailedArticle->id,
                    'name' => $detailedArticle->name,
                    'inventory_number' => $detailedArticle->inventory_number,
                    'identifiers' => $detailedArticle->identifiers->map($this->identifierPayload(...))->values(),
                ])
                ->values(),
        ]);
    }

    /**
     * Mehrere Artikel mit ihren Stücken und vorhandenen Codes für das Zuordnen in einem Durchgang: eine
     * Antwort statt zweier Abrufe je Artikel, ohne Code-Bilder. Die Reihenfolge folgt der Auswahl.
     */
    public function assignable(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'article_ids' => ['required', 'array', 'max:500'],
            'article_ids.*' => ['integer'],
        ]);

        $articles = InventoryArticle::query()
            ->whereIn('id', $validated['article_ids'])
            ->with([
                'identifiers:id,identifiable_id,identifiable_type,type,value',
                'detailedArticleQuantities:id,inventory_article_id,name,inventory_number',
                'detailedArticleQuantities.identifiers:id,identifiable_id,identifiable_type,type,value',
                'images' => fn ($query) => $query->orderBy('is_main_image', 'desc')->orderBy('id'),
            ])
            ->get(['id', 'name', 'inventory_number', 'is_detailed_quantity'])
            ->keyBy('id');
        $codes = static fn ($identifiers): array => $identifiers
            ->map(static fn (InventoryIdentifier $identifier): array => [
                'id' => $identifier->id,
                'type' => $identifier->type->value,
                'value' => $identifier->value,
            ])->values()->all();

        return response()->json([
            'articles' => collect($validated['article_ids'])
                ->unique()
                ->map(fn ($id) => $articles->get((int) $id))
                ->filter()
                ->map(fn (InventoryArticle $article): array => [
                    'article' => [
                        'id' => $article->id,
                        'name' => $article->name,
                        'inventory_number' => $article->inventory_number,
                        'is_detailed_quantity' => (bool) $article->is_detailed_quantity,
                    ],
                    'image' => ($image = $article->images->first()) ? ($image->thumbnail ?: $image->image) : null,
                    'identifiers' => [
                        'article' => $codes($article->identifiers),
                        'detailed_articles' => $article->detailedArticleQuantities
                            ->map(fn (InventoryDetailedQuantityArticle $piece): array => [
                                'id' => $piece->id,
                                'name' => $piece->name,
                                'inventory_number' => $piece->inventory_number,
                                'identifiers' => $codes($piece->identifiers),
                            ])->values()->all(),
                    ],
                ])
                ->values(),
        ]);
    }

    public function store(StoreInventoryIdentifierRequest $request): JsonResponse
    {
        $owner = $request->owner();
        $this->authorizeTagAccess(
            $request->user(),
            $owner instanceof InventoryDetailedQuantityArticle ? $owner->article()->withTrashed()->first() : $owner
        );
        $type = InventoryIdentifierTypeEnum::from($request->validated('type'));

        $identifier = $request->filled('value')
            ? $this->identifierService->adopt($owner, $type, $request->validated('value'), $request->user())
            : $this->identifierService->generate(
                $owner,
                $type,
                InventoryIdentifierContentModeEnum::tryFrom((string) $request->validated('content_mode'))
                    ?? $this->settings->defaultContentMode(),
                $request->user()
            );

        return response()->json($this->identifierPayload($identifier), 201);
    }

    public function destroy(Request $request, InventoryIdentifier $inventoryIdentifier): JsonResponse
    {
        $this->authorizeTagAccess($request->user(), $this->owningArticle($inventoryIdentifier));
        $inventoryIdentifier->delete();

        return response()->json(status: 204);
    }

    /**
     * Findet das Stück zu einem Scan. Bewusst ohne Übersichtsrecht nutzbar, wie die übrigen
     * Artikel-Endpunkte, weil auch Materialausgaben aus Projekten heraus scannen.
     */
    public function resolve(Request $request): JsonResponse
    {
        $validated = $request->validate(['content' => ['required', 'string', 'max:2000']]);
        $resolved = $this->identifierService->resolve($validated['content']);

        if (!$resolved) {
            return response()->json(['message' => __('No article found for this code.')], 404);
        }

        $article = $resolved['article']->load(['images', 'category', 'subCategory']);
        $mainImage = $article->images->firstWhere('is_main_image', true) ?? $article->images->first();

        return response()->json([
            'article' => [
                'id' => $article->id,
                'name' => $article->name,
                'inventory_number' => $article->inventory_number,
                'quantity' => $article->quantity,
                'is_detailed_quantity' => $article->is_detailed_quantity,
                'category' => $article->category?->name,
                'sub_category' => $article->subCategory?->name,
                'image' => $mainImage?->thumbnail ?: $mainImage?->image,
            ],
            'detailed_article' => $resolved['detailed_article'] ? [
                'id' => $resolved['detailed_article']->id,
                'name' => $resolved['detailed_article']->name,
                'inventory_number' => $resolved['detailed_article']->inventory_number,
            ] : null,
            'identifier' => $resolved['identifier'] ? [
                'id' => $resolved['identifier']->id,
                'type' => $resolved['identifier']->type->value,
                'value' => $resolved['identifier']->value,
            ] : null,
        ]);
    }

    /**
     * Ziel eines gescannten Codes mit Adresse: Wer das Inventar sehen darf, landet am Artikel.
     */
    public function open(string $code): RedirectResponse
    {
        if (auth()->check()) {
            $resolved = $this->identifierService->resolve($code);

            abort_if(!$resolved, 404);

            if (Gate::allows('view-inventory')) {
                return Redirect::route('inventory.index', array_filter([
                    'open_article' => $resolved['article']->id,
                    'open_detailed_article' => $resolved['detailed_article']?->id,
                ]));
            }

            abort_unless($this->isVisibleInShop($resolved['article']->id), 403);

            return Redirect::route('shop.articles.show', ['article' => $resolved['article']->id]);
        }

        // Gäste: nur echte Kennungen (keine fortlaufenden Inventarnummern) und dieselbe Antwort für
        // unbekannte Codes wie für Artikel außerhalb des Shops, damit sich nichts abfragen lässt
        $resolved = $this->identifierService->resolve($code, identifiersOnly: true);

        if ($resolved && $this->isVisibleInShop($resolved['article']->id)) {
            return Redirect::route('shop.articles.show', ['article' => $resolved['article']->id]);
        }

        return Redirect::guest(route('login'));
    }

    /**
     * Kennungen anlegen und löschen ist ein Schreibvorgang am Artikel: Es gilt derselbe Schutz durch
     * eingeschränkte Tags wie beim Bearbeiten des Artikels.
     */
    private function authorizeTagAccess(User $user, ?InventoryArticle $article): void
    {
        if ($article === null || $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return;
        }

        abort_unless(
            $this->tagPermissions->userCanEditArticle($user, $article),
            403,
            'Dieser Artikel ist über eingeschränkte Tags geschützt.'
        );
    }

    /**
     * Artikel, zu dem eine Kennung gehört, auch wenn er oder das Einzelstück im Papierkorb liegt.
     */
    private function owningArticle(InventoryIdentifier $identifier): ?InventoryArticle
    {
        $owner = $identifier->identifiable()->withTrashed()->first();

        return $owner instanceof InventoryDetailedQuantityArticle
            ? $owner->article()->withTrashed()->first()
            : ($owner instanceof InventoryArticle ? $owner : null);
    }

    private function isVisibleInShop(int $articleId): bool
    {
        return $this->settings->shop_enabled && $this->shopCatalog->findVisible($articleId) !== null;
    }

    public function labels(PrintInventoryLabelsRequest $request): Response
    {
        $identifiers = InventoryIdentifier::query()
            ->whereIn('id', $request->validated('identifier_ids', []))
            // Etiketten von Einzelstücken nennen den Artikel: gleich mitladen statt je Etikett abfragen
            ->with(['identifiable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                InventoryDetailedQuantityArticle::class => ['article'],
            ])])
            ->get();

        if ($request->filled('article_ids')) {
            $type = InventoryIdentifierTypeEnum::tryFrom((string) $request->validated('type'))
                ?? InventoryIdentifierTypeEnum::DataMatrix;
            $contentMode = InventoryIdentifierContentModeEnum::tryFrom((string) $request->validated('content_mode'))
                ?? $this->settings->defaultContentMode();

            $articles = InventoryArticle::query()
                ->whereIn('id', $request->validated('article_ids'))
                ->with(['identifiers', 'detailedArticleQuantities.identifiers'])
                ->orderBy('name')
                ->get();
            // Drucken vorhandener Codes ist frei; wo ein Code neu entsteht, gilt der Schutz durch Tags
            $articles
                ->filter(fn (InventoryArticle $article): bool => $this->identifierService
                    ->needsGeneratedIdentifier($article, $type))
                ->each(fn (InventoryArticle $article) => $this->authorizeTagAccess($request->user(), $article));

            $identifiers = $identifiers->toBase()->merge($this->identifierService->ensureForArticles(
                $articles,
                $type,
                $contentMode,
                $request->user()
            ));
        }

        $printable = $identifiers->filter(
            fn (InventoryIdentifier $identifier): bool => $identifier->type->barcodeLibraryType() !== null
                && $identifier->identifiable !== null
        )->values();

        abort_if($printable->isEmpty(), 422, __('There are no codes to print.'));

        return response($this->labelService->renderPdf($printable, $request->validated('mode')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                'etiketten-' . now()->format('Y-m-d') . '.pdf'
            ),
        ]);
    }

    public function updateSettings(UpdateInventoryIdentifierSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->settings->identifier_types_enabled = array_values($validated['identifier_types_enabled']);
        $this->settings->identifier_default_content_mode = $validated['identifier_default_content_mode'];
        if (array_key_exists('identifier_auto_generate', $validated)) {
            $this->settings->identifier_auto_generate = (bool) $validated['identifier_auto_generate'];
        }
        $this->settings->label_layout = [
            'mode' => $validated['label_layout']['mode'],
            'label_width_mm' => (float) $validated['label_layout']['label_width_mm'],
            'label_height_mm' => (float) $validated['label_layout']['label_height_mm'],
            'columns' => (int) $validated['label_layout']['columns'],
            'rows' => (int) $validated['label_layout']['rows'],
            'page_margin_top_mm' => (float) $validated['label_layout']['page_margin_top_mm'],
            'page_margin_left_mm' => (float) $validated['label_layout']['page_margin_left_mm'],
            'gap_x_mm' => (float) $validated['label_layout']['gap_x_mm'],
            'gap_y_mm' => (float) $validated['label_layout']['gap_y_mm'],
            'show_name' => (bool) $validated['label_layout']['show_name'],
            'show_inventory_number' => (bool) $validated['label_layout']['show_inventory_number'],
        ];
        $this->settings->save();

        return Redirect::back();
    }

    /**
     * @return array<string, mixed>
     */
    private function identifierPayload(InventoryIdentifier $identifier): array
    {
        return [
            'id' => $identifier->id,
            'type' => $identifier->type->value,
            'value' => $identifier->value,
            'content_mode' => $identifier->content_mode->value,
            'is_generated' => $identifier->is_generated,
            'content' => $this->identifierService->encodedContent($identifier),
            'image' => $identifier->type->barcodeLibraryType() !== null
                ? $this->labelService->codeImageDataUri($identifier)
                : null,
        ];
    }
}
