<?php

namespace App\Http\Controllers;

use Artwork\Modules\Budget\Http\Requests\StoreSageAssignedDataCommentRequest;
use Artwork\Modules\Budget\Models\SageAssignedDataComment;
use Artwork\Modules\Budget\Services\SageAssignedDataCommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;

class SageAssignedDataCommentController extends Controller
{
    public function __construct(private readonly SageAssignedDataCommentService $sageAssignedDataCommentService)
    {
        $this->authorizeResource(SageAssignedDataComment::class, 'sageAssignedDataComment');
    }

    /**
     * Das Budget lädt seine Daten per axios nach, nicht über die Seiten-Props. Das Buchungsfenster fragt
     * deshalb JSON an und bekommt den neuen Kommentar samt Verfasser:in direkt zurück.
     */
    public function store(StoreSageAssignedDataCommentRequest $request): RedirectResponse|JsonResponse
    {
        $comment = $this->sageAssignedDataCommentService->createFromRequest($request);

        if ($request->expectsJson()) {
            return response()->json(['comment' => $comment->load('user')]);
        }

        return Redirect::back()->with('recentlyCreatedSageAssignedDataCommentId', $comment->getAttribute('id'));
    }

    public function destroy(SageAssignedDataComment $sageAssignedDataComment): void
    {
        $this->sageAssignedDataCommentService->delete($sageAssignedDataComment);
    }
}
