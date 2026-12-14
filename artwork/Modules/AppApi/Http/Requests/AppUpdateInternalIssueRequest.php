<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\InternalIssue\Http\Requests\UpdateInternalIssueRequest;
use Artwork\Modules\InternalIssue\Models\InternalIssue;

/**
 * The web's internal issue update (rules, MaterialIssuePolicy::update); the issue stays in its project.
 * Like the web form, the body is the whole issue: responsible users left out are removed.
 */
class AppUpdateInternalIssueRequest extends UpdateInternalIssueRequest
{
    protected function prepareForValidation(): void
    {
        $issue = $this->route('internalIssue');
        if ($issue instanceof InternalIssue) {
            $this->merge(['id' => $issue->id, 'project_id' => $issue->project_id]);
        }
    }
}
