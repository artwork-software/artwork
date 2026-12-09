<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\InternalIssue\Http\Requests\StoreInternalIssueRequest;
use Artwork\Modules\Project\Models\Project;

/** The web's new internal issue (rules, MaterialIssuePolicy::create), always for the project of the route. */
class AppStoreInternalIssueRequest extends StoreInternalIssueRequest
{
    protected function prepareForValidation(): void
    {
        $project = $this->route('project');
        if ($project instanceof Project) {
            $this->merge(['project_id' => $project->id]);
        }
    }
}
