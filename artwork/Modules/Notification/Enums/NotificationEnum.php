<?php

namespace Artwork\Modules\Notification\Enums;

use Artwork\Modules\Budget\Notifications\BudgetVerified;
use Artwork\Modules\Department\Notifications\TeamNotification;
use Artwork\Modules\Event\Notifications\ConflictNotification;
use Artwork\Modules\Event\Notifications\EventNotification;
use Artwork\Modules\ExternalAccess\Notifications\ExternalAccessExpiringNotification;
use Artwork\Modules\ExternalAccess\Notifications\ExternalCrmSubmissionNotification;
use Artwork\Modules\ExternalAccess\Notifications\ExternalTabComponentUpdatedNotification;
use Artwork\Modules\Inventory\Notifications\InventoryArticleNotification;
use Artwork\Modules\MoneySource\Notifications\MoneySourceNotification;
use Artwork\Modules\Project\Notifications\ProjectNotification;
use Artwork\Modules\Room\Notifications\RoomNotification;
use Artwork\Modules\Room\Notifications\RoomRequestNotification;
use Artwork\Modules\Shift\Notifications\ShiftNotification;
use Artwork\Modules\Task\Notifications\DeadlineNotification;
use Artwork\Modules\Task\Notifications\TaskNotification;

enum NotificationEnum: string
{
    case NOTIFICATION_ROOM_REQUEST = 'ROOM_REQUEST';

    case NOTIFICATION_CONFLICT = 'NOTIFICATION_CONFLICT';

    case NOTIFICATION_EVENT_CHANGED = 'NOTIFICATION_EVENT_CHANGED';

    case NOTIFICATION_LOUD_ADJOINING_EVENT = 'NOTIFICATION_LOUD_ADJOINING_EVENT';

    case NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED = 'NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED';

    case NOTIFICATION_BUDGET_STATE_CHANGED = 'NOTIFICATION_BUDGET_STATE_CHANGED';

    case NOTIFICATION_BUDGET_MONEY_SOURCE_CHANGED = 'NOTIFICATION_BUDGET_MONEY_SOURCE_CHANGED';

    case NOTIFICATION_MONEY_SOURCE_EXPIRATION = 'NOTIFICATION_MONEY_SOURCE_EXPIRATION';

    case NOTIFICATION_MONEY_SOURCE_BUDGET_THRESHOLD_REACHED = 'NOTIFICATION_MONEY_SOURCE_BUDGET_THRESHOLD_REACHED';

    case NOTIFICATION_CONTRACTS_DOCUMENT_CHANGED = 'NOTIFICATION_CONTRACTS_DOCUMENT_CHANGED';

    case NOTIFICATION_DOCUMENT_REQUEST_CREATED = 'NOTIFICATION_DOCUMENT_REQUEST_CREATED';

    case NOTIFICATION_DOCUMENT_REQUEST_COMPLETED = 'NOTIFICATION_DOCUMENT_REQUEST_COMPLETED';

    case NOTIFICATION_UPSERT_ROOM_REQUEST = 'NOTIFICATION_UPSERT_ROOM_REQUEST';

    case NOTIFICATION_ROOM_CHANGED = 'NOTIFICATION_ROOM_CHANGED';

    case NOTIFICATION_ROOM_ANSWER = 'NOTIFICATION_ROOM_ANSWER';

    case NOTIFICATION_NEW_TASK = 'NOTIFICATION_NEW_TASK';

    case NOTIFICATION_TASK_REMINDER = 'TASK_REMINDER';

    case NOTIFICATION_TASK_CHANGED = 'TASK_CHANGED';

    case NOTIFICATION_PROJECT = 'NOTIFICATION_PROJECT';

    case NOTIFICATION_PUBLIC_RELEVANT = 'NOTIFICATION_PUBLIC_RELEVANT';

    case NOTIFICATION_TEAM = 'NOTIFICATION_TEAM';

    case NOTIFICATION_SHIFT_CHANGED = 'NOTIFICATION_SHIFT_CHANGED';

