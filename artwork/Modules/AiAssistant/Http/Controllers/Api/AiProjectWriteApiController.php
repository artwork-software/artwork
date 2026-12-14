<?php

namespace Artwork\Modules\AiAssistant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Artwork\Modules\AiAssistant\DTOs\AiWritePreviewData;
use Artwork\Modules\AiAssistant\DTOs\AiWriteResultData;
use Artwork\Modules\AiAssistant\Http\Requests\StoreAiProjectRequest;
use Artwork\Modules\AiAssistant\Services\AiProjectCreateService;
use Artwork\Modules\AiAssistant\Support\AiWriteIntent;
use Artwork\Modules\User\Models\User;

/**
 * Projekt anlegen fuer den KI-Assistenten (ai-project-create, Konzept W1): Vorschau mit `dry_run=true`,
 * Ausfuehrung nur mit bestaetigter Aktion.
 */
class AiProjectWriteApiController extends Controller
{
    public function __construct(private readonly AiProjectCreateService $projects)
    {
    }

    public function store(StoreAiProjectRequest $request): AiWritePreviewData|AiWriteResultData
    {
        /** @var User $user */
        $user = $request->user();

        return $this->projects->create(
            $user,
            $request->name(),
            $request->stateId(),
            $request->budgetDeadline(),
            $request->managerIds(),
            AiWriteIntent::fromRequest($request),
        );
    }
}
