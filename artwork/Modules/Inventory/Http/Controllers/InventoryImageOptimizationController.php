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

    public function preview(): JsonResponse
    {
        return response()->json(['samples' => $this->optimizationService->samples()]);
    }

    public function start(): JsonResponse
    {
        if (!$this->optimizationService->start()) {
            return response()->json(
                ['message' => __('The article images are already being reduced.')]
                    + $this->optimizationService->status(),
                409
            );
        }

        return response()->json($this->optimizationService->status());
    }

    public function cancel(): JsonResponse
    {
        $this->optimizationService->cancel();

        return response()->json($this->optimizationService->status());
    }
}
