<?php

namespace Artwork\Modules\Project\Observers;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Project\Services\ProjectBudgetDeadlineService;

/**
 * Hält den Stichtag eines Projekts am frühesten Termin eines Stichtag-Termintyps: Anlegen,
 * Verschieben, Umhängen, Typwechsel, Löschen und Wiederherstellen eines Termins ziehen ihn nach.
 * Zentral als Observer, weil Termine über viele Wege entstehen und sich ändern.
 */
class ProjectBudgetDeadlineEventObserver
{
    public function __construct(private readonly ProjectBudgetDeadlineService $budgetDeadlineService)
    {
    }

    public function created(Event $event): void
    {
        $this->budgetDeadlineService->syncProject($event->project_id);
    }

    public function updated(Event $event): void
    {
        if (!$event->wasChanged(['start_time', 'project_id', 'event_type_id', 'is_planning'])) {
            return;
        }

        $this->budgetDeadlineService->syncProject($event->project_id);

        if ($event->wasChanged('project_id')) {
            $this->budgetDeadlineService->syncProject($event->getOriginal('project_id'));
        }
    }

    public function deleted(Event $event): void
    {
        $this->budgetDeadlineService->syncProject($event->project_id);
    }

    public function restored(Event $event): void
    {
        $this->budgetDeadlineService->syncProject($event->project_id);
    }
}
