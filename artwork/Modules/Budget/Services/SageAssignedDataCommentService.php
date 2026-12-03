<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Http\Requests\StoreSageAssignedDataCommentRequest;
use Artwork\Modules\Budget\Models\SageAssignedDataComment;
use Artwork\Modules\Budget\Repositories\SageAssignedDataCommentRepository;

readonly class SageAssignedDataCommentService
{
    public function __construct(private SageAssignedDataCommentRepository $sageAssignedDataCommentRepository)
    {
    }

    public function getById(int $id): SageAssignedDataComment|null
    {
        return $this->sageAssignedDataCommentRepository->getById($id);
    }

    /**
     * Autor ist immer die angemeldete Person. Die Buchung kommt aus den validierten Daten, also aus
     * derselben Quelle (Body vor Query), die auch die Budget-Middleware prüft.
     */
    public function createFromRequest(StoreSageAssignedDataCommentRequest $request): SageAssignedDataComment
    {
        $validated = $request->validated();

        $sageAssignedDataComment = new SageAssignedDataComment(
            [
                'user_id' => $request->user()->id,
                'sage_assigned_data_id' => $validated['sageAssignedDataId'],
                'comment' => $validated['comment']
            ]
        );

        $this->sageAssignedDataCommentRepository->save($sageAssignedDataComment);

        return $sageAssignedDataComment;
    }

    public function delete(SageAssignedDataComment $sageAssignedDataComment): void
    {
        $this->sageAssignedDataCommentRepository->delete($sageAssignedDataComment);
    }

    public function forceDeleteAll(): void
    {
        $this->sageAssignedDataCommentRepository->forceDeleteAll();
    }

    // restore method
    public function restore(SageAssignedDataComment $sageAssignedDataComment): void
    {
        $this->sageAssignedDataCommentRepository->restore($sageAssignedDataComment);
    }
}