    //demand
    case NOTIFICATION_SHIFT_OPEN_DEMAND = 'NOTIFICATION_SHIFT_OPEN_DEMAND';

    case NOTIFICATION_SHIFT_OWN_INFRINGEMENT = 'NOTIFICATION_SHIFT_OWN_INFRINGEMENT';

    case NOTIFICATION_SHIFT_INFRINGEMENT = 'NOTIFICATION_SHIFT_INFRINGEMENT';

    case NOTIFICATION_SHIFT_LOCKED = 'NOTIFICATION_SHIFT_LOCKED';

    case NOTIFICATION_SHIFT_AVAILABLE = 'NOTIFICATION_SHIFT_AVAILABLE';

    case NOTIFICATION_SHIFT_CONFLICT = 'NOTICATION_SHIFT_CONFLICT';

    case NOTIFICATION_SHIFT_WORKTIME_REQUEST_APPROVED = 'NOTIFICATION_SHIFT_WORKTIME_REQUEST_APPROVED';
    case NOTIFICATION_SHIFT_WORKTIME_REQUEST_DECLINED = 'NOTIFICATION_SHIFT_WORKTIME_REQUEST_DECLINED';
    case NOTIFICATION_SHIFT_WORKTIME_GET_REQUEST = 'NOTIFICATION_SHIFT_WORKTIME_GET_REQUEST';

    case NOTIFICATION_INVENTORY_ARTICLE_CHANGED = 'NOTIFICATION_INVENTORY_ARTICLE_CHANGED';
    case NOTIFICATION_INVENTORY_OVERBOOKED = 'NOTIFICATION_INVENTORY_OVERBOOKED';

    case NOTIFICATION_REMINDER_ROOM_REQUEST = 'NOTIFICATION_REMINDER_ROOM_REQUEST';

    case NOTIFICATION_EVENT_VERIFICATION_REQUESTS = 'NOTIFICATION_EVENT_VERIFICATION_REQUESTS';

    case NOTIFICATION_NEW_SHIFT_COMMIT_WORKFLOW_REQUEST = 'NOTIFICATION_NEW_SHIFT_COMMIT_WORKFLOW_REQUEST';

    case NOTIFICATION_SHIFT_WORKER_CONFIRMATION = 'NOTIFICATION_SHIFT_WORKER_CONFIRMATION';

    case NOTIFICATION_EXTERNAL_CRM_SUBMITTED = 'NOTIFICATION_EXTERNAL_CRM_SUBMITTED';

    case NOTIFICATION_EXTERNAL_TAB_COMPONENT_UPDATED = 'NOTIFICATION_EXTERNAL_TAB_COMPONENT_UPDATED';

    case NOTIFICATION_EXTERNAL_ACCESS_EXPIRING = 'NOTIFICATION_EXTERNAL_ACCESS_EXPIRING';

    case NOTIFICATION_EXTERNAL_ISSUE_RETURN_DUE = 'NOTIFICATION_EXTERNAL_ISSUE_RETURN_DUE';
    case NOTIFICATION_INVENTORY_SHOP_REQUEST = 'NOTIFICATION_INVENTORY_SHOP_REQUEST';

