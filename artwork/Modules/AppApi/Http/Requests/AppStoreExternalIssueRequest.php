<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\ExternalIssue\Http\Requests\StoreExternalIssueRequest;
use Artwork\Modules\Project\Models\Project;

/** The web's new external issue (rules, MaterialIssuePolicy::create), always for the project of the route. */
class AppStoreExternalIssueRequest extends StoreExternalIssueRequest
{
    use WithoutRentalDeskRules;

    /**
     * Läuft vor authorize(): die App legt nie einen Verleih an, deshalb darf die Rechteprüfung auch nicht
     * den Verleih-Zweig (Recht "Verleih" ohne Projektrecht) nehmen.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['is_rental' => false]);

        $project = $this->route('project');
        if ($project instanceof Project) {
            $this->merge(['project_id' => $project->id]);
        }
    }
}
