<?php

namespace App\Providers;

use Artwork\Core\Excel\ExportStamp;
use App\Http\Middleware\UpdateUserStatus;
use App\Listeners\RememberStaffDevice;
use App\Listeners\RememberTrustedLoginSource;
use App\Listeners\SkipNotificationsForDeactivatedUsers;
use App\Listeners\UpdateUserOnLogout;
use Artwork\Modules\Budget\Events\BudgetUpdated;
use Artwork\Modules\Budget\Listeners\BudgetModelObserver;
use Artwork\Modules\Budget\Listeners\InvalidateBudgetCache;
use Artwork\Modules\Budget\Listeners\BudgetHistoryObserver;
use Artwork\Modules\Budget\Listeners\StaticLookupObserver;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\CollectingSociety\Models\CollectingSociety;
use Artwork\Modules\CompanyType\Models\CompanyType;
use Artwork\Modules\Contract\Models\ContractType;
use Artwork\Modules\Currency\Models\Currency;
use Artwork\Modules\MoneySource\Models\MoneySource;
use Artwork\Modules\Workflow\Events\WorkflowTriggered;
use Artwork\Modules\Workflow\Listeners\AutoStartWorkflowListener;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Notifications\Events\NotificationSending;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        Login::class => [
            RememberTrustedLoginSource::class,
            RememberStaffDevice::class,
        ],
        Logout::class => [
            UpdateUserOnLogout::class,
        ],
        WorkflowTriggered::class => [
            AutoStartWorkflowListener::class,
        ],
        BudgetUpdated::class => [
            InvalidateBudgetCache::class,
        ],
        NotificationSending::class => [
            SkipNotificationsForDeactivatedUsers::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function register(): void
    {
        parent::register();

        // je Request ein Sammelhinweis (siehe RoomRequestInboxNotifier)
        $this->app->scoped(\Artwork\Modules\Event\Services\RoomRequestInboxNotifier::class);
        // je Request eine gebündelte Meldung über neue Regelverstöße (siehe ShiftRuleViolationNotifier)
        $this->app->scoped(\Artwork\Modules\Shift\Services\ShiftRuleViolationNotifier::class);
        // je Request gesammelte Verlaufseinträge des Budgets (siehe BudgetHistoryRecorder)
        $this->app->scoped(\Artwork\Modules\Budget\Services\BudgetHistoryRecorder::class);
    }

    public function boot(): void
    {
        ExportStamp::register();

        $budgetObserver = BudgetModelObserver::class;
        ColumnCell::observe($budgetObserver);
        SubPositionRow::observe($budgetObserver);
        SubPosition::observe($budgetObserver);
        MainPosition::observe($budgetObserver);
        Column::observe($budgetObserver);
        Table::observe($budgetObserver);
        SageAssignedData::observe($budgetObserver);
        SageNotAssignedData::observe($budgetObserver);

        // Budgetänderungen im Projektverlauf: je Anfrage gesammelt, am Ende geschrieben
        foreach (
            [
                ColumnCell::class,
                SubPositionRow::class,
                SubPosition::class,
                MainPosition::class,
                Column::class,
                Table::class,
                SageAssignedData::class,
                SageNotAssignedData::class,
                \Artwork\Modules\Budget\Models\CellCalculation::class,
                \Artwork\Modules\Budget\Models\CellComment::class,
                \Artwork\Modules\Budget\Models\RowComment::class,
                \Artwork\Modules\Budget\Models\SageAssignedDataComment::class,
            ] as $budgetModel
        ) {
            $budgetModel::observe(BudgetHistoryObserver::class);
        }
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Foundation\Http\Events\RequestHandled::class,
            static fn () => app(\Artwork\Modules\Budget\Services\BudgetHistoryRecorder::class)->flush()
        );

        $staticObserver = StaticLookupObserver::class;
        ContractType::observe($staticObserver);
        CompanyType::observe($staticObserver);
        Currency::observe($staticObserver);
        CollectingSociety::observe($staticObserver);
        MoneySource::observe($staticObserver);

        // Projektzeitraum-Änderungen (Termin-Anlage/-Verschiebung/-Löschung/-Restore)
        // halten die Projektzuordnungen im Dienstplan synchron
        \Artwork\Modules\Event\Models\Event::observe(
            \Artwork\Modules\Project\Observers\ProjectDayAssignmentEventObserver::class
        );

        // Stichtag des Projekts folgt dem frühesten Termin eines Stichtag-Termintyps
        \Artwork\Modules\Event\Models\Event::observe(
            \Artwork\Modules\Project\Observers\ProjectBudgetDeadlineEventObserver::class
        );

        // Seite "Eingehende Anfragen": Raumbelegungsanfragen live halten
        \Artwork\Modules\Event\Models\Event::observe(
            \Artwork\Modules\Event\Observers\RoomRequestInboxObserver::class
        );

        // In Jobs und Befehlen gibt es kein Request-Ende: ein zurückgehaltener Hinweis geht hier raus
        $this->app['events']->listen(
            [
                \Illuminate\Queue\Events\JobProcessed::class,
                \Illuminate\Queue\Events\JobFailed::class,
                \Illuminate\Console\Events\CommandFinished::class,
            ],
            static function (object $event): void {
                if (app()->resolved(\Artwork\Modules\Event\Services\RoomRequestInboxNotifier::class)) {
                    app(\Artwork\Modules\Event\Services\RoomRequestInboxNotifier::class)->flush();
                }
                // Sofort ausgeführte Jobs (Verbindung "sync") laufen mitten im Request oder im äußeren Job.
                // Ihr Ende darf die Bündelung nicht vorzeitig abschließen; gesendet wird am Ende des Ganzen.
                $isNestedSyncJob = ($event->connectionName ?? null) === 'sync';
                if (
                    !$isNestedSyncJob
                    && app()->resolved(\Artwork\Modules\Shift\Services\ShiftRuleViolationNotifier::class)
                ) {
                    app(\Artwork\Modules\Shift\Services\ShiftRuleViolationNotifier::class)->flush();
                }
            }
        );

        // Neue Regelverstöße an die hinterlegten Personen melden, gebündelt nach der Antwort
        \Artwork\Modules\Shift\Models\ShiftRuleViolation::created(
            static function (\Artwork\Modules\Shift\Models\ShiftRuleViolation $violation): void {
                app(\Artwork\Modules\Shift\Services\ShiftRuleViolationNotifier::class)->record($violation);
            }
        );

        // Papierkorb: wer hat gelöscht
        app(\Artwork\Modules\Trash\Services\TrashRecorder::class)->register($this->app['events']);
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     *
     * @return bool
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