    public function groupType(): string
    {
        return match ($this) {
            // UPSERT = Antwort auf die EIGENE Anfrage (bestätigt/abgelehnt) → Termine;
            // ROOM_REQUEST = neue Anfrage an Raumadmins → Räume (vorher vertauscht)
            self::NOTIFICATION_UPSERT_ROOM_REQUEST,
            self::NOTIFICATION_CONFLICT,
            self::NOTIFICATION_EVENT_CHANGED,
            self::NOTIFICATION_EVENT_VERIFICATION_REQUESTS,
            self::NOTIFICATION_LOUD_ADJOINING_EVENT => "EVENTS",

            self::NOTIFICATION_BUDGET_STATE_CHANGED,
            self::NOTIFICATION_BUDGET_MONEY_SOURCE_CHANGED,
            self::NOTIFICATION_MONEY_SOURCE_EXPIRATION,
            self::NOTIFICATION_MONEY_SOURCE_BUDGET_THRESHOLD_REACHED,
            self::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED => "BUDGET",

            self::NOTIFICATION_CONTRACTS_DOCUMENT_CHANGED,
            self::NOTIFICATION_DOCUMENT_REQUEST_CREATED,
            self::NOTIFICATION_DOCUMENT_REQUEST_COMPLETED => "DOCUMENTS",

            self::NOTIFICATION_ROOM_REQUEST,
            self::NOTIFICATION_ROOM_ANSWER,
            self::NOTIFICATION_REMINDER_ROOM_REQUEST,
            self::NOTIFICATION_ROOM_CHANGED => "ROOMS",

            self::NOTIFICATION_NEW_TASK,
            self::NOTIFICATION_TASK_REMINDER,
            self::NOTIFICATION_TASK_CHANGED => "TASKS",

            self::NOTIFICATION_PROJECT,
            self::NOTIFICATION_PUBLIC_RELEVANT,
            self::NOTIFICATION_TEAM => "PROJECTS",

            self::NOTIFICATION_SHIFT_CHANGED,
            self::NOTIFICATION_SHIFT_OWN_INFRINGEMENT,
            self::NOTIFICATION_SHIFT_INFRINGEMENT,
            self::NOTIFICATION_SHIFT_LOCKED,
            self::NOTIFICATION_SHIFT_AVAILABLE,
            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_APPROVED,
            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_DECLINED,
            self::NOTIFICATION_SHIFT_WORKTIME_GET_REQUEST,
            self::NOTIFICATION_SHIFT_OPEN_DEMAND,
            self::NOTIFICATION_NEW_SHIFT_COMMIT_WORKFLOW_REQUEST,
            self::NOTIFICATION_SHIFT_WORKER_CONFIRMATION,
            self::NOTIFICATION_SHIFT_CONFLICT => "SHIFTS",
            self::NOTIFICATION_INVENTORY_ARTICLE_CHANGED,
            self::NOTIFICATION_INVENTORY_OVERBOOKED,
            self::NOTIFICATION_EXTERNAL_ISSUE_RETURN_DUE,
            self::NOTIFICATION_INVENTORY_SHOP_REQUEST => "INVENTORY",

            self::NOTIFICATION_EXTERNAL_CRM_SUBMITTED,
            self::NOTIFICATION_EXTERNAL_TAB_COMPONENT_UPDATED,
            self::NOTIFICATION_EXTERNAL_ACCESS_EXPIRING => "EXTERNAL_ACCESS",
        };
    }

