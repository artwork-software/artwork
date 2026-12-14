<?php

namespace Artwork\Modules\MaterialSet\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Services\InventoryUserFilterService;
use Artwork\Modules\Inventory\Services\InventoryUserFilterShareService;
use Artwork\Modules\MaterialSet\Models\MaterialSet;
use Artwork\Modules\MaterialSet\Http\Requests\StoreMaterialSetRequest;
use Artwork\Modules\MaterialSet\Http\Requests\UpdateMaterialSetRequest;
use Artwork\Modules\MaterialSet\Services\MaterialSetService;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\AuthManager;
use Inertia\Inertia;

class MaterialSetController extends Controller
{
    public function __construct(
        protected MaterialSetService $service,
        protected InventoryUserFilterService $filterService,
        protected InventoryUserFilterShareService $filterShareService,
        protected AuthManager $auth
    ) {
    }

    public function index(): \Inertia\Response
    {
        $materialSets = MaterialSet::with(
            'items.article',
            'items.article.category',
            'items.article.subCategory'
        )
            ->withCount('items')
            ->withSum('items as items_quantity', 'quantity')
            ->orderBy('name')
            ->get();

        /** @var User $user */
        $user = $this->auth->user();
        $this->filterShareService->getFilterDataForUser($user);

        return Inertia::render('MaterialSet/Index', [
            'materialSets' => $materialSets
        ]);
    }

    public function store(StoreMaterialSetRequest $request): void
    {
        $this->service->store($request);

        session()->flash('success', __('Material set created'));
    }

    public function update(UpdateMaterialSetRequest $request, MaterialSet $set): void
    {
        $this->service->update($set, $request);

        session()->flash('success', __('Material set saved'));
    }

    public function destroy(MaterialSet $set): void
    {
        $this->service->delete($set);

        session()->flash('success', __('Material set deleted'));
    }
}
