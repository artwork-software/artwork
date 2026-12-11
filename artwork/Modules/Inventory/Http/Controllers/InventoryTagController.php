<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Http\Requests\StoreInventoryTagRequest;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryTagRequest;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Inventory\Models\InventoryTagGroup;
use Artwork\Modules\Inventory\Services\InventoryTagManagementService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InventoryTagController extends Controller
{
    public function __construct(
        private readonly InventoryTagManagementService $tagService,
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): void
    {
        //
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
    public function store(StoreInventoryTagRequest $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validated();

        $tag = $this->tagService->createTag(
            $data,
            $data['user_ids'] ?? [],
            $data['department_ids'] ?? []
        );

        return back()->with('success', __('Tag created'));
    }

    /**
     * Display the specified resource.
     */
    public function show(InventoryTag $inventoryTag): void
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(InventoryTag $inventoryTag): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        UpdateInventoryTagRequest $request,
        InventoryTag $inventoryTag
    ): \Illuminate\Http\RedirectResponse {
        $data = $request->validated();

        $tag = $this->tagService->updateTag(
            $inventoryTag,
            $data,
            $data['user_ids'] ?? [],
            $data['department_ids'] ?? []
        );

        return back()->with('success', __('Tag updated'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(InventoryTag $inventoryTag): void
    {
        $inventoryTag->delete();

        session()->flash('success', __('Tag deleted'));
    }

    /**
     * Ziehen in der Tag-Verwaltung: Gruppe des Tags (null = ohne Gruppe) und Reihenfolge des Ziels.
     */
    public function move(Request $request): void
    {
        $data = $request->validate([
            'tag_id' => ['required', 'integer', 'exists:inventory_tags,id'],
            'inventory_tag_group_id' => ['nullable', 'integer', 'exists:inventory_tag_groups,id'],
            'ordered_ids' => ['required', 'array', 'min:1'],
            'ordered_ids.*' => ['integer', 'distinct', 'exists:inventory_tags,id'],
        ]);

        if (!in_array((int) $data['tag_id'], array_map('intval', $data['ordered_ids']), true)) {
            throw ValidationException::withMessages([
                'ordered_ids' => __('The order could not be saved.'),
            ]);
        }

        $groupId = $data['inventory_tag_group_id'] ?? null;

        $this->tagService->moveTag(
            InventoryTag::query()->findOrFail($data['tag_id']),
            $groupId === null ? null : (int) $groupId,
            array_map('intval', $data['ordered_ids'])
        );
    }

    public function reorderTags(InventoryTagGroup $group, Request $request): void
    {
        $data = $request->validate([
            'ordered_ids'   => ['required', 'array'],
            'ordered_ids.*' => ['integer', 'exists:inventory_tags,id'],
        ]);

        $this->tagService->reorderTags($group, $data['ordered_ids']);
    }
}
