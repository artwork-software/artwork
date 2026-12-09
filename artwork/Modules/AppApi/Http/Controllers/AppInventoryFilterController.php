<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppInventoryFilterOptionsRequest;
use Artwork\Modules\AppApi\Http\Requests\AppStoreInventoryFilterPresetRequest;
use Artwork\Modules\AppApi\Http\Requests\AppUpdateInventoryFilterPresetRequest;
use Artwork\Modules\AppApi\Services\AppInventoryFilterService;
use Artwork\Modules\Inventory\Models\InventoryArticleFilterPreset;
use Artwork\Modules\Inventory\Services\InventoryArticleFilterPresetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The inventory filter of the web: its choices, and each user's saved filters (their own only). */
class AppInventoryFilterController extends Controller
{
    public function __construct(
        private readonly AppInventoryFilterService $filters,
        private readonly InventoryArticleFilterPresetService $presets,
    ) {
    }

    public function options(AppInventoryFilterOptionsRequest $request): JsonResponse
    {
        return response()->json($this->filters->options($request->category(), $request->subCategory()));
    }

    public function presets(Request $request): JsonResponse
    {
        return response()->json(['presets' => $this->filters->presets($request->user())]);
    }

    public function storePreset(AppStoreInventoryFilterPresetRequest $request): JsonResponse
    {
        $preset = $this->presets->create($request->user()->id, $request->preset());

        return response()->json(['preset' => $this->filters->preset($preset)], 201);
    }

    public function updatePreset(
        AppUpdateInventoryFilterPresetRequest $request,
        InventoryArticleFilterPreset $preset,
    ): JsonResponse {
        abort_unless($preset->user_id === $request->user()->id, 404);
        $this->presets->update($preset, $request->changes());

        return response()->json(['preset' => $this->filters->preset($preset->refresh())]);
    }

    public function destroyPreset(Request $request, InventoryArticleFilterPreset $preset): Response
    {
        abort_unless($preset->user_id === $request->user()->id, 404);
        $this->presets->delete($preset);

        return response()->noContent();
    }
}
