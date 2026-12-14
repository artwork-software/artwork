<?php

namespace Artwork\Modules\Project\Policies;

use Artwork\Modules\Project\Models\BudgetDeadlineExportTemplate;
use Artwork\Modules\User\Models\User;

/**
 * Vorlagen des Budget-Exports nach Stichtag sehen alle mit Zugriff auf den Export (Routen-Middleware).
 * Ändern und löschen darf nur, wer die Vorlage angelegt hat; Admins über Gate::before.
 */
class BudgetDeadlineExportTemplatePolicy
{
    public function update(User $user, BudgetDeadlineExportTemplate $template): bool
    {
        return $template->created_by !== null && $template->created_by === $user->id;
    }

    public function delete(User $user, BudgetDeadlineExportTemplate $template): bool
    {
        return $this->update($user, $template);
    }
}
