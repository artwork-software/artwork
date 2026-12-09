<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppInventoryArticlesRequest;
use Artwork\Modules\AppApi\Http\Requests\AppInventoryAvailabilityRequest;
use Artwork\Modules\AppApi\Http\Requests\AppStoreInventoryImageRequest;
use Artwork\Modules\AppApi\Http\Requests\AppUpdateInventoryArticleRequest;
use Artwork\Modules\AppApi\Services\AppInventoryService;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleImage;
use Artwork\Modules\Inventory\Repositories\InventoryArticleRepository;
use Artwork\Modules\Inventory\Services\InventoryArticleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Inventory for the app. Parity with the web: every user may look while the inventory module is on
 * (the route gate); editing needs "Create and edit inventory" and clearance for the article's
 * restricted tags, and saves through the web editor's service.
 */
class AppInventoryController extends Controller
{
    /** A phone list loads page by page; the web pages by 50. */
    private const PER_PAGE = 30;

    public function __construct(private readonly AppInventoryService $inventory)
    {
    }

    public function categories(): JsonResponse
    {
        return response()->json(['categories' => $this->inventory->categories()]);
    }

    public function index(AppInventoryArticlesRequest $request): JsonResponse
    {
        return response()->json($this->inventory->articlePage(
            $request->category(),
            $request->subCategory(),
            $request->search(),
            $request->roomId(),
            $request->statusId(),
            $request->propertyFilters(),
            $request->tagIds(),
            self::PER_PAGE,
        ));
    }

    public function show(Request $request, InventoryArticle $article): JsonResponse
    {
        return response()->json(['article' => $this->inventory->article($article, $request->user())]);
    }

    public function availability(AppInventoryAvailabilityRequest $request, InventoryArticle $article): JsonResponse
    {
        $start = $request->startDate()->format('Y-m-d');
        $end = $request->endDate()->format('Y-m-d');

        return response()->json([
            'start' => $start,
            'end' => $end,
            ...$this->inventory->availability($article, $start, $end),
        ]);
    }

    public function edit(Request $request, InventoryArticle $article): JsonResponse
    {
        abort_unless($this->inventory->canEdit($request->user(), $article), 403);

        return response()->json([
            'form' => $this->inventory->editorForm($article),
            'options' => $this->inventory->editorOptions($request->user()),
        ]);
    }

    public function update(
        AppUpdateInventoryArticleRequest $request,
        InventoryArticle $article,
        InventoryArticleService $articleService,
    ): JsonResponse {
        $updated = $articleService->update($article, $request);

        return response()->json(['article' => $this->inventory->article($updated, $request->user())]);
    }

    /** Adds a photo like the web editor (InventoryArticleRepository::addImages); a new main one replaces the old. */
    public function storeImage(
        AppStoreInventoryImageRequest $request,
        InventoryArticle $article,
        InventoryArticleRepository $articles,
    ): JsonResponse {
        $articles->addImages($article, [$request->uploadedFile('image')], $request->boolean('is_main') ? 0 : null);

        return response()->json(['article' => $this->inventory->article($article->refresh(), $request->user())], 201);
    }

    /** Removes a photo like the web editor's removed_image_ids (soft delete). */
    public function destroyImage(Request $request, InventoryArticle $article, InventoryArticleImage $image): Response
    {
        abort_unless($this->inventory->canEdit($request->user(), $article), 403);
        $image->delete();

        return response()->noContent();
    }
}
