<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\ExternalIssue\Http\Requests\UpdateExternalIssueRequest;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;

/** The web's external issue update (rules, MaterialIssuePolicy::update); the issue stays in its project. */
class AppUpdateExternalIssueRequest extends UpdateExternalIssueRequest
{
    use WithoutRentalDeskRules;

    protected function prepareForValidation(): void
    {
        $issue = $this->route('externalIssue');
        if ($issue instanceof ExternalIssue) {
            $this->merge(['project_id' => $issue->project_id]);
        }
    }
}
