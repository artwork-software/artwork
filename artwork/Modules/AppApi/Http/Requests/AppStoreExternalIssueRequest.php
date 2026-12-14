<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\ExternalIssue\Http\Requests\StoreExternalIssueRequest;
use Artwork\Modules\Project\Models\Project;

/** The web's new external issue (rules, MaterialIssuePolicy::create), always for the project of the route. */
class AppStoreExternalIssueRequest extends StoreExternalIssueRequest
{
    use WithoutRentalDeskRules;

    protected function prepareForValidation(): void
    {
        $project = $this->route('project');
        if ($project instanceof Project) {
            $this->merge(['project_id' => $project->id]);
        }
    }
}
