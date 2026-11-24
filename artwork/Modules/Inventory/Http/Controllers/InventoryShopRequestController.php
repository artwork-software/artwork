<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Models\InventoryShopRequestItem;
use Artwork\Modules\Inventory\Services\InventoryShopRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shop-Anfragen in der Verwaltung: offene Anfragen ansehen, übernehmen oder ablehnen.
 */
class InventoryShopRequestController extends Controller
{
    public function __construct(private readonly InventoryShopRequestService $requestService)
    {
    }

    public function index(): JsonResponse
    {
        $requests = InventoryShopRequest::query()
            ->open()
            ->with([
                'items.article.category',
                'items.article.subCategory',
                'items.article.properties',
                'items.article.statusValues',
                'items.article.images' => fn ($query) => $query->orderBy('is_main_image', 'desc')->orderBy('id'),
            ])
            ->orderBy('created_at')
            ->get();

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
                'items' => $request->items
                    ->filter(fn (InventoryShopRequestItem $item): bool => $item->article !== null)
                    ->map(fn (InventoryShopRequestItem $item): array => [
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price !== null ? (float) $item->unit_price : null,
                        'is_trashed' => $item->article->trashed(),
                        'article' => $item->article,
                    ])->values(),
            ])->values(),
        ]);
    }

    public function count(): JsonResponse
    {
        return response()->json(['count' => InventoryShopRequest::query()->open()->count()]);
    }

    public function decline(Request $request, InventoryShopRequest $inventoryShopRequest): JsonResponse
    {
        abort_unless($inventoryShopRequest->isOpen(), 409, __('This request has already been handled.'));

        $this->requestService->decline($inventoryShopRequest, $request->user());

        return response()->json(status: 204);
    }
}
