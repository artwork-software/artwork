<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectComponentCrmContact;
use Artwork\Modules\Project\Models\ProjectComponentValue;
use Artwork\Modules\User\Models\User;

/**
 * „Projekt duplizieren mit Komponenteninhalten“: kopiert die Werte der selbst gebauten Komponenten (Textfeld,
 * Textbereich, Checkbox, Auswahl, Links) und die Einträge der CRM-Kontaktlisten von einem Projekt in die Kopie.
 * Welche Typen kopiert werden, legt {@see ProjectTabComponentEnum::contentCopyableValues()} fest; Spezialkomponenten
 * und Dateiuploads bleiben draußen.
 */
class ProjectComponentContentCopyService
{
    /**
     * @return array{values: int, crm_contacts: int} Anzahl kopierter Werte und Kontaktlisten-Einträge
     */
    public function copy(Project $source, Project $target, User $actor): array
    {
        $copyableComponentIds = Component::query()
            ->where('special', false)
            ->whereIn('type', ProjectTabComponentEnum::contentCopyableValues())
            ->pluck('id');

        if ($copyableComponentIds->isEmpty()) {
            return ['values' => 0, 'crm_contacts' => 0];
        }

        $copiedValues = 0;
        ProjectComponentValue::query()
            ->where('project_id', $source->id)
            ->whereIn('component_id', $copyableComponentIds)
            ->orderBy('id')
            ->each(function (ProjectComponentValue $value) use ($target, &$copiedValues): void {
                ProjectComponentValue::query()->updateOrCreate(
                    ['project_id' => $target->id, 'component_id' => $value->component_id],
                    ['data' => $value->data],
                );
                $copiedValues++;
            });

        // Nur geprüfte Einträge: von Externen angelegte, noch nicht bestätigte Kontakte gehören nicht in die Kopie.
        // create() je Eintrag, damit die Sonderrolle „Künstler*in“ die Projektkünstler*innen der Kopie aktualisiert.
        $copiedCrmContacts = 0;
        ProjectComponentCrmContact::query()
            ->where('project_id', $source->id)
            ->whereIn('component_id', $copyableComponentIds)
            ->whereNotNull('reviewed_at')
            ->orderBy('id')
            ->each(function (ProjectComponentCrmContact $entry) use ($target, $actor, &$copiedCrmContacts): void {
                ProjectComponentCrmContact::query()->create([
                    'project_id' => $target->id,
                    'component_id' => $entry->component_id,
                    'crm_contact_id' => $entry->crm_contact_id,
                    'roles' => $entry->roles,
                    'is_artist' => (bool) $entry->is_artist,
                    'created_by_user_id' => $actor->id,
                    'reviewed_at' => now(),
                    'reviewed_by_user_id' => $actor->id,
                ]);
                $copiedCrmContacts++;
            });

        return ['values' => $copiedValues, 'crm_contacts' => $copiedCrmContacts];
    }
}
