<?php

namespace Artwork\Modules\Manufacturer\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Manufacturer\Http\Requests\StoreManufacturerRequest;
use Artwork\Modules\Manufacturer\Http\Requests\UpdateManufacturerRequest;
use Artwork\Modules\Manufacturer\Models\Manufacturer;
use Artwork\Modules\Manufacturer\Services\ManufacturerService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ManufacturerController extends Controller
{
    public function __construct(protected ManufacturerService $service)
    {
    }

    public function index(Request $request)
    {
        $search = $request->get('search');
        $perPage = min(max((int) $request->get('entitiesPerPage', 10), 1), 500);

        $manufacturers = $this->service->getAll($search, $perPage);

        return Inertia::render('Manufacturer/Index', [
            'manufacturers' => $manufacturers,
        ]);
    }

    public function store(StoreManufacturerRequest $request): void
    {
        $this->service->store($request->validated());
    }

    public function update(UpdateManufacturerRequest $request, Manufacturer $manufacturer): void
    {
        $this->service->update($manufacturer, $request->validated());
    }

    public function destroy(Manufacturer $manufacturer): void
    {
        $this->service->delete($manufacturer);
    }
}
