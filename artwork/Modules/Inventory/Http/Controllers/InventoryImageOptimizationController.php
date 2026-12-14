<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Services\InventoryImageOptimizationService;
use Illuminate\Http\JsonResponse;

class InventoryImageOptimizationController extends Controller
{
    public function __construct(private readonly InventoryImageOptimizationService $optimizationService)
    {
    }

    public function status(): JsonResponse
    {
        return response()->json($this->optimizationService->status());
    }
}
