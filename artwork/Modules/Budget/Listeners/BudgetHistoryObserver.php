<?php

namespace Artwork\Modules\Budget\Listeners;

use Artwork\Modules\Budget\Services\BudgetHistoryRecorder;
use Illuminate\Database\Eloquent\Model;

/**
 * Reicht Änderungen an Budget-Modellen an den Verlauf weiter (siehe BudgetHistoryRecorder).
 */
class BudgetHistoryObserver
{
    public function __construct(private readonly BudgetHistoryRecorder $recorder)
    {
    }

    public function created(Model $model): void
    {
        $this->recorder->record($model, 'created');
    }

    public function updated(Model $model): void
    {
        $this->recorder->record($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        $this->recorder->record($model, 'deleted');
    }

    public function restored(Model $model): void
    {
        $this->recorder->record($model, 'restored');
    }
}
