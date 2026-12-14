<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppDateRangeRequest;
use Artwork\Modules\AppApi\Services\AppShiftListService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Shift\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AppShiftListController extends Controller
{
    public function __construct(
        private readonly AppShiftListService $shiftListService,
    ) {
    }

    public function show(AppDateRangeRequest $request): JsonResponse
    {
        // Same gate as the web Dienstplan-Listenansicht (routes/web.php shifts/list-view).
        $this->authorize(PermissionEnum::VIEW_SHIFT_PLAN->value);

        $startDate = $request->startDate();
        $endDate = $request->endDate();

        return response()->json([
            'start' => $startDate->format('Y-m-d'),
            'end' => $endDate->format('Y-m-d'),
            'days' => $this->shiftListService->getDays($request->user(), $startDate, $endDate),
        ]);
    }

    public function showShift(Request $request, Shift $shift): JsonResponse
    {
        $this->authorize(PermissionEnum::VIEW_SHIFT_PLAN->value);

        return response()->json($this->shiftListService->shiftDetail($request->user(), $shift));
    }
}