    /**
     * Laravel-Notification, die NotificationService::createNotification für diesen Typ verschickt;
     * null = nur Push-Broadcast und Glocken-Indikator.
     *
     * @return class-string<\Artwork\Core\Notifications\BaseNotification>|null
     */
    //phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
    public function notificationClass(): ?string
    {
        return match ($this) {
            self::NOTIFICATION_UPSERT_ROOM_REQUEST,
            self::NOTIFICATION_ROOM_REQUEST,
            self::NOTIFICATION_ROOM_ANSWER => RoomRequestNotification::class,
            self::NOTIFICATION_EVENT_CHANGED,
            self::NOTIFICATION_EVENT_VERIFICATION_REQUESTS => EventNotification::class,
            self::NOTIFICATION_NEW_TASK,
            self::NOTIFICATION_TASK_CHANGED => TaskNotification::class,
            self::NOTIFICATION_PROJECT,
            self::NOTIFICATION_PUBLIC_RELEVANT => ProjectNotification::class,
            self::NOTIFICATION_TEAM => TeamNotification::class,
            self::NOTIFICATION_ROOM_CHANGED => RoomNotification::class,
            self::NOTIFICATION_CONFLICT,
            self::NOTIFICATION_LOUD_ADJOINING_EVENT => ConflictNotification::class,
            self::NOTIFICATION_TASK_REMINDER => DeadlineNotification::class,
            self::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED,
            self::NOTIFICATION_BUDGET_MONEY_SOURCE_CHANGED,
            self::NOTIFICATION_MONEY_SOURCE_EXPIRATION,
            self::NOTIFICATION_MONEY_SOURCE_BUDGET_THRESHOLD_REACHED => MoneySourceNotification::class,
            self::NOTIFICATION_BUDGET_STATE_CHANGED,
            self::NOTIFICATION_CONTRACTS_DOCUMENT_CHANGED,
            self::NOTIFICATION_DOCUMENT_REQUEST_CREATED,
            self::NOTIFICATION_DOCUMENT_REQUEST_COMPLETED => BudgetVerified::class,
            self::NOTIFICATION_SHIFT_LOCKED,
            self::NOTIFICATION_SHIFT_AVAILABLE,
            self::NOTIFICATION_SHIFT_CHANGED,
            self::NOTIFICATION_SHIFT_CONFLICT,
            self::NOTIFICATION_SHIFT_INFRINGEMENT,
            self::NOTIFICATION_SHIFT_OWN_INFRINGEMENT,
            self::NOTIFICATION_SHIFT_OPEN_DEMAND,
            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_APPROVED,
            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_DECLINED,
            self::NOTIFICATION_SHIFT_WORKTIME_GET_REQUEST,
            self::NOTIFICATION_NEW_SHIFT_COMMIT_WORKFLOW_REQUEST,
            self::NOTIFICATION_SHIFT_WORKER_CONFIRMATION => ShiftNotification::class,
            self::NOTIFICATION_INVENTORY_OVERBOOKED,
            self::NOTIFICATION_INVENTORY_ARTICLE_CHANGED,
            self::NOTIFICATION_EXTERNAL_ISSUE_RETURN_DUE,
            self::NOTIFICATION_INVENTORY_SHOP_REQUEST => InventoryArticleNotification::class,
            self::NOTIFICATION_EXTERNAL_CRM_SUBMITTED => ExternalCrmSubmissionNotification::class,
            self::NOTIFICATION_EXTERNAL_TAB_COMPONENT_UPDATED => ExternalTabComponentUpdatedNotification::class,
            self::NOTIFICATION_EXTERNAL_ACCESS_EXPIRING => ExternalAccessExpiringNotification::class,
            self::NOTIFICATION_REMINDER_ROOM_REQUEST => null,
        };
    }

    /**
     * Typen, für die nirgends etwas verschickt wird – ihre Einstellungen wären wirkungslose
     * Schalter. Die Enum-Fälle bleiben, weil Werte in Datenbank/Altbenachrichtigungen stehen.
     */
    public function isConfigurable(): bool
    {
        return !in_array($this, [
            self::NOTIFICATION_BUDGET_MONEY_SOURCE_CHANGED,
            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_APPROVED,
            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_DECLINED,
            self::NOTIFICATION_REMINDER_ROOM_REQUEST,
            self::NOTIFICATION_LOUD_ADJOINING_EVENT,
        ], true);
    }

    /**
     * Häufigkeit der E-Mail für neue Einstellungen; Rückmeldungen Externer gehen sofort raus.
     */
    public function defaultFrequency(): NotificationFrequencyEnum
    {
        return match ($this) {
            self::NOTIFICATION_EXTERNAL_CRM_SUBMITTED,
            self::NOTIFICATION_EXTERNAL_TAB_COMPONENT_UPDATED => NotificationFrequencyEnum::IMMEDIATELY,
            default => NotificationFrequencyEnum::DAILY,
        };
    }

    /**
     * Modul (ModuleSettings-Eigenschaft), ohne das dieser Typ nie anfällt; null = immer.
     */
    public function module(): ?string
    {
        return match ($this) {
            self::NOTIFICATION_MONEY_SOURCE_EXPIRATION,
            self::NOTIFICATION_MONEY_SOURCE_BUDGET_THRESHOLD_REACHED => 'sources_of_funding',
            default => match (NotificationGroupEnum::from($this->groupType())) {
                NotificationGroupEnum::EVENTS, NotificationGroupEnum::ROOMS => 'room_assignment',
                NotificationGroupEnum::BUDGET, NotificationGroupEnum::PROJECTS => 'projects',
                NotificationGroupEnum::DOCUMENTS => 'contracts',
                NotificationGroupEnum::TASKS => 'tasks',
                NotificationGroupEnum::SHIFTS => 'shift_plan',
                NotificationGroupEnum::INVENTORY => 'inventory',
                NotificationGroupEnum::EXTERNAL_ACCESS => null,
            },
        };
    }

