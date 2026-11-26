<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Enums\InventoryShopRequestStatusEnum;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Models\InventoryShopRequestItem;
use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Artwork\Modules\Inventory\Services\InventoryShopRequestService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shop-Anfragen in der Verwaltung: offene Anfragen ansehen, übernehmen oder ablehnen.
 */
class InventoryShopRequestController extends Controller
{
    private const ARCHIVE_PER_PAGE = 20;

    private const OPEN_LIMIT = 100;

    public function __construct(
        private readonly InventoryShopRequestService $requestService,
        private readonly InventoryLendingSettings $settings,
        private readonly InventoryShopCatalogService $catalogService,
    ) {
    }

    /**
     * Offene Anfragen vollständig (sie werden zu Ausgaben), bearbeitete als Archiv seitenweise.
     */
    public function index(Request $request): JsonResponse
    {
        $archive = $request->query('status') === 'handled';
        /** @var array<int, array<int, int>> $available Anfrage-ID => Artikel-ID => frei im Zeitraum */
        $available = [];

        $query = InventoryShopRequest::query()->with([
            'items.article.category',
            'items.article.subCategory',
            'items.article.properties',
            'items.article.statusValues',
            'items.article.images' => fn ($query) => $query->orderBy('is_main_image', 'desc')->orderBy('id'),
        ]);

        if ($archive) {
            $paginator = $query->handled()
                ->with(['externalIssue:id,name', 'handledBy:id,first_name,last_name'])
                ->orderByDesc('handled_at')
                ->orderByDesc('id')
                ->paginate(self::ARCHIVE_PER_PAGE);
            $requests = $paginator->getCollection();
        } else {
            $paginator = null;
            // höchstens so viele auf einmal: eine Flut soll die Liste nicht unbedienbar machen
            $requests = $query->open()->orderBy('created_at')->limit(self::OPEN_LIMIT)->get();
            // Verfügbarkeit je Anfragezeitraum: die Ausgaben des Zeitraums einmal laden statt je Position.
            // Auf Kopien der Artikel, weil derselbe Artikel in mehreren Anfragen dasselbe Objekt ist und
            // jede Anfrage ihren eigenen Zeitraum hat.
            foreach ($requests as $openRequest) {
                if (!$openRequest->start_date || !$openRequest->end_date) {
                    continue;
                }
                $start = $openRequest->start_date->toDateString();
                $end = $openRequest->end_date->toDateString();
                $copies = $openRequest->items->pluck('article')->filter()->reject->trashed()
                    ->map(static fn (InventoryArticle $article): InventoryArticle => clone $article)
                    ->values();
                $this->catalogService->preloadStock($copies, $start, $end);
                foreach ($copies as $copy) {
                    $available[$openRequest->id][$copy->id] = (int) $copy->getAvailableStock($start, $end)['available'];
                }
            }
        }

        // gescannte Einzelstücke der Positionen in einer Abfrage
        $pieces = InventoryDetailedQuantityArticle::query()
            ->whereIn('id', $requests->flatMap(
                fn (InventoryShopRequest $request) => $request->items->flatMap(
                    fn (InventoryShopRequestItem $item): array => $item->detailed_article_ids ?? []
                )
            )->unique()->all())
            ->get(['id', 'name', 'inventory_number'])
            ->keyBy('id');

        InventoryArticle::preloadPropertyLookupsDeep(
            [$requests->flatMap(fn (InventoryShopRequest $request) => $request->items->pluck('article')->filter())]
        );

        return response()->json([
            'requests' => $requests->map(fn (InventoryShopRequest $request): array => [
                'id' => $request->id,
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'organization' => $request->organization,
                'message' => $request->message,
                'start_date' => $request->start_date?->toDateString(),
                'end_date' => $request->end_date?->toDateString(),
                'created_at' => $request->created_at?->toIso8601String(),
                'status' => $request->status->value,
                'decline_reason' => $request->decline_reason,
                'handled_at' => $request->handled_at?->toIso8601String(),
                'handled_by' => $archive ? $request->handledBy?->full_name : null,
                'external_issue' => $archive && $request->externalIssue
                    ? ['id' => $request->externalIssue->id, 'name' => $request->externalIssue->name]
                    : null,
                'items' => $request->items
                    ->filter(fn (InventoryShopRequestItem $item): bool => $item->article !== null)
                    ->map(fn (InventoryShopRequestItem $item): array => [
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price !== null ? (float) $item->unit_price : null,
                        'is_trashed' => $item->article->trashed(),
                        'pieces' => collect($item->detailed_article_ids ?? [])
                            ->map(fn (int $id) => $pieces->get($id))
                            ->filter()
                            ->map(fn (InventoryDetailedQuantityArticle $piece): array => [
                                'id' => $piece->id,
                                'name' => $piece->name,
                                'inventory_number' => $piece->inventory_number,
                            ])->values(),
                        // offene Anfragen: wie viel im angefragten Zeitraum frei ist (Engpässe früh sehen)
                        'available' => $available[$request->id][$item->article->id] ?? null,
                        'article' => $item->article,
                    ])->values(),
            ])->values(),
            'has_more' => $paginator?->hasMorePages() ?? false,
            'retention_days' => $this->settings->shop_request_retention_days,
        ]);
    }

    public function reopen(InventoryShopRequest $inventoryShopRequest): JsonResponse
    {
        abort_unless(
            $inventoryShopRequest->status === InventoryShopRequestStatusEnum::Declined,
            409,
            __('Only declined requests can be reopened.')
        );

        $this->requestService->reopen($inventoryShopRequest);

        return response()->json(status: 204);
    }

    public function count(): JsonResponse
    {
        return response()->json(['count' => InventoryShopRequest::query()->open()->count()]);
    }

    public function decline(Request $request, InventoryShopRequest $inventoryShopRequest): JsonResponse
    {
        abort_unless($inventoryShopRequest->isOpen(), 409, __('This request has already been handled.'));

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
            'notify' => ['nullable', 'boolean'],
        ]);

        $this->requestService->decline(
            $inventoryShopRequest,
            $request->user(),
            $validated['reason'] ?? null,
            (bool) ($validated['notify'] ?? false)
        );

        return response()->json(status: 204);
    }
}
