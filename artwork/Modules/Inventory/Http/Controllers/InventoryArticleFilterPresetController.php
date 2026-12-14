<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Models\InventoryArticleFilterPreset;
use Artwork\Modules\Inventory\Services\InventoryArticleFilterPresetService;
use Illuminate\Http\Request;

class InventoryArticleFilterPresetController extends Controller
{
    public function store(Request $request, InventoryArticleFilterPresetService $presets)
    {
        $data = $request->validate([
            'name' => ['required','string','max:80'],
            'inventory_category_id' => ['nullable','integer','exists:inventory_categories,id'],
            'inventory_sub_category_id' => ['nullable','integer','exists:inventory_sub_categories,id'],
            'filters' => ['nullable','array'],
            'tag_ids' => ['nullable','array'],
            'is_default' => ['nullable','boolean'],
        ]);

        $presets->create((int) auth()->id(), [...$data, 'is_default' => $request->boolean('is_default')]);

        return response()->json(['ok' => true]);
    }

    public function update(
        Request $request,
        InventoryArticleFilterPreset $preset,
        InventoryArticleFilterPresetService $presets,
    ) {
        abort_unless($preset->user_id === auth()->id(), 403);

        $data = $request->validate([
            'name' => ['sometimes','string','max:80'],
            'filters' => ['sometimes','array'],
            'tag_ids' => ['sometimes','array'],
            'is_default' => ['sometimes','boolean'],
        ]);

        $presets->update(
            $preset,
            $request->has('is_default') ? [...$data, 'is_default' => $request->boolean('is_default')] : $data,
        );

        return response()->json(['ok' => true]);
    }

    public function destroy(InventoryArticleFilterPreset $preset, InventoryArticleFilterPresetService $presets)
    {
        abort_unless($preset->user_id === auth()->id(), 403);
        $presets->delete($preset);

        return response()->json(['ok' => true]);
    }
}