    /**
     * Geht an Planende: Personen, die fremde Dienstpläne sehen/planen (UserPolicy::canViewForeignRoster),
     * und Rolleninhaber*innen ohne dieses Recht (Gewerke-Planer*innen, Projektleitungen …) – wer sie
     * außerdem sehen darf, entscheidet NotificationSettingsPresenter am tatsächlichen Empfängerkreis.
     * NOTIFICATION_SHIFT_CONFLICT gehört nicht dazu: Den Konflikthinweis bekommt die eingeplante
     * Person selbst (VacationConflictService, AvailabilityConflictService).
     */
    public function isForShiftPlanners(): bool
    {
        return in_array($this, [
            self::NOTIFICATION_SHIFT_INFRINGEMENT,
            self::NOTIFICATION_SHIFT_WORKER_CONFIRMATION,
            self::NOTIFICATION_SHIFT_OPEN_DEMAND,
            self::NOTIFICATION_NEW_SHIFT_COMMIT_WORKFLOW_REQUEST,
            self::NOTIFICATION_SHIFT_WORKTIME_GET_REQUEST,
        ], true);
    }

    /**
     * @return array<int, self>
     */
    public static function configurableCases(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $case): bool => $case->isConfigurable()));
    }

    /**
     * Systemmeldungen ohne auslösende Person (Scheduler) gehen auch an den eingeloggten User;
     * alle anderen nie an den, der sie selbst ausgelöst hat.
     */
    public function notifiesActingUser(): bool
    {
        return match ($this) {
            self::NOTIFICATION_MONEY_SOURCE_EXPIRATION,
            self::NOTIFICATION_MONEY_SOURCE_BUDGET_THRESHOLD_REACHED,
            self::NOTIFICATION_EXTERNAL_ISSUE_RETURN_DUE,
            self::NOTIFICATION_INVENTORY_SHOP_REQUEST => true,
            default => false,
        };
    }

    //phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
    public function title(): string
    {
        return match ($this) {
            self::NOTIFICATION_ROOM_ANSWER => "Room requests answered",
            self::NOTIFICATION_ROOM_REQUEST => "New/modified room request",
            self::NOTIFICATION_CONFLICT => "Event conflicts",
            self::NOTIFICATION_EVENT_CHANGED => "Event changes",
            self::NOTIFICATION_LOUD_ADJOINING_EVENT => "Side events",

            self::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED => 'Budget and funding source access',
            self::NOTIFICATION_BUDGET_STATE_CHANGED => 'Changes to budget status',
            self::NOTIFICATION_BUDGET_MONEY_SOURCE_CHANGED => 'Changes to budget and funding sources',
            self::NOTIFICATION_MONEY_SOURCE_EXPIRATION => 'Funding source is expiring',
            self::NOTIFICATION_MONEY_SOURCE_BUDGET_THRESHOLD_REACHED => 'Funding source has reached the set threshold',
            self::NOTIFICATION_CONTRACTS_DOCUMENT_CHANGED => 'Changes to documents and contracts',

            self::NOTIFICATION_UPSERT_ROOM_REQUEST => "Room requests confirmed or declined",
            self::NOTIFICATION_ROOM_CHANGED => "Changes to room",
            self::NOTIFICATION_NEW_TASK => "New tasks",
            self::NOTIFICATION_TASK_REMINDER => "Reminders for Tasks",
            self::NOTIFICATION_TASK_CHANGED => "Changes to tasks",

            self::NOTIFICATION_PROJECT => "Changes in projects & project groups",
            self::NOTIFICATION_PUBLIC_RELEVANT => 'Public relations-related changes',
            self::NOTIFICATION_TEAM => "Team membership",

            self::NOTIFICATION_SHIFT_CHANGED => "Changes to my shifts",
            self::NOTIFICATION_SHIFT_OWN_INFRINGEMENT => "Warning regarding legal regulations (your shifts)",
            self::NOTIFICATION_SHIFT_INFRINGEMENT => "Warning regarding legal regulations (shift planning)",
            self::NOTIFICATION_SHIFT_LOCKED => "Shift schedule lock-in",
            self::NOTIFICATION_SHIFT_AVAILABLE => "Availabilities",
            self::NOTIFICATION_SHIFT_OPEN_DEMAND => "Open demands",
            self::NOTIFICATION_SHIFT_CONFLICT => "Availabilities & Conflicts",
            self::NOTIFICATION_REMINDER_ROOM_REQUEST => "Room request reminder",

            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_APPROVED => "Worktime change request approved",
            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_DECLINED => "Worktime change request declined",
            self::NOTIFICATION_SHIFT_WORKTIME_GET_REQUEST => "New worktime change request",

            self::NOTIFICATION_INVENTORY_ARTICLE_CHANGED => 'Inventory article changed',
            self::NOTIFICATION_INVENTORY_OVERBOOKED => 'Inventory article overbooked',
            self::NOTIFICATION_EXTERNAL_ISSUE_RETURN_DUE => 'External material issue return due',
            self::NOTIFICATION_INVENTORY_SHOP_REQUEST => 'New request from the shop',

            self::NOTIFICATION_EVENT_VERIFICATION_REQUESTS => "Event verification requests",
            self::NOTIFICATION_NEW_SHIFT_COMMIT_WORKFLOW_REQUEST => "New shift commit workflow request",
            self::NOTIFICATION_SHIFT_WORKER_CONFIRMATION => "Shift assignments accepted or declined",

            self::NOTIFICATION_DOCUMENT_REQUEST_CREATED => "New document request",
            self::NOTIFICATION_DOCUMENT_REQUEST_COMPLETED => "Document request completed",
            self::NOTIFICATION_EXTERNAL_CRM_SUBMITTED => "External person filled in or updated their data",
            self::NOTIFICATION_EXTERNAL_TAB_COMPONENT_UPDATED => "External person submitted shared tab data",
            self::NOTIFICATION_EXTERNAL_ACCESS_EXPIRING => "External access about to expire",
        };
    }

    //phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
    // @codingStandardsIgnoreStart
    public function description(): string
    {
        return match ($this) {
            self::NOTIFICATION_ROOM_ANSWER => "Find out if your room requests have been answered.",
            self::NOTIFICATION_ROOM_REQUEST => "Find out if there are new or changed room requests.",
            self::NOTIFICATION_CONFLICT => "Be notified as soon as someone schedules an appointment that conflicts with one of your appointments.",
            self::NOTIFICATION_EVENT_CHANGED => "Find out if there have been any changes to your appointments or if an appointment has been cancelled.",
            self::NOTIFICATION_LOUD_ADJOINING_EVENT => "Find out whether loud events or events with an audience have been set in an adjacent room at the same time as one of your events.",
            self::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED => 'Get notified when your access to project budgets or funding sources has changed.',
            self::NOTIFICATION_BUDGET_STATE_CHANGED => 'Get notified when parts of your calculation have been committed, requested for verification or verified.',
            self::NOTIFICATION_BUDGET_MONEY_SOURCE_CHANGED => 'Get notified when there are changes to your projects budget, funding source or copyrights. You will also receive a warning as soon as your funding source has slipped into the red.',
            self::NOTIFICATION_MONEY_SOURCE_EXPIRATION =>
                'You will be notified as soon as the funding source expires.',
            self::NOTIFICATION_MONEY_SOURCE_BUDGET_THRESHOLD_REACHED =>
                'You will be notified as soon as the funding source reaches the defined threshold.',
            self::NOTIFICATION_CONTRACTS_DOCUMENT_CHANGED => 'Find out whether you have received approval for documents or contracts and whether there have been any changes to these documents.',
            self::NOTIFICATION_UPSERT_ROOM_REQUEST => "Find out if your room requests have been confirmed or declined.",
            self::NOTIFICATION_ROOM_CHANGED => "You will be notified as soon as there are changes to your rooms or your room responsibilities.",
            self::NOTIFICATION_NEW_TASK => "Find out if there are new tasks for you or your team.",
            self::NOTIFICATION_TASK_REMINDER => "Be reminded when tasks become urgent or have already exceeded their deadline.",
            self::NOTIFICATION_TASK_CHANGED => "Find out if there are any changes to your tasks.",
            self::NOTIFICATION_PROJECT => "Find out if there are any changes in your projects or groups and what role you have in the project team.",
            self::NOTIFICATION_PUBLIC_RELEVANT => 'Be notified as soon as there are changes to your projects that may affect public relations.',
            self::NOTIFICATION_TEAM => "You will be notified as soon as your team membership changes.",
            self::NOTIFICATION_SHIFT_CHANGED => "Find out whether your shifts have been changed, you have been reassigned or deleted from a shift.",
            self::NOTIFICATION_SHIFT_OWN_INFRINGEMENT => "Find out whether your shift planning collides with legal regulations, e.g. if you have been scheduled for too long at a time or too few breaks.",
            self::NOTIFICATION_SHIFT_INFRINGEMENT => "Find out whether your shift planning for others collides with legal regulations, e.g. if you have scheduled one user for too long at a time or with too few breaks.",
            self::NOTIFICATION_SHIFT_LOCKED => "Find out when a shift schedule has been committed or a commitment has been lifted.",
            self::NOTIFICATION_SHIFT_AVAILABLE => "Find out if someone has made changes to your availability.",
            self::NOTIFICATION_SHIFT_CONFLICT => "Find out if an employee has a new availability or you need to fill someone new.",
            self::NOTIFICATION_SHIFT_OPEN_DEMAND => "Find out if there are any open demands for your shifts.",
            self::NOTIFICATION_REMINDER_ROOM_REQUEST => "Find out if there are any room requests that need to be confirmed or declined.",
            self::NOTIFICATION_INVENTORY_ARTICLE_CHANGED => 'An inventory article or one of its status values has changed.',
            self::NOTIFICATION_INVENTORY_OVERBOOKED => 'The article in your material issue is now overbooked.',
            self::NOTIFICATION_EXTERNAL_ISSUE_RETURN_DUE => 'Get notified when the return date of one of your external material issues is reached.',
            self::NOTIFICATION_INVENTORY_SHOP_REQUEST =>
                'Get notified when someone sends a request from the public shop.',
            self::NOTIFICATION_EVENT_VERIFICATION_REQUESTS => "Find out if there are any event verification requests.",

            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_APPROVED => "Find out if your worktime change request has been approved.",
            self::NOTIFICATION_SHIFT_WORKTIME_REQUEST_DECLINED => "Find out if your worktime change request has been declined.",
            self::NOTIFICATION_SHIFT_WORKTIME_GET_REQUEST => "Find out if you have a new worktime change request.",
            self::NOTIFICATION_NEW_SHIFT_COMMIT_WORKFLOW_REQUEST => "Find out if there is a new shift commit workflow request.",
            self::NOTIFICATION_SHIFT_WORKER_CONFIRMATION => "Find out when a scheduled person accepts or declines a shift you planned.",

            self::NOTIFICATION_DOCUMENT_REQUEST_CREATED => "Find out if someone has created a document request for you.",
            self::NOTIFICATION_DOCUMENT_REQUEST_COMPLETED => "Find out if a document request you created has been completed.",
            self::NOTIFICATION_EXTERNAL_CRM_SUBMITTED => "Get notified when an external person fills in or updates their CRM data.",
            self::NOTIFICATION_EXTERNAL_TAB_COMPONENT_UPDATED => "Get notified when an external person submits their data in a shared project tab.",
            self::NOTIFICATION_EXTERNAL_ACCESS_EXPIRING => "Get notified a few days before an external access you granted expires.",
        };
    }

    // @codingStandardsIgnoreEnd
}
