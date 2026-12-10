<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Services\AppNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AppNotificationController extends Controller
{
    public function __construct(private readonly AppNotificationService $notificationService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->notificationService->unread($request->user()));
    }

    public function archive(Request $request, string $notification): Response
    {
        abort_unless(
            $this->notificationService->archive($request->user(), $notification),
            404,
            'No notification that can be archived here.',
        );

        return response()->noContent();
    }
}
