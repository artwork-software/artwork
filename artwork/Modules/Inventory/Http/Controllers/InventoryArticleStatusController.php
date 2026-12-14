<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Http\Requests\StoreInventoryArticleStatusRequest;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryArticleStatusRequest;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InventoryArticleStatusController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        $usage = $this->articleUsage();

        return Inertia::render('InventorySetting/ArticleStatusSettings', [
            'statuses' => InventoryArticleStatus::query()
                ->orderBy('order')
                ->orderBy('id')
                ->get()
                ->each(function (InventoryArticleStatus $status) use ($usage): void {
                    $status->setAttribute('articles_count', $usage[$status->id] ?? 0);
                }),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): void
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreInventoryArticleStatusRequest $request): void
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(InventoryArticleStatus $inventoryArticleStatus): void
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(InventoryArticleStatus $inventoryArticleStatus): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        UpdateInventoryArticleStatusRequest $request,
        InventoryArticleStatus $inventoryArticleStatus
    ): RedirectResponse {
        $inventoryArticleStatus->update($request->validated());

        return redirect()->back()->with('success', __('Status saved'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(InventoryArticleStatus $inventoryArticleStatus): void
    {
        //
    }

    /**
     * Persist a new status order (Ref 1.29). Expects an ordered array of status ids.
     */
    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:inventory_article_statuses,id'],
        ]);

        foreach ($validated['ids'] as $index => $id) {
            InventoryArticleStatus::where('id', $id)->update(['order' => $index]);
        }

        return redirect()->back()->with('success', __('Order saved'));
    }

    /**
     * Zahl der Artikel mit Bestand je Status in zwei gruppierten Abfragen: Mengenartikel über
     * ihre Statusmenge, Artikel mit Einzelinventar über ihre Einzelartikel. Gelöschte zählen nicht.
     *
     * @return array<int, int> Status-ID => Zahl der Artikel
     */
    private function articleUsage(): array
    {
        $byQuantity = DB::table('inventory_article_status_values as status_values')
            ->join('inventory_articles as articles', 'articles.id', '=', 'status_values.inventory_article_id')
            ->whereNull('articles.deleted_at')
            ->where('articles.is_detailed_quantity', false)
            ->whereRaw('CAST(status_values.value AS DECIMAL(12, 2)) > 0')
            ->groupBy('status_values.inventory_article_status_id')
            ->selectRaw(
                'status_values.inventory_article_status_id as status_id, '
                . 'COUNT(DISTINCT status_values.inventory_article_id) as articles_count'
            )
            ->pluck('articles_count', 'status_id');

        $byDetailedArticles = DB::table('inventory_detailed_quantity_articles as detailed')
            ->join('inventory_articles as articles', 'articles.id', '=', 'detailed.inventory_article_id')
            ->whereNull('articles.deleted_at')
            ->whereNull('detailed.deleted_at')
            ->where('articles.is_detailed_quantity', true)
            ->whereNotNull('detailed.inventory_article_status_id')
            ->groupBy('detailed.inventory_article_status_id')
            ->selectRaw(
                'detailed.inventory_article_status_id as status_id, '
                . 'COUNT(DISTINCT detailed.inventory_article_id) as articles_count'
            )
            ->pluck('articles_count', 'status_id');

        $usage = [];
        foreach ([$byQuantity, $byDetailedArticles] as $counts) {
            foreach ($counts as $statusId => $count) {
                $usage[(int) $statusId] = ($usage[(int) $statusId] ?? 0) + (int) $count;
            }
        }

        return $usage;
    }
}
