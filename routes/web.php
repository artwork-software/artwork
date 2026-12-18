<?php

use App\Http\Controllers\AppController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\BiAudienceCategoryController;
use App\Http\Controllers\BiBudgetExportController;
use App\Http\Controllers\BiComponentSettingsController;
use App\Http\Controllers\BiDashboardController;
use App\Http\Controllers\BiExportPresetController;
use App\Http\Controllers\BiEventTypeTagController;
use App\Http\Controllers\BiExportController;
use App\Http\Controllers\BiProjectDataController;
use App\Http\Controllers\BiSnapshotController;
use App\Http\Controllers\BiTimeEffortController;
use App\Http\Controllers\ArtistResidencyContractPartnerController;
use App\Http\Controllers\ArtistResidencyController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\BudgetAccountManagementController;
use App\Http\Controllers\BudgetGeneralController;
use App\Http\Controllers\BudgetManagementAccountController;
use App\Http\Controllers\BudgetManagementCostUnitController;
use App\Http\Controllers\BudgetTemplateController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CellCalculationsController;
use App\Http\Controllers\CellCommentsController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\ChecklistTemplateController;
use App\Http\Controllers\LinkListTemplateController;
use App\Http\Controllers\CollectingSocietyController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CompanyTypeController;
use App\Http\Controllers\ComponentController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractModuleController;
use App\Http\Controllers\ContractStatusController;
use App\Http\Controllers\ContractTypeController;
use App\Http\Controllers\DocumentRequestController;
use App\Http\Controllers\CraftController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\DayRemarkController;
use App\Http\Controllers\DayServiceController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventSeriesController;
use App\Http\Controllers\EventStatusController;
use App\Http\Controllers\EventTypeController;
use App\Http\Controllers\EventVerificationController;
use App\Http\Controllers\ExportPDFController;
use App\Http\Controllers\WorkerShiftPlanPdfExportController;
use App\Http\Controllers\FilterController;
use App\Http\Controllers\FreelancerController;
use App\Http\Controllers\GeneralSettingsController;
use App\Http\Controllers\GenreController;
use App\Http\Controllers\HelperController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\IndividualTimeController;
use App\Http\Controllers\MoneySourceCategoryController;
use App\Http\Controllers\MoneySourceController;
use App\Http\Controllers\MoneySourceFileController;
use App\Http\Controllers\MoneySourceReminderController;
use App\Http\Controllers\MoneySourceTaskController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PermissionPresetController;
use App\Http\Controllers\PresetShiftController;
use App\Http\Controllers\PresetTimelineTimeController;
use App\Http\Controllers\ProjectComponentValueController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectCrmContactController;
use App\Http\Controllers\ProjectComponentCrmContactController;
use Artwork\Modules\ExternalAccess\Http\Controllers\ExternalTabReviewController;
use App\Http\Controllers\ProjectDayAssignmentController;
use App\Http\Controllers\ProjectFileController;
use App\Http\Controllers\ProjectManagementBuilderController;
use App\Http\Controllers\ProjectPrintLayoutController;
use App\Http\Controllers\ProjectRoleController;
use App\Http\Controllers\ProjectStatesController;
use App\Http\Controllers\ProjectTab\ProjectArtistNameController;
use App\Http\Controllers\ProjectTab\ProjectArtistResidenciesController;
use App\Http\Controllers\ProjectTab\ProjectBudgetController;
use App\Http\Controllers\ProjectTab\ProjectBudgetInformationController;
use App\Http\Controllers\ProjectTab\ProjectBulkEditController;
use App\Http\Controllers\ProjectTab\ProjectCalendarController;
use App\Http\Controllers\ProjectTab\ProjectChecklistController;
use App\Http\Controllers\ProjectTab\ProjectCommentController;
use App\Http\Controllers\ProjectTab\ProjectDocumentsController;
use App\Http\Controllers\ProjectTab\ProjectMaterialIssueController;
use App\Http\Controllers\ProjectTab\ProjectShiftContactsController;
use App\Http\Controllers\ProjectTab\ProjectSageInvoiceOverviewController;
use App\Http\Controllers\ProjectTab\ProjectStatusController;
use App\Http\Controllers\ProjectTab\ProjectTeamController;
use App\Http\Controllers\ProjectTabController;
use App\Http\Controllers\ProjectTabSidebarTabController;
use App\Http\Controllers\RoomAttributeController;
use App\Http\Controllers\RoomCategoryController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomFileController;
use App\Http\Controllers\RowCommentController;
use App\Http\Controllers\SageAssignedDataCommentController;
use App\Http\Controllers\SageAssignedDataController;
use App\Http\Controllers\SageNotAssignedDataController;
use App\Http\Controllers\SectorController;
use App\Http\Controllers\ServiceProviderContactsController;
use App\Http\Controllers\ServiceProviderController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ShiftFilterController;
use App\Http\Controllers\ShiftPlanRequestController;
use App\Http\Controllers\ShiftPresetController;
use App\Http\Controllers\ShiftQualificationController;
use App\Http\Controllers\ShiftSettingsController;
use App\Http\Controllers\ShiftTimePresetController;
use App\Http\Controllers\SidebarTabComponentController;
use App\Http\Controllers\SubEventsController;
use App\Http\Controllers\SumCommentController;
use App\Http\Controllers\SumDetailsController;
use App\Http\Controllers\System\FileSettingsController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskTemplateController;
use App\Http\Controllers\TimelinePresetController;
use App\Http\Controllers\ToolSettingsBrandingController;
use App\Http\Controllers\ToolSettingsCommunicationAndLegalController;
use App\Http\Controllers\ToolSettingsFormatsController;
use App\Http\Controllers\ToolSettingsExternalUserManagementController;
use App\Http\Controllers\ToolSettingsInterfacesController;
use Artwork\Modules\AiAssistant\Http\Controllers\AiAssistantSettingsController;
use Artwork\Modules\AiAssistant\Http\Controllers\AiActionBatchController;
use Artwork\Modules\AiAssistant\Http\Controllers\AiActionController;
use Artwork\Modules\AiAssistant\Http\Controllers\AiConversationController;
use Artwork\Modules\AiAssistant\Http\Controllers\AiExportController;
use Artwork\Modules\AiAssistant\Http\Middleware\EnsureAiAssistantIsEnabled;
use Artwork\Modules\AiAssistant\Http\Middleware\EnsureUserHasAiAccess;
use Artwork\Modules\AiAssistant\Http\Controllers\AiSessionController;
use Artwork\Modules\AiAssistant\Http\Controllers\HelpRedirectController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingBillingController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingCalendarController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingConnectionController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingCustomerController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingDiscountController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingDoorController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingPassTypeController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingProductionGroupController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingProjectController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingSectionController;
use Artwork\Modules\Ticketing\Http\Controllers\TicketingTeamController;
use Artwork\Modules\Ticketing\Services\TicketingBillingService;
use Artwork\Modules\ExternalUserManagement\Http\Controllers\ExternalUserGroupMappingController;
use Artwork\Modules\ExternalUserManagement\Http\Controllers\ExternalUserSourceController;
use Artwork\Modules\Mail\Http\Controllers\MailSettingsController;
use App\Http\Controllers\VacationController;
use App\Http\Controllers\WorkerController;
use Artwork\Modules\Accommodation\Http\Controllers\AccommodationController;
use Artwork\Modules\Accommodation\Http\Controllers\AccommodationRoomTypeController;
use Artwork\Modules\ArtistResidency\Http\Controllers\ArtistController;
use Artwork\Modules\Budget\Http\Controllers\TableColumnOrderController;
use Artwork\Modules\Chat\Http\Controllers\ChatController;
use Artwork\Modules\Contacts\Http\Controllers\ContactController;
use Artwork\Modules\Event\Http\Controllers\EventListOrCalendarExportController;
use Artwork\Modules\Event\Http\Controllers\EventPropertyController;
use Artwork\Modules\ExternalIssue\Http\Controllers\ExternalIssueController;
use Artwork\Modules\GlobalNotification\Http\Controller\GlobalNotificationController;
use Artwork\Modules\IndividualTimes\Http\Controllers\IndividualTimeSeriesController;
use Artwork\Modules\Shift\Http\Controllers\ShiftTrashController;
use Artwork\Modules\Trash\Http\Controllers\TrashController;
use Artwork\Modules\IndividualTimes\Http\Controllers\IndividualTimeSubjectsSearchController;
use Artwork\Modules\InternalIssue\Http\Controllers\InternalIssueController;
use Artwork\Modules\Inventory\Http\Controllers\MaterialIssueLogController;
use Artwork\Modules\Inventory\Http\Controllers\InventoryArticleController;
use Artwork\Modules\Inventory\Http\Controllers\InventoryArticlePropertiesController;
use Artwork\Modules\Inventory\Http\Controllers\InventoryArticleStatusController;
use Artwork\Modules\Inventory\Http\Controllers\InventoryCategoryController;
use Artwork\Modules\Inventory\Http\Controllers\InventoryIdentifierController;
use Artwork\Modules\Inventory\Http\Controllers\InventoryImageOptimizationController;
use Artwork\Modules\Inventory\Http\Controllers\InventorySubCategoryController;
use Artwork\Modules\Inventory\Http\Controllers\InventoryTagController;
use Artwork\Modules\Inventory\Http\Controllers\InventoryTagGroupController;
use Artwork\Modules\Inventory\Http\Controllers\InventoryUserFilterController;
use Artwork\Modules\Invitation\Http\Controller\InvitationController;
use Artwork\Modules\Crm\Http\Controllers\CrmContactController;
use Artwork\Modules\Crm\Http\Controllers\CrmContactTypeController;
use Artwork\Modules\Crm\Http\Controllers\CrmController;
use Artwork\Modules\Crm\Http\Controllers\CrmExportController;
use Artwork\Modules\Crm\Http\Controllers\CrmImportController;
use Artwork\Modules\Crm\Http\Controllers\CrmPropertyController;
use Artwork\Modules\Crm\Http\Controllers\CrmPropertyGroupController;
use Artwork\Modules\Crm\Http\Controllers\CrmSettingsController;
use App\Http\Controllers\ExternalAccessManagementController;
use App\Http\Controllers\ExternalSubmissionReviewController;
use App\Http\Controllers\OidcAuthController;
use Artwork\Modules\ExternalAccess\Http\Controllers\ExternalAccessSettingsController;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\ExternalAccess\Http\Controllers\ExternalInvitationController;
use Artwork\Modules\Manufacturer\Http\Controllers\ManufacturerController;
use Artwork\Modules\MaterialSet\Http\Controllers\MaterialSetController;
use Artwork\Modules\ModuleSettings\Http\Controller\ModuleSettingsController;
use Artwork\Modules\Project\Http\Controllers\ProjectContentExportController;
use Artwork\Modules\Project\Http\Controllers\ProjectPlanExportController;
use Artwork\Modules\Project\Http\Controllers\ProjectSimilarNamesController;
use Artwork\Modules\Project\Http\Controllers\BudgetDeadlineExportTemplateController;
use Artwork\Modules\Project\Http\Controllers\ProjectContentExportTemplateController;
use Artwork\Modules\Project\Http\Controllers\ProjectRoleMatrixExportController;
use Artwork\Modules\Project\Http\Middleware\CanEditProject;
use Artwork\Modules\Budget\Http\Middleware\EnsureUserCanAccessProjectBudget;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Http\Middleware\CanViewProject;
use Artwork\Modules\Project\Http\Middleware\EnsureUserCanSeeProjectComponent;
use Artwork\Modules\Project\Http\Middleware\EnsureUserCanWriteProjectComponent;
use Artwork\Modules\Room\Http\Middleware\CanViewRoom;
use Artwork\Modules\Shift\Http\Controllers\ProjectShiftPersonalPlanExportController;
use Artwork\Modules\Shift\Http\Controllers\ShiftCommitWorkflowUserController;
use Artwork\Modules\Shift\Http\Controllers\ShiftGroupController;
use Artwork\Modules\Shift\Http\Controllers\ShiftHistoryController;
use Artwork\Modules\Shift\Http\Controllers\ShiftWorkerConfirmationController;
use Artwork\Modules\System\ApiManagement\Http\Controller\ApiManagementController;
use Artwork\Modules\Timeline\Http\Controllers\EventTimelineController;
use Artwork\Modules\Webhook\Http\Controllers\WebhookEndpointController;
use Artwork\Modules\WorkTime\Http\Controllers\CraftDistributionExportController;
use Artwork\Modules\WorkTime\Http\Controllers\WorkTimeOverviewExportController;
use Artwork\Modules\User\Http\Controllers\UserCalendarFilterController;
use Artwork\Modules\User\Http\Controllers\UserCalenderAboController;
use Artwork\Modules\User\Http\Controllers\UserCommentedBudgetItemsSettingController;
use Artwork\Modules\User\Http\Controllers\UserContractController;
use Artwork\Modules\User\Http\Controllers\UserBrowserSessionController;
use Artwork\Modules\User\Http\Controllers\UserEmailChangeController;
use Artwork\Modules\User\Http\Controllers\UserController;
use Artwork\Modules\User\Http\Controllers\UserFilterController;
use Artwork\Modules\User\Http\Controllers\UserFilterTemplateController;
use Artwork\Modules\User\Http\Controllers\UserShiftCalendarAboController;
use Artwork\Modules\User\Http\Controllers\UserShiftCalendarFilterController;
use Artwork\Modules\Workflow\Http\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', [AppController::class, 'index']);

// POST statt GET: das Passwort darf nicht in Access-Logs/Traces landen. Gedrosselt, weil zxcvbn teuer ist.
Route::post('/password_feedback', [AppController::class, 'getPasswordScore'])->middleware('throttle:60,1');

Route::get('/setup', [AppController::class, 'showSetupPage'])->name('setup');
Route::post('/setup', [AppController::class, 'createAdmin'])
    ->middleware('throttle:10,1')
    ->name('setup.create');

Route::get('/users/invitations/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1');
Route::post('/users/invitations/accept', [InvitationController::class, 'createUser'])
    ->middleware('throttle:10,1')
    ->name('invitation.accept');

Route::get('/reset-password', [UserController::class, 'resetPassword'])->name('reset_user_password');

// Ziel gescannter Inventar-Codes mit Adresse. Ohne Login erreichbar, weil die Handykamera den Link
// direkt öffnet; der Controller entscheidet nach Anmeldung und Recht, wohin es geht.
Route::get('/i/{code}', [InventoryIdentifierController::class, 'open'])
    ->where('code', '[^/]+')
    // eigener Zähler: ohne Präfix teilte er sich den Zähler mit anderen gedrosselten Routen derselben Adresse
    ->middleware('throttle:120,1,identifier-open')
    ->name('inventory.identifiers.open');

// OIDC / SSO Login (guest) - Authorization-Code-Flow gegen einen Identity Provider
Route::middleware(['guest', 'throttle:20,1'])->group(function (): void {
    Route::get('/auth/oidc/{externalUserSource}/redirect', [OidcAuthController::class, 'redirect'])
        ->name('auth.oidc.redirect');
    Route::get('/auth/oidc/{externalUserSource}/callback', [OidcAuthController::class, 'callback'])
        ->name('auth.oidc.callback');
});

// Ohne 'verified'-Middleware: Konten entstehen nur per Einladung, LDAP oder OIDC; das User-Model
// implementiert MustVerifyEmail nicht.
Route::group(['middleware' => ['auth']], function (): void {

    // KI-Session-Token. throttle:ai-session steht nach der Auth-Gruppe, weil das Limit auf die
    // User-ID gekeyed ist — vorher waere der User noch nicht aufgeloest.
    Route::post('/ai/session', [AiSessionController::class, 'store'])
        ->middleware([EnsureUserHasAiAccess::class, 'throttle:ai-session'])
        ->name('ai.session.store');

    // Gespraechsliste und Loeschen fuer die KI-Bar. Die Freischaltung haengt am Service, nicht an
    // einem Gate — Gate::before wuerde Admins sonst auch bei abgeschaltetem Haus durchlassen.
    Route::middleware(EnsureAiAssistantIsEnabled::class)->group(function (): void {
        Route::get('/ai/conversations', [AiConversationController::class, 'index'])
            ->name('ai.conversations.index');
        Route::delete('/ai/conversations/{conversation}', [AiConversationController::class, 'destroy'])
            ->name('ai.conversations.destroy');

        // Zustand einer Aktion fuer die Bar (core-ki-bar-confirm): Batch und Undo-Frist kommen
        // nicht ueber SSE — `done` traegt laut Contract nur `reason`.
        Route::get('/ai/actions/{action}', [AiActionController::class, 'show'])
            ->name('ai.actions.show');

        // Ablehnung einer bestaetigungspflichtigen Aktion (core-confirm-actions; Konzept W2 §6).
        Route::post('/ai/actions/{action}/cancel', [AiActionController::class, 'cancel'])
            ->name('ai.actions.cancel');

        // Ruecknahme einer ausgefuehrten Aktion (core-undo; Konzept W3 §2).
        Route::post('/ai/actions/batches/{batch}/revert', [AiActionBatchController::class, 'revert'])
            ->name('ai.actions.batches.revert');

        // PDF-Export aus der Bar (core-ai-event-stats-exports): relative URL, Session-Login, nur Eigentuemer.
        Route::get('/ai/exports/{export}', [AiExportController::class, 'download'])
            ->whereUuid('export')
            ->name('ai.exports.download');
    });

    // Weiterleitung ins Wiki (core-help-redirect). Innerhalb der auth-Gruppe, damit daraus kein
    // anonymer Redirect-Dienst wird. Der Punkt fehlt in der Zeichenklasse — `..` trifft die Route
    // damit nicht.
    Route::get('/help/{path?}', HelpRedirectController::class)
        ->where('path', '[A-Za-z0-9_\-\/#]*')
        ->name('help.redirect');

    // Workflow routes - only accessible via direct URL
    Route::group(['prefix' => 'workflow', 'middleware' => 'role:artwork admin'], function (): void {
        Route::get('/', [WorkflowController::class, 'index'])->name('workflow.index');
        Route::get('/definitions/create', [
            WorkflowController::class,
            'createDefinition',
        ])->name('workflow.definitions.create');
        Route::get('/definitions/{definition}', [
            WorkflowController::class,
            'showDefinition',
        ])->name('workflow.definitions.show');
        Route::get('/instances/{instance}', [
            WorkflowController::class,
            'showInstance',
        ])->name('workflow.instances.show');
        Route::post('/instances/{instance}/transitions', [
            WorkflowController::class,
            'executeTransition',
        ])->name('workflow.instances.execute-transition');
        Route::post('/definitions', [WorkflowController::class, 'storeDefinition'])->name('workflow.definitions.store');
    });

    // Shift Rules routes - New shift rules management system
    Route::group([
        'prefix' => 'shift-rules',
        'middleware' => ['can:can plan shifts', 'shift-settings-area:rules,view'],
    ], function (): void {
        Route::get('/', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'index',
        ])->name('shift-rules.index');
        Route::post('/', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'store',
        ])->middleware('shift-settings-area:rules,edit')->name('shift-rules.store');
        // Gesetzliche Standardregeln (ArbZG) anlegen — gleiche Rechte wie das normale Anlegen
        Route::post('/defaults', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'storeDefaults',
        ])->middleware('shift-settings-area:rules,edit')->name('shift-rules.defaults.store');

        // Specific routes must come before parameterized routes
        // Wird auch vom Schichtplaner-Workflow (ShowUserShiftsModal) genutzt — nur "can plan shifts" nötig
        Route::get('/active', [\Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class, 'activeRules'])
            ->withoutMiddleware('shift-settings-area:rules,view')
            ->name('shift-rules.active');
        Route::get('/contracts/assignments', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'contractAssignments',
        ])->name('shift-rules.contracts.index');
        Route::put('/contracts/{contract}/assignments', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'updateContractAssignments',
        ])->middleware('shift-settings-area:rules,edit')->name('shift-rules.contracts.assignments.update');
        Route::post('/validate', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'validateRules',
        ])->middleware('shift-settings-area:rules,edit')->name('shift-rules.validate');
        Route::get('/pending', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'getPendingViolations',
        ])->name('shift-rules.pending');
        // Excel-Export der Verstöße — gleiche Rechte wie die Liste (vor /{shiftRule} registrieren)
        Route::get('/violations/export', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'exportViolations',
        ])->name('shift-rules.violations.export');

        // Parameterized routes come last
        Route::put('/{shiftRule}', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'update',
        ])->middleware('shift-settings-area:rules,edit')->name('shift-rules.update');
        Route::delete('/{shiftRule}', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'destroy',
        ])->middleware('shift-settings-area:rules,edit')->name('shift-rules.destroy');
        // Schalter „aktiv“ der Regelliste: gleiche Rechte wie das Bearbeiten
        Route::patch('/{shiftRule}/active', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'updateActive',
        ])->middleware('shift-settings-area:rules,edit')->name('shift-rules.active.update');
        Route::post('/{shiftRule}/contracts', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'assignContracts',
        ])->middleware('shift-settings-area:rules,edit')->name('shift-rules.contracts.assign');
        Route::post('/{shiftRule}/users', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'assignUsers',
        ])->middleware('shift-settings-area:rules,edit')->name('shift-rules.users.assign');
    });

    // Shift Rule Violations routes
    Route::group(['prefix' => 'shift-rule-violations', 'middleware' => 'can:can plan shifts'], function (): void {
        Route::post('/manual', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'storeManualViolation',
        ])->name('shift-rule-violations.manual.store');
        // Sammelaktion "Ignorieren" (max. 200 IDs je Aufruf, gleiche Ignore-Logik wie je Verstoß)
        Route::post('/bulk-ignore', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'bulkIgnoreViolations',
        ])->name('shift-rule-violations.bulk-ignore');
        Route::get('/date-range', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'getViolationsForDateRange',
        ])->name('shift-rule-violations.date-range');
        Route::post('/{violation}/resolve', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'resolveViolation',
        ])->name('shift-rule-violations.resolve');
        Route::post('/{violation}/ignore', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'ignoreViolation',
        ])->name('shift-rule-violations.ignore');
        Route::put('/{violation}/process', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'processViolation',
        ])->name('shift-rule-violations.process');
        // DP-17 Verlauf: gleiche Rechte wie das Bearbeiten (can plan shifts)
        Route::get('/{violation}/history', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'violationHistory',
        ])->name('shift-rules.violations.history');
    });

    // Compensation Day Offs routes
    Route::group(['prefix' => 'compensation-day-offs', 'middleware' => 'can:can plan shifts'], function (): void {
        Route::get('/dashboard', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'compensationDashboard',
        ])->name('compensation-day-offs.dashboard');
        // Excel-Export der gefilterten Dashboard-Liste — exakt dieselben Rechte wie das Dashboard (can plan shifts)
        Route::get('/export', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'exportCompensationDays',
        ])->name('compensation-day-offs.export');
        Route::post('/{compensationDayOff}/grant', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'grantCompensationDay',
        ])->name('compensation-day-offs.grant');
        Route::post('/{compensationDayOff}/check', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'checkCompensationDay',
        ])->name('compensation-day-offs.check');
        Route::post('/{compensationDayOff}/revoke', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'revokeCompensationDay',
        ])->name('compensation-day-offs.revoke');
        Route::post('/store-manual', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'storeManualCompensationDay',
        ])->name('compensation-day-offs.store-manual');
        Route::get('/user/{user}/open', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'getOpenCompensationDays',
        ])->name('compensation-day-offs.open');
        Route::delete('/{compensationDayOff}', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'deleteCompensationDay',
        ])->name('compensation-day-offs.delete');
        Route::get('/user/{user}/week-schedule', [
            \Artwork\Modules\Shift\Http\Controllers\ShiftRuleController::class,
            'getUserWeekSchedule',
        ])->name('compensation-day-offs.week-schedule');
    });

    // Artwork-Tickets: eigene Einstellungskategorie mit eigener Berechtigung, ein Tab je Bereich
    Route::group([
        'prefix' => 'settings/tickets',
        'middleware' => 'can:' . PermissionEnum::TICKETING_MANAGE->value,
    ], function (): void {
        Route::get('/', [TicketingConnectionController::class, 'index'])->name('settings.tickets');
        Route::get('/availability', [TicketingConnectionController::class, 'checkAvailability'])
            ->name('settings.tickets.availability');
        Route::post('/connection', [TicketingConnectionController::class, 'store'])->name('settings.tickets.connect');
        Route::delete('/connection', [TicketingConnectionController::class, 'destroy'])->name('settings.tickets.disconnect');
        Route::put('/shop-access', [TicketingConnectionController::class, 'saveShopAccess'])
            ->name('settings.tickets.shop-access');
        Route::post('/go-live', [TicketingConnectionController::class, 'goLive'])->name('settings.tickets.go-live');
        Route::delete('/house', [TicketingConnectionController::class, 'erase'])->name('settings.tickets.erase');
        Route::get('/billing', [TicketingBillingController::class, 'index'])->name('settings.tickets.billing');
        // POST: mit PDFs kommt das Formular als multipart, und das liest PHP nur bei POST.
        Route::post('/billing', [TicketingBillingController::class, 'update'])->name('settings.tickets.billing.save');
        Route::delete('/billing/documents/{document}', [TicketingBillingController::class, 'removeLegalDocument'])
            ->whereIn('document', TicketingBillingService::LEGAL_DOCUMENTS)
            ->name('settings.tickets.billing.documents.remove');
        Route::post('/billing/stripe-session', [TicketingBillingController::class, 'stripeSession'])
            ->name('settings.tickets.billing.stripe-session');
        Route::post('/billing/platform-terms', [TicketingBillingController::class, 'acceptPlatformTerms'])
            ->name('settings.tickets.billing.platform-terms');
        Route::put('/billing/fee-bearer', [TicketingBillingController::class, 'setFeeBearer'])
            ->name('settings.tickets.billing.fee-bearer');
        Route::get('/rooms', [TicketingConnectionController::class, 'rooms'])->name('settings.tickets.rooms');
        Route::post('/rooms', [TicketingConnectionController::class, 'syncRooms'])->name('settings.tickets.rooms.sync');
        Route::get('/reductions', [TicketingConnectionController::class, 'reductions'])->name('settings.tickets.reductions');
        Route::post('/reductions', [TicketingConnectionController::class, 'syncReductions'])
            ->name('settings.tickets.reductions.sync');
        Route::get('/passes', [TicketingPassTypeController::class, 'index'])->name('settings.tickets.passes');
        Route::post('/passes', [TicketingPassTypeController::class, 'store'])->name('settings.tickets.passes.store');
        Route::put('/passes/{passType}', [TicketingPassTypeController::class, 'update'])
            ->whereUuid('passType')->name('settings.tickets.passes.update');
        Route::delete('/passes/{passType}', [TicketingPassTypeController::class, 'destroy'])
            ->whereUuid('passType')->name('settings.tickets.passes.destroy');
        Route::post('/passes/{passType}/publish', [TicketingPassTypeController::class, 'publish'])
            ->whereUuid('passType')->name('settings.tickets.passes.publish');
        Route::post('/passes/{passType}/archive', [TicketingPassTypeController::class, 'archive'])
            ->whereUuid('passType')->name('settings.tickets.passes.archive');
        Route::post('/passes/{passType}/duplicate', [TicketingPassTypeController::class, 'duplicate'])
            ->whereUuid('passType')->name('settings.tickets.passes.duplicate');
        Route::get('/groups', [TicketingProductionGroupController::class, 'index'])->name('settings.tickets.groups');
        Route::post('/groups', [TicketingProductionGroupController::class, 'store'])->name('settings.tickets.groups.store');
        Route::put('/groups/{group}', [TicketingProductionGroupController::class, 'update'])
            ->whereUuid('group')->name('settings.tickets.groups.update');
        Route::delete('/groups/{group}', [TicketingProductionGroupController::class, 'destroy'])
            ->whereUuid('group')->name('settings.tickets.groups.destroy');
        Route::get('/discounts', [TicketingDiscountController::class, 'index'])->name('settings.tickets.discounts');
        Route::post('/discounts', [TicketingDiscountController::class, 'store'])
            ->name('settings.tickets.discounts.store');
        Route::put('/discounts/{discount}', [TicketingDiscountController::class, 'update'])
            ->whereUuid('discount')->name('settings.tickets.discounts.update');
        Route::delete('/discounts/{discount}', [TicketingDiscountController::class, 'destroy'])
            ->whereUuid('discount')->name('settings.tickets.discounts.destroy');
        Route::get('/team', [TicketingTeamController::class, 'index'])->name('settings.tickets.team');
        Route::post('/team/invitations', [TicketingTeamController::class, 'invite'])
            ->name('settings.tickets.team.invite');
    });

    // TOOL SETTING ROUTE
    Route::group(['prefix' => 'tool'], function (): void {
        Route::get('/branding', [ToolSettingsBrandingController::class, 'index'])
            ->name('tool.branding');
        Route::put('/branding', [ToolSettingsBrandingController::class, 'update'])
            ->name('tool.branding.update');
        Route::delete('/branding/{image}', [ToolSettingsBrandingController::class, 'destroy'])
            ->whereIn('image', ['smallLogo', 'bigLogo', 'banner'])
            ->name('tool.branding.destroy');
        Route::get('/external-user-management', [ToolSettingsExternalUserManagementController::class, 'index'])
            ->name('tool.external-user-management');

        // External User Sources
        Route::get('/external-user-management/sources', [ExternalUserSourceController::class, 'index'])
            ->name('tool.external-user-management.sources.index');
        Route::post('/external-user-management/sources', [ExternalUserSourceController::class, 'store'])
            ->name('tool.external-user-management.sources.store');
        Route::put('/external-user-management/sources/{externalUserSource}', [
            ExternalUserSourceController::class,
            'update',
        ])
            ->name('tool.external-user-management.sources.update');
        Route::delete('/external-user-management/sources/{externalUserSource}', [
            ExternalUserSourceController::class,
            'destroy',
        ])
            ->name('tool.external-user-management.sources.destroy');
        Route::post('/external-user-management/sources/{externalUserSource}/test-connection', [
            ExternalUserSourceController::class,
            'testConnection',
        ])
            ->name('tool.external-user-management.sources.test-connection');
        Route::post('/external-user-management/sources/{externalUserSource}/sync', [
            ExternalUserSourceController::class,
            'sync',
        ])
            ->name('tool.external-user-management.sources.sync');
        Route::get('/external-user-management/sources/{externalUserSource}/sync-status', [
            ExternalUserSourceController::class,
            'syncStatus',
        ])
            ->name('tool.external-user-management.sources.sync-status');

        Route::post('/external-user-management/sources/test-connection-config', [
            ExternalUserSourceController::class,
            'testConnectionConfig',
        ])
            ->name('tool.external-user-management.sources.test-connection-config');

        // External User Group Mappings
        Route::get('/external-user-management/sources/{sourceId}/group-mappings', [
            ExternalUserGroupMappingController::class,
            'index',
        ])
            ->name('tool.external-user-management.group-mappings.index');
        Route::post('/external-user-management/group-mappings', [ExternalUserGroupMappingController::class, 'store'])
            ->name('tool.external-user-management.group-mappings.store');
        Route::put('/external-user-management/group-mappings/{externalUserGroupMapping}', [
            ExternalUserGroupMappingController::class,
            'update',
        ])
            ->name('tool.external-user-management.group-mappings.update');
        Route::delete('/external-user-management/group-mappings/{externalUserGroupMapping}', [
            ExternalUserGroupMappingController::class,
            'destroy',
        ])
            ->name('tool.external-user-management.group-mappings.destroy');

        Route::get('/communication-and-legal', [ToolSettingsCommunicationAndLegalController::class, 'index'])
            ->name('tool.communication-and-legal');
        Route::patch('/communication-and-legal', [ToolSettingsCommunicationAndLegalController::class, 'update'])
            ->name('tool.communication-and-legal.update');

        Route::get('/formats', [ToolSettingsFormatsController::class, 'index'])
            ->middleware('can:change tool settings')
            ->name('tool.formats');
        Route::patch('/formats', [ToolSettingsFormatsController::class, 'update'])
            ->middleware('can:change tool settings')
            ->name('tool.formats.update');

        Route::patch('/shift/workflow/update', [ShiftController::class, 'updateWorkflowSettings'])
            ->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.shift-commit-workflow');

        Route::patch('/shift/workflow/add/user', [ShiftCommitWorkflowUserController::class, 'store'])
            ->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.shift-commit-workflow-users');
        Route::delete('/shift/workflow/{shiftCommitWorkflowUser}/remove', [
            ShiftCommitWorkflowUserController::class,
            'destroy',
        ])
            ->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.remove.shift-commit-workflow-user');

        Route::get('/interfaces', [ToolSettingsInterfacesController::class, 'index'])
            ->name('tool.interfaces');
        Route::post('/interfaces', [ToolSettingsInterfacesController::class, 'createOrUpdate'])
            ->name('tool.interfaces.sage.update');
        Route::post('/interfaces/sage/initialize', [ToolSettingsInterfacesController::class, 'initializeSage'])
            ->name('tool.interfaces.sage.initialize');
        Route::get('/interfaces/api/logs/{token}', [ToolSettingsInterfacesController::class, 'tokenLogs'])
            ->name('tool.interfaces.api.logs');
        Route::post(
            '/interfaces/sage/initializeSpecificDay',
            [
                ToolSettingsInterfacesController::class,
                'initializeSageSpecificDay'
            ]
        )->name('tool.interfaces.sage.initializeSpecificDay');
        Route::delete('/interfaces/sage/delete', [ToolSettingsInterfacesController::class, 'deleteSageData'])
            ->name('tool.interfaces.sage.delete');
        Route::post(
            '/interfaces/sage/deleteBookingDays',
            [ToolSettingsInterfacesController::class, 'deleteSageBookingDays']
        )->name('tool.interfaces.sage.deleteBookingDays');
        Route::get('/interfaces/sage/logs', [ToolSettingsInterfacesController::class, 'sageLogs'])
            ->name('tool.interfaces.sage.logs');
        Route::get(
            '/interfaces/sage/logs/{sageBookingLog}/entries',
            [ToolSettingsInterfacesController::class, 'sageLogEntries']
        )->name('tool.interfaces.sage.logs.entries');
        Route::get(
            '/interfaces/sage/logs/{sageBookingLog}/export',
            [ToolSettingsInterfacesController::class, 'sageLogExport']
        )->name('tool.interfaces.sage.logs.export');
        Route::get('/module-settings', [ModuleSettingsController::class, 'index'])
            ->name('tool.module-settings.index');
        Route::patch('/module-settings', [ModuleSettingsController::class, 'update'])
            ->name('tool.module-settings.update');

        // MAIL SETTINGS
        Route::get('/mail', [MailSettingsController::class, 'index'])
            ->name('tool.mail');
        Route::patch('/mail', [MailSettingsController::class, 'update'])
            ->name('tool.mail.update');
        Route::post('/mail/test', [MailSettingsController::class, 'test'])
            ->name('tool.mail.test');

        // KI-ASSISTENT — KI-Freischaltung (per Konsole, kein Admin-Bypass) UND dasselbe Recht wie alle anderen
        // Tool-Einstellungen: hausweite Schalter darf nur ändern, wer Tool-Einstellungen ändern darf
        // (Recht im Controller/Request geprüft: route-'can' liefe wegen der Middleware-Priorität vor der Freischaltung)
        Route::middleware(EnsureUserHasAiAccess::class)->group(function (): void {
            Route::get('/ai-assistant', [AiAssistantSettingsController::class, 'edit'])
                ->name('tool.ai-assistant');
            Route::patch('/ai-assistant', [AiAssistantSettingsController::class, 'update'])
                ->name('tool.ai-assistant.update');
        });
        Route::group([
            'namespace' => 'System',
            'prefix' => 'system',
            'middleware' => 'can:change tool settings',
        ], function (): void {
            Route::get('/file-settings', [FileSettingsController::class, 'index'])
                ->name('tool.file-settings.index');
            Route::put('/file-settings', [FileSettingsController::class, 'store'])
                ->name('tool.file-settings.store');
        });

        //API SETTINGS
        // Kein index: Die Token-Übersicht wird von tool.interfaces gerendert. Die frühere index-Route
        // zeigte auf eine Inertia-Seite, die es nicht gibt, und lief damit ins Leere.
        Route::resource('api-management', ApiManagementController::class)
            ->only(['store', 'destroy'])
            ->names([
                'store' => 'api-management.store',
                'destroy' => 'api-management.destroy'
            ]);

        //WEBHOOKS
        // Die Übersicht rendert tool.interfaces mit; hier liegen nur die schreibenden Operationen
        // und das Zustellprotokoll.
        Route::post('/webhooks', [WebhookEndpointController::class, 'store'])
            ->name('webhooks.store');
        Route::patch('/webhooks/{webhookEndpoint}', [WebhookEndpointController::class, 'update'])
            ->name('webhooks.update');
        Route::delete('/webhooks/{webhookEndpoint}', [WebhookEndpointController::class, 'destroy'])
            ->name('webhooks.destroy');
        Route::get('/webhooks/{webhookEndpoint}/deliveries', [WebhookEndpointController::class, 'deliveries'])
            ->name('webhooks.deliveries');
        Route::post('/webhooks/deliveries/{webhookDelivery}/redeliver', [
            WebhookEndpointController::class,
            'redeliver'
        ])->name('webhooks.deliveries.redeliver');
    });

    Route::group(['middleware' => ['can:view edit add money_sources']], function (): void {
        Route::get('/money_sources', [MoneySourceController::class, 'index'])->name('money_sources.index');
        // vor {moneySource}, sonst fängt die Detail-Route "export" ab
        Route::get('/money_sources/export', [MoneySourceController::class, 'export'])->name('money_sources.export');
        Route::get('/money_sources/{moneySource}', [MoneySourceController::class, 'show'])->name('money_sources.show');
    });

    //Hints
    Route::post('/toggle/hints', [AppController::class, 'toggle_hints'])->name('toggle.hints');
    Route::post(
        '/toggle/calendar_settings_project_status',
        [AppController::class, 'toggle_calendar_settings_project_status']
    )->name('toggle.calendar_settings_project_status');
    Route::post('/toggle/calendar_settings_options', [AppController::class, 'toggle_calendar_settings_options'])
        ->name('toggle.calendar_settings_options');
    Route::post(
        '/toggle/calendar_settings_project_management',
        [AppController::class, 'toggle_calendar_settings_project_management']
    )->name('toggle.calendar_settings_project_management');
    Route::post(
        '/toggle/calendar_settings_repeating_events',
        [AppController::class, 'toggle_calendar_settings_repeating_events']
    )->name('toggle.calendar_settings_repeating_events');
    Route::post(
        '/toggle/calendar_settings_work_shifts',
        [AppController::class, 'toggle_calendar_settings_work_shifts']
    )->name('toggle.calendar_settings_work_shifts');
    Route::patch(
        '/toggle_calendar_settings_use_project_period',
        [AppController::class, 'toggleCalendarSettingsUseProjectPeriod']
    )->name('user.calendar_settings.toggle_calendar_settings_use_project_period');

    Route::patch(
        '/toggle_calendar_settings_use_project_period_shift_plan',
        [AppController::class, 'toggleCalendarSettingsUseProjectPeriodShiftPlan']
    )->name('user.calendar_settings.toggle_calendar_settings_use_project_period_shift_plan');

    Route::get('/dashboard', [EventController::class, 'showDashboardPage'])->name('dashboard');

    //Invitations
    Route::post('/users/invitations', [InvitationController::class, 'store'])->name('invitations.store');

    Route::patch('/users/{user}/calendar-settings', [UserController::class, 'updateCalendarSettings'])
        ->name('user.calendar_settings.update');

    Route::patch('/users/shift-preset-toggle', [UserController::class, 'toggleUserShiftTimePreset'])
        ->name('user.shift-time-preset.toggle');

    //Users
    Route::get('/users', [UserController::class, 'index'])->name('users');
    Route::get('/users/addresses', [UserController::class, 'getAddresses'])->name('users.addresses');
    Route::get('/users/search', [UserController::class, 'search'])->name('users.search');
    Route::get('/users/money_source_search', [UserController::class, 'moneySourceSearch'])
        ->name('users.money_source_search');
    Route::get('/users/{user}/info', [UserController::class, 'editUserInfo'])->name('user.edit.info');
    Route::get('/users/{user}/tooltip-info', [UserController::class, 'tooltipInfo'])->name('user.tooltip.info');
    Route::get('/users/{user}/shiftplan', [UserController::class, 'editUserShiftPlan'])->name('user.edit.shiftplan');
    Route::get('/users/{user}/terms', [UserController::class, 'editUserTerms'])->name('user.edit.terms');
    Route::get('/users/{user}/permissions', [UserController::class, 'editUserPermissions'])
        ->middleware('role:artwork admin')
        ->name('user.edit.permissions');
    Route::get('/users/{user}/workProfile', [UserController::class, 'editUserWorkProfile'])->can('can manage workers')
        ->name('user.edit.workProfile');
    // Tab "Vertrag & Arbeitszeit" (seit 2026-09 ein Tab statt zwei); die alten Routen bleiben als Redirect
    Route::get('/users/{user}/contract-and-work-time', [UserController::class, 'editContractAndWorkTime'])
        ->can('can manage workers')
        ->name('user.edit.contract-and-work-time');
    Route::get('/users/{user}/work-time-pattern', [UserController::class, 'editUserWorkTime'])
        ->can('can manage workers')
        ->name('user.edit.work-time-pattern');
    Route::get('/users/{user}/contract', [UserController::class, 'editUserContract'])
        ->can('can manage workers')
        ->name('user.edit.contract');
    Route::get('/users/{user}/worktimes', [UserController::class, 'showUserWorktimes'])
        ->can('can manage workers')
        ->name('user.edit.worktimes');
    Route::get('/users/{user}/compensation-days', [UserController::class, 'editUserCompensationDays'])
        ->can('can plan shifts')
        ->name('user.edit.compensationDays');

    // DP-18: Lazy-Endpoints für das User-Info-Modal im Schichtplan (je Tab)
    // Autorisierung über UserPolicy::viewShiftKpis: fremde Personen mit "can view shift user kpis",
    // die eigene Person auch mit "can view own roster" ("Meine Zahlen" im Einsatzplan).
    Route::get('/users/{user}/shift-info/season', [UserController::class, 'shiftUserInfoSeason'])
        ->can('viewShiftKpis', 'user')
        ->name('shift.user-info.season');
    Route::get('/users/{user}/shift-info/compensation', [UserController::class, 'shiftUserInfoCompensation'])
        ->can('viewShiftKpis', 'user')
        ->name('shift.user-info.compensation');
    Route::get('/users/{user}/shift-info/vacation', [UserController::class, 'shiftUserInfoVacation'])
        ->can('viewShiftKpis', 'user')
        ->name('shift.user-info.vacation');
    Route::get('/users/{user}/shift-info/worktimes', [UserController::class, 'shiftUserInfoWorktimes'])
        ->can('viewShiftKpis', 'user')
        ->name('shift.user-info.worktimes');
    Route::get('/users/{user}/shift-info/overtime', [UserController::class, 'shiftUserInfoOvertime'])
        ->can('viewShiftKpis', 'user')
        ->name('shift.user-info.overtime');
    // Offene Regelverstöße (status active) read-only, z. B. "Meine Zahlen" im eigenen Einsatzplan
    Route::get('/users/{user}/shift-info/violations', [UserController::class, 'shiftUserInfoViolations'])
        ->can('viewShiftKpis', 'user')
        ->name('shift.user-info.violations');

    // DP-18 Stufe 2: Überstunden – User-Detail-Tab + manuelle Auszahlung
    Route::get('/users/{user}/overtime', [UserController::class, 'editUserOvertime'])
        ->can('can manage workers')
        ->name('user.edit.overtime');
    Route::post('/users/{user}/overtime/payout', [UserController::class, 'payOutOvertime'])
        ->can('can pay out overtime')
        ->name('user.overtime.payout');

    Route::patch('/users/{user}/edit', [UserController::class, 'updateUserDetails'])->name('user.update');
    // Bestätigungslink für die selbst geänderte Login-E-Mail (UserEmailChangeService::requestSelfChange)
    Route::get('/user/email-change/{user}/{hash}', [UserEmailChangeController::class, 'confirm'])
        ->middleware(['signed', 'throttle:10,1'])
        ->name('user.email-change.confirm');

    // user.update.open.crafts
    Route::patch('/users/{user}/open-crafts', [UserController::class, 'updateOpenedCrafts'])
        ->name('user.update.open.crafts');

    // Neue Route: Popup-Chat-Position speichern
    Route::patch('/users/{user}/chat/popup-settings', [UserController::class, 'updateChatPopupSettings'])
        ->name('user.chat.popup-settings');

    // chat-system.toggle-push-notifications
    Route::post('/users/chat/push-notifications', [ChatController::class, 'disableOrEnableChatNotifications'])
        ->name('chat-system.toggle-push-notifications');

    Route::patch(
        '/users/{user}/permissions',
        [
            UserController::class,
            'updateUserPermissionsAndRoles'
        ]
    )->middleware('role:artwork admin')
    ->name('user.update.permissions-and-roles');
    Route::patch('/users/{user}/checklists', [UserController::class, 'updateChecklistStatus'])
        ->name('user.checklists.update');
    Route::patch('/users/{user}/areas', [UserController::class, 'updateAreaStatus'])->name('user.areas.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('user.destroy');
    Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('user.deactivate');
    Route::post('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('user.reactivate');
    // Eigene Browsersitzungen (die Jetstream-Routen hängen am api-Guard)
    Route::get('/user/browser-sessions', [UserBrowserSessionController::class, 'index'])
        ->name('user.browser-sessions.index');
    Route::delete('/user/browser-sessions', [UserBrowserSessionController::class, 'destroy'])
        ->middleware('throttle:10,1')
        ->name('user.browser-sessions.destroy');
    Route::patch('/users/{user}', [UserController::class, 'temporaryUserUpdate'])->name('update.user.temporary');
    Route::patch('/users/{user}/conditions', [UserController::class, 'updateUserTerms'])->name('user.update.terms');
    Route::post('/users/{user}/photo', [UserController::class, 'updateUserPhoto'])->name('user.update.photo');
    Route::delete('/users/{user}/photo', [UserController::class, 'deleteUserPhoto'])->name('user.delete.photo');

    Route::post('/users/reset-password', [UserController::class, 'resetUserPassword'])
        ->middleware('throttle:10,1')
        ->name('user.reset.password');
    Route::patch('/users/{user}/updateCraftSettings', [UserController::class, 'updateCraftSettings'])
        ->name('user.update.craftSettings');
    Route::patch('/users/{user}/defaultProjectRoles', [UserController::class, 'updateDefaultProjectRoles'])
        ->name('user.update.defaultProjectRoles');
    Route::patch('/users/{user}/{qualification}/shift-qualification', [
        UserController::class,
        'updateShiftQualification',
    ])
        ->name('user.update.shift-qualification');
    Route::patch('/users/{user}/workProfile', [UserController::class, 'updateWorkProfile'])
        ->name('user.update.workProfile');
    Route::patch('/users/{user}/assignCraft', [UserController::class, 'assignCraft'])->name('user.assign.craft');
    Route::patch('/users/{user}/assignCraft/bulk', [
        UserController::class,
        'assignCraftsBulk',
    ])->name('user.assign.crafts.bulk');
    Route::delete('/users/{user}/removeCraft/{craft}', [UserController::class, 'removeCraft'])
        ->name('user.remove.craft');
    //user.sidebar.update
    Route::patch('/users/{user}/sidebar/update', [UserController::class, 'updateSidebar'])
        ->name('user.sidebar.update');
    //user.modal.backdrop.update
    Route::patch('/users/{user}/modal-backdrop/update', [UserController::class, 'updateModalBackdrop'])
        ->name('user.modal.backdrop.update');
    //user.checklist.style
    Route::patch('/users/{user}/checklist/style', [UserController::class, 'updateChecklistStyle'])
        ->name('user.checklist.style');

    //Departments
    Route::get('/departments', [DepartmentController::class, 'index'])->name('departments');
    Route::get('/departments/search', [DepartmentController::class, 'search'])->name('departments.search');
    Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
    Route::get('/departments/{department}', [DepartmentController::class, 'show'])->name('departments.show');
    Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])->name('departments.profile');
    Route::patch('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.edit');
    Route::patch('/departments/{department}/remove/members', [DepartmentController::class, 'removeAllMembers'])
        ->name('departments.remove.members');
    // Berechtigungs-Gruppen: Rechte des Teams (nur Admins) und Hinweis, was ein Mitglied beim Entfernen verliert
    Route::patch('/departments/{department}/permissions', [DepartmentController::class, 'updatePermissions'])
        ->middleware('role:artwork admin')
        ->name('departments.permissions.update');
    Route::get('/departments/{department}/members/{user}/removal-impact', [DepartmentController::class, 'removalImpact'])
        ->name('departments.members.removal-impact');
    Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

    //Projects
    Route::post('/projects/{project}/pin', [ProjectController::class, 'pin'])->name('project.pin');
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects');
    Route::get('/projects/search', [ProjectController::class, 'search'])->name('projects.search');
    Route::get('/projects/search/single', [ProjectController::class, 'searchProjectsWithoutGroup'])
        ->name('projects.search.single');
    // Hinweis auf gleich- oder ähnlich benannte Projekte/Gruppen im Anlage-Modal (Route vor {project}!)
    // Feuert beim Tippen (Debounce 400 ms) und vergleicht mit allen Projektnamen: gedrosselt
    Route::get('/projects/similar-names', ProjectSimilarNamesController::class)
        ->middleware('throttle:60,1')
        ->name('projects.similar-names');

    // Matrix über alle Produktionen hinweg — braucht das globale Projekt-Leserecht,
    // Team-Mitgliedschaft in einzelnen Projekten reicht nicht (Route vor {project}!)
    Route::get('/projects/export/project-role-matrix', ProjectRoleMatrixExportController::class)
        ->name('projects.export.project-role-matrix')
        ->middleware(['can:view projects', 'can:can export from project overview']);

    // Projektinhalte als Excel/Word (Export-Modal der Projektübersicht). Ausgegeben werden nur Projekte, die
    // die Person öffnen darf, und Komponenten, die sie sehen darf (Route vor {project}!)
    Route::group([
        'prefix' => '/projects/content-export',
        'middleware' => 'can:can export from project overview',
    ], function (): void {
        Route::get('/options', [ProjectContentExportController::class, 'options'])
            ->name('projects.content-export.options');
        Route::post('/preview', [ProjectContentExportController::class, 'preview'])
            ->name('projects.content-export.preview');
        Route::post('/cache', [ProjectContentExportController::class, 'cache'])
            ->name('projects.content-export.cache');
        Route::get('/download/{cacheToken}', [ProjectContentExportController::class, 'download'])
            ->name('projects.content-export.download');
        Route::get('/templates', [ProjectContentExportTemplateController::class, 'index'])
            ->name('projects.content-export.templates.index');
        Route::post('/templates', [ProjectContentExportTemplateController::class, 'store'])
            ->name('projects.content-export.templates.store');
        Route::patch(
            '/templates/{projectContentExportTemplate}',
            [ProjectContentExportTemplateController::class, 'update']
        )->name('projects.content-export.templates.update');
        Route::delete(
            '/templates/{projectContentExportTemplate}',
            [ProjectContentExportTemplateController::class, 'destroy']
        )->name('projects.content-export.templates.destroy');
    });
    Route::get('/projects/{project}/basic', [ProjectController::class, 'showBasic'])
        ->middleware(CanViewProject::class)
        ->name('projects.show.basic');
    // Veranstaltungsplan und Künstlerplan als Word (Export-Dialog im Projektkopf)
    Route::group([
        'prefix' => '/projects/{project}/plans',
        'middleware' => CanViewProject::class,
    ], function (): void {
        Route::get('/options', [ProjectPlanExportController::class, 'options'])
            ->name('projects.plans.options');
        // POST, wenn für den Export eine eigene Logo-Datei mitgeschickt wird
        Route::match(['get', 'post'], '/event-plan', [ProjectPlanExportController::class, 'eventPlan'])
            ->name('projects.plans.event-plan');
        Route::match(['get', 'post'], '/artist-plan', [ProjectPlanExportController::class, 'artistPlan'])
            ->name('projects.plans.artist-plan');
    });
    Route::get('/projects/{project}/rooms-with-event-periods', [ProjectController::class, 'roomsWithEventPeriods'])
        ->middleware(CanViewProject::class)
        ->name('projects.rooms-with-event-periods');

    // Projektzuordnungen im Dienstplan (+ Wünsche); Autorisierung im Controller
    // (verbindlich = Schichtplanungsrecht, Wunsch = nur für sich selbst)
    Route::get('/project-day-assignments/projects', [ProjectDayAssignmentController::class, 'projectOptions'])
        ->name('project-day-assignments.projects');
    Route::post('/project-day-assignments', [ProjectDayAssignmentController::class, 'store'])
        ->name('project-day-assignments.store');
    Route::post('/project-day-assignments/vacation-impact', [ProjectDayAssignmentController::class, 'vacationImpact'])
        ->name('project-day-assignments.vacation-impact')
        ->can('can plan shifts');
    Route::get('/project-day-assignments/full-period', [ProjectDayAssignmentController::class, 'fullPeriodForWorker'])
        ->name('project-day-assignments.full-period.index')
        ->can('can plan shifts');
    Route::delete('/project-day-assignments/full-period', [ProjectDayAssignmentController::class, 'destroyFullPeriod'])
        ->name('project-day-assignments.full-period.destroy')
        ->can('can plan shifts');
    Route::delete('/project-day-assignments/{projectDayAssignment}', [ProjectDayAssignmentController::class, 'destroy'])
        ->name('project-day-assignments.destroy');
    Route::patch('/project-day-assignments/{projectDayAssignment}/accept-wish', [
        ProjectDayAssignmentController::class,
        'acceptWish',
    ])
        ->name('project-day-assignments.accept-wish');
    // Sichtbarkeit im Controller: ohne Schichtplan-Leserecht nur die EIGENEN Einträge
    Route::get('/projects/{project}/day-assignments', [ProjectDayAssignmentController::class, 'forProject'])
        ->name('projects.day-assignments');
    Route::get('/projects/{project}/day-assignments/worker-options', [
        ProjectDayAssignmentController::class,
        'workerOptions',
    ])
        ->name('projects.day-assignments.worker-options');
    Route::get('/shifts/{shift}/project-assignees', [ProjectDayAssignmentController::class, 'forShift'])
        ->name('shifts.project-assignees')
        ->can('can view shift plan');
    Route::get('/events/{event}/project-assignment-impact', [ProjectDayAssignmentController::class, 'rescheduleImpact'])
        ->name('events.project-assignment-impact')
        ->can('can view shift plan');
    Route::get('/trash/counts', [TrashController::class, 'counts'])->name('trash.counts');
    Route::get('/trashedProjects', [ProjectController::class, 'getTrashed'])
        ->middleware('can:can access trash')->name('projects.trashed');
    Route::get('/projects/users_departments/search', [ProjectController::class, 'searchDepartmentsAndUsers'])
        ->name('users_departments.search');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::post('/projects/appleFilter', [ProjectController::class, 'saveProjectManagementFilter'])
        ->name('projects.filter');
    Route::get(
        '/projects/export/budget/{startBudgetDeadline}/{endBudgetDeadline}',
        [ProjectController::class, 'projectsBudgetByBudgetDeadlineExport']
    )->name('projects.export.budgetByBudgetDeadline')
        // Liest Budgets ALLER Projekte im Zeitraum — nur globale Budgetverwaltung
        ->middleware('can:can manage global project budgets');
    // Vorlagen des Budget-Exports nach Stichtag (Spaltenreihenfolge und Zeitraum)
    Route::prefix('/projects/export/budget-templates')
        ->middleware('can:can manage global project budgets')
        ->group(function (): void {
            Route::get('/', [BudgetDeadlineExportTemplateController::class, 'index'])
                ->name('projects.export.budget-templates.index');
            Route::post('/', [BudgetDeadlineExportTemplateController::class, 'store'])
                ->name('projects.export.budget-templates.store');
            Route::patch(
                '/{budgetDeadlineExportTemplate}',
                [BudgetDeadlineExportTemplateController::class, 'update']
            )->name('projects.export.budget-templates.update');
            Route::delete(
                '/{budgetDeadlineExportTemplate}',
                [BudgetDeadlineExportTemplateController::class, 'destroy']
            )->name('projects.export.budget-templates.destroy');
        });
    Route::post('/projects/{project}/updateKeyVisual', [ProjectController::class, 'updateKeyVisual'])
        ->name('projects_key_visual.update');
    Route::post('/projects/{project}/duplicate', [ProjectController::class, 'duplicate'])->name('projects.duplicate');

    Route::patch('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::patch('/projects/{project}/type', [ProjectController::class, 'updateType'])
        ->name('projects.update.type');
    Route::patch('/projects/{project}/shiftDescription', [ProjectController::class, 'updateShiftDescription'])
        ->name('projects.update.shift_description');
    Route::patch('/projects/{project}/shiftContacts', [ProjectController::class, 'updateShiftContacts'])
        ->name('projects.update.shift_contacts');
    Route::patch(
        '/projects/{project}/shiftRelevantEventTypes',
        [ProjectController::class, 'updateShiftRelevantEventTypes']
    )->name('projects.update.shift_event_types');
    Route::patch('/projects/{project}/attributes', [ProjectController::class, 'updateAttributes'])
        ->name('projects.update_attributes');
    Route::patch('/projects/{project}/updateDescription', [ProjectController::class, 'updateDescription'])
        ->name('projects.update_description');
    Route::delete('/projects/force-all', [ProjectController::class, 'forceDeleteAll'])->name('projects.force.all');
    Route::delete('/projects/bulk-destroy', [ProjectController::class, 'bulkDestroy'])->name('projects.bulk-destroy');
    Route::delete('/projects/{id}/force', [ProjectController::class, 'forceDelete'])->name('projects.force');
    Route::patch('/projects/{id}/restore', [ProjectController::class, 'restore'])->name('projects.restore');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

    Route::patch('/projects/{project}/team', [ProjectController::class, 'updateTeam'])
        ->name('projects.update_team');
    Route::get('/projects/{project}/export/budget', [ProjectController::class, 'projectBudgetExport'])
        ->middleware(EnsureUserCanAccessProjectBudget::class)
        ->name('projects.export.budget');
    Route::post('/project/{project}/bulk/event/store', [EventController::class, 'bulkProjectEventStore'])
        ->name('events.bulk.store');

    //ProjectTabs
    Route::get('/projects/{project}/neighbors', [ProjectController::class, 'neighbors'])
        ->name('projects.neighbors')
        ->middleware(CanViewProject::class);
    Route::get('/projects/{project}/tab/{projectTab}', [ProjectController::class, 'projectTab'])
        ->name('projects.tab')
        ->middleware(CanViewProject::class);

    Route::group([
        'prefix' => '/projects/{project}/tabs',
        'middleware' => CanViewProject::class,
    ], function (): void {
        Route::get('/team', [ProjectTeamController::class, 'show'])
            ->name('projects.tabs.team')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::PROJECT_TEAM));
        Route::get('/components/{componentInTab}/documents', [ProjectDocumentsController::class, 'index'])
            ->name('projects.tabs.documents');
        Route::get('/all-documents', [ProjectDocumentsController::class, 'all'])
            ->name('projects.tabs.all-documents')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::PROJECT_ALL_DOCUMENTS));
        Route::get('/status', [ProjectStatusController::class, 'show'])
            ->name('projects.tabs.status')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::PROJECT_STATUS));
        Route::get('/artist-name', [ProjectArtistNameController::class, 'show'])
            ->name('projects.tabs.artist-name')
            ->middleware(EnsureUserCanSeeProjectComponent::forOrProjectWriters(
                ProjectTabComponentEnum::ARTIST_NAME_DISPLAY,
                ProjectTabComponentEnum::PROJECT_BASIC_DATA_DISPLAY
            ));
        Route::get('/shift-contacts', [ProjectShiftContactsController::class, 'show'])
            ->name('projects.tabs.shift-contacts')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::SHIFT_CONTACT_PERSONS));
        Route::get('/components/{componentInTab}/checklists', [ProjectChecklistController::class, 'index'])
            ->name('projects.tabs.checklists');
        Route::get('/all-checklists', [ProjectChecklistController::class, 'all'])
            ->name('projects.tabs.all-checklists')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::CHECKLIST_ALL));
        Route::get('/material-issues', [ProjectMaterialIssueController::class, 'show'])
            ->name('projects.tabs.material-issues')
            ->middleware(EnsureUserCanSeeProjectComponent::for(
                ProjectTabComponentEnum::PROJECT_MATERIAL_ISSUE_COMPONENT
            ));
        Route::get('/artist-residencies', [ProjectArtistResidenciesController::class, 'show'])
            ->name('projects.tabs.artist-residencies')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::ARTIST_RESIDENCIES));
        Route::get('/ticketing', [TicketingProjectController::class, 'show'])
            ->name('projects.tabs.ticketing')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::TICKETING));
        Route::post('/ticketing/production', [TicketingProjectController::class, 'saveProduction'])
            ->middleware(CanEditProject::class)
            ->name('projects.tabs.ticketing.production');
        Route::put('/ticketing/events', [TicketingProjectController::class, 'saveDraft'])
            ->middleware(CanEditProject::class)
            ->name('projects.tabs.ticketing.draft');
        Route::post('/ticketing/release', [TicketingProjectController::class, 'release'])
            ->middleware(CanEditProject::class)
            ->name('projects.tabs.ticketing.release');
        Route::delete('/ticketing/release', [TicketingProjectController::class, 'withdraw'])
            ->middleware(CanEditProject::class)
            ->name('projects.tabs.ticketing.withdraw');
        Route::get('/components/{componentInTab}/comments', [ProjectCommentController::class, 'index'])
            ->name('projects.tabs.comments');
        Route::get('/all-comments', [ProjectCommentController::class, 'all'])
            ->name('projects.tabs.all-comments')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::COMMENT_ALL_TAB));
        Route::get('/budget-informations', [ProjectBudgetInformationController::class, 'show'])
            ->name('projects.tabs.budget-informations')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::BUDGET_INFORMATIONS));
        Route::get('/bulk-edit', [ProjectBulkEditController::class, 'show'])
            ->name('projects.tabs.bulk-edit')
            ->middleware(EnsureUserCanSeeProjectComponent::forOrProjectWriters(ProjectTabComponentEnum::BULK_EDIT));
        Route::get('/calendar', [ProjectCalendarController::class, 'show'])
            ->name('projects.tabs.calendar')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::CALENDAR));
        // BudgetTab.vue lädt seine Daten hierüber (route("projects.tabs.budget", …))
        Route::get('/budget', [ProjectBudgetController::class, 'show'])
            ->name('projects.tabs.budget')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::BUDGET));
        Route::get('/sage-invoices', [ProjectSageInvoiceOverviewController::class, 'show'])
            ->name('projects.tabs.sage-invoices')
            ->middleware(EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::SAGE_INVOICE_OVERVIEW));
        // Ganze Sammelbuchung zu einer Einzelbuchung (Budget und Sage-Rechnungsübersicht); Budgetzugriff
        // und Sage-Recht prüft der Controller
        Route::get(
            '/sage-collective-booking/{sageId}',
            [ProjectSageInvoiceOverviewController::class, 'collectiveBooking']
        )
            ->name('projects.tabs.sage-collective-booking')
            ->whereNumber('sageId');
    });

    // Verknüpfung von CRM-Künstler*innen mit einem Projekt (Autorisierung via ProjectPolicy::update)
    Route::post('/projects/{project}/crm-contacts', [ProjectCrmContactController::class, 'store'])
        ->name('projects.crm-contacts.store');
    Route::delete('/projects/{project}/crm-contacts/{crmContact}', [ProjectCrmContactController::class, 'destroy'])
        ->name('projects.crm-contacts.destroy');

    // Komponente „CRM-Kontaktliste“ (Autorisierung im Controller: view / writeComponent / CRM-Zugang)
    Route::prefix('/projects/{project}/components/{component}/crm-contacts')
        ->name('projects.components.crm-contacts.')
        ->controller(ProjectComponentCrmContactController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/search', 'search')->name('search');
            Route::get('/mask', 'mask')->name('mask');
            Route::post('/', 'store')->name('store');
            Route::post('/link', 'link')->name('link');
            // Rollen: Gruppen der Liste und Rollen/Sonderrolle „Künstler*in“ je Kontakt
            Route::post('/roles', 'storeRole')->name('roles.store');
            Route::patch('/roles', 'renameRole')->name('roles.rename');
            Route::delete('/roles', 'destroyRole')->name('roles.destroy');
            Route::patch('/{crmContact}/roles', 'updateEntryRoles')->name('entry-roles.update');
            Route::patch('/{crmContact}', 'update')->name('update');
            Route::delete('/{crmContact}', 'destroy')->name('destroy');
        });

    // Auswahl der Kontakttypen in den Komponenten-Einstellungen (nur Stammdaten der Typen)
    Route::get('/components/crm-contact-list/contact-types', [
        ProjectComponentCrmContactController::class,
        'contactTypeOptions',
    ])->name('components.crm-contact-list.contact-types');

    // Externe eines Tabs: Status neben „Externen zu diesem Tab einladen“, Bestätigen/Zurückgeben
    Route::get('/projects/{project}/tabs/{projectTab}/externals', [ExternalTabReviewController::class, 'index'])
        ->name('projects.tabs.externals.index');
    Route::post('/projects/{project}/tabs/{projectTab}/externals/{scope}/confirm', [
        ExternalTabReviewController::class,
        'confirm',
    ])->name('projects.tabs.externals.confirm');
    Route::post('/projects/{project}/tabs/{projectTab}/externals/{scope}/return', [
        ExternalTabReviewController::class,
        'returnForRevision',
    ])->name('projects.tabs.externals.return');

    Route::get('/projects/{project}/history', [ProjectController::class, 'history'])
        ->name('projects.history')
        // der Projekt-Papierkorb öffnet dasselbe Verlaufsfenster
        ->withTrashed()
        ->middleware(CanViewProject::class);

    //ProjectFiles
    Route::post('/projects/{project}/files', [ProjectFileController::class, 'store'])->name('project_files.store');
    Route::post('/project_files/{project_file}', [ProjectFileController::class, 'update'])
        ->name('project_files.update');
    // "Sichtbar in" der Dateiupload-Komponente
    Route::patch('/project_files/{project_file}/visibility', [ProjectFileController::class, 'updateVisibility'])
        ->name('project_files.visibility');
    Route::get('/project_files/{project_file}', [ProjectFileController::class, 'download'])->name('download_file');
    Route::delete('/project_files/{project_file}', [ProjectFileController::class, 'destroy'])
        ->name('project_files.destroy');
    Route::delete('/project_files/{id}/force_delete', [ProjectFileController::class, 'forceDelete']);

    //MoneySourceFiles
    Route::post('/money_sources/{money_source}/files', [MoneySourceFileController::class, 'store'])
        ->name('money_sources_files.store');
    Route::post('/money_sources/{money_source_file}/files/update', [MoneySourceFileController::class, 'update'])
        ->name('money_sources_files.update');
    Route::get('/money_sources/{money_source_file}/files', [MoneySourceFileController::class, 'download'])
        ->name('money_sources_download_file');
    Route::delete(
        '/money_sources/{money_source}/{money_source_file}/files',
        [MoneySourceFileController::class, 'destroy']
    )->name('money_sources_delete_file');

    //Checklists
    Route::post('/checklists', [ChecklistController::class, 'store'])->name('checklists.store');
    Route::post('/checklists/{checklist}/duplicate', [ChecklistController::class, 'duplicate'])
        ->name('checklists.duplicate');
    Route::patch('/checklists/{checklist}', [ChecklistController::class, 'update'])->name('checklists.update');
    Route::delete('/checklists/{checklist}', [ChecklistController::class, 'destroy'])->name('checklist.destroy');

    // route change.task.checklist
    Route::patch('/checklists/{checklist}/change/task/{task}', [TaskController::class, 'changeTaskChecklist'])
        ->name('checklists.change.task');


    //checklist.done.all.tasks
    Route::patch('/checklists/{checklist}/doneOrUndone/all/tasks', [ChecklistController::class, 'doneOrUndoneAllTasks'])
        ->name('checklists.doneOrUndone.all.tasks');

    //ChecklistTemplates
    Route::get('/checklist_templates', [ChecklistTemplateController::class, 'index'])
        ->name('checklist_templates.management');
    Route::get('/checklist_templates/create', [ChecklistTemplateController::class, 'create'])
        ->name('checklist_templates.create');
    Route::get('/checklist_templates/search', [ChecklistTemplateController::class, 'search'])
        ->name('checklist_templates.search');
    Route::post('/checklist_templates', [ChecklistTemplateController::class, 'store'])
        ->name('checklist_templates.store');
    Route::patch('/checklist_templates/{checklist_template}', [ChecklistTemplateController::class, 'update'])
        ->name('checklist_templates.update');
    Route::delete('/checklist_templates/{checklist_template}', [ChecklistTemplateController::class, 'destroy'])
        ->name('checklist_templates.destroy');
    // checklist_templates.duplicate
    Route::post(
        '/checklist_templates/{checklistTemplate}/duplicate',
        [ChecklistTemplateController::class, 'duplicate']
    )
        ->name('checklist_templates.duplicate');

    //LinkListTemplates
    Route::get('/link_list_templates', [LinkListTemplateController::class, 'index'])
        ->name('link_list_templates.index');
    Route::post('/link_list_templates', [LinkListTemplateController::class, 'store'])
        ->name('link_list_templates.store');
    Route::patch('/link_list_templates/{linkListTemplate}', [LinkListTemplateController::class, 'update'])
        ->name('link_list_templates.update');
    Route::delete('/link_list_templates/{linkListTemplate}', [LinkListTemplateController::class, 'destroy'])
        ->name('link_list_templates.destroy');

    //TaskTemplates
    Route::group(['middleware' => 'can:admin checklistTemplates'], function (): void {
        Route::post('/task_templates', [TaskTemplateController::class, 'store'])->name('task_templates.store');
        Route::put('/task_templates/order', [
            TaskTemplateController::class,
            'updateOrder',
        ])->name('task_templates.order');
        Route::patch('/task_templates/{task_template}', [TaskTemplateController::class, 'update'])
            ->name('task_templates.update');
        Route::delete('/task_templates/{task_template}', [TaskTemplateController::class, 'destroy'])
            ->name('task_templates.destroy');
    });



    //Tasks
    Route::get('/tasks/create', [TaskController::class, 'create'])->name('tasks.create');
    Route::get('/tasks/own', [TaskController::class, 'indexOwnTasks'])->name('tasks.own');
    Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::get('/tasks/{task}/edit', [TaskController::class, 'edit']);
    Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::patch('/money_source/tasks/{moneySourceTask}', [MoneySourceTaskController::class, 'markAsDone'])
        ->name('money_source.tasks.update');
    Route::put('/tasks/order', [TaskController::class, 'updateOrder'])->name('tasks.order');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::patch('/tasks/{task}/done', [TaskController::class, 'updateDoneStatus'])->name('tasks.done');

    //Categories
    Route::get('/settings/projects', [CategoryController::class, 'index'])->name('project.settings');
    Route::get('/settings/projects/artist-residencies', [CategoryController::class, 'artistResidencySettings'])
        ->name('project.settings.artist_residencies');
    Route::get('/settings/projects/creation', [CategoryController::class, 'creationSettings'])
        ->name('project.settings.creation');
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::patch('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
    Route::patch('/categories/{category}/restore', [CategoryController::class, 'restore'])
        ->middleware('can:change project settings')->name('categories.restore');
    Route::delete('/categories/{id}/force', [CategoryController::class, 'forceDelete'])
        ->middleware('can:change project settings')->name('categories.force');
    Route::patch('/project/create/settings', [ProjectController::class, 'updateSettings'])
        ->middleware('can:change project settings')
        ->name('project_settings.update');
    Route::patch('/project/artist-residency-settings', [ProjectController::class, 'updateArtistResidencySettings'])
        ->middleware('can:change project settings')
        ->name('project_settings.artist_residency.update');

    //Genres
    Route::post('/genres', [GenreController::class, 'store'])->name('genres.store');
    Route::patch('/genres/{genre}', [GenreController::class, 'update'])->name('genres.update');
    Route::delete('/genres/{genre}', [GenreController::class, 'destroy'])->name('genres.destroy');
    Route::patch('/genres/{genre}/restore', [GenreController::class, 'restore'])
        ->middleware('can:change project settings')->name('genres.restore');
    Route::delete('/genres/{id}/force', [GenreController::class, 'forceDelete'])
        ->middleware('can:change project settings')->name('genres.force');

    //Sectors
    Route::post('/sectors', [SectorController::class, 'store'])->name('sectors.store');
    Route::patch('/sectors/{sector}', [SectorController::class, 'update'])->name('sectors.update');
    Route::delete('/sectors/{sector}', [SectorController::class, 'destroy'])->name('sectors.destroy');
    Route::patch('/sectors/{sector}/restore', [SectorController::class, 'restore'])
        ->middleware('can:change project settings')->name('sectors.restore');
    Route::delete('/sectors/{id}/force', [SectorController::class, 'forceDelete'])
        ->middleware('can:change project settings')->name('sectors.force');

    //Comments
    Route::post('/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::patch('/comments/{comment}', [CommentController::class, 'update']);
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy']);

    //SumComments
    // Budgetzugriff über commentable → Spalte → Tabelle → Projekt
    Route::post('/sum/comments', [SumCommentController::class, 'store'])
        ->middleware(EnsureUserCanAccessProjectBudget::class)->name('sum.comments.store');
    Route::delete('/sum/comments/{comment}', [SumCommentController::class, 'destroy'])
        ->middleware(EnsureUserCanAccessProjectBudget::class)->name('sum.comments.delete');

    //Areas
    Route::get('/areas', [AreaController::class, 'index'])->name('areas.management');
    Route::get('/trashedAreas', [AreaController::class, 'getTrashed'])
        ->middleware('can:can access trash')->name('areas.trashed');
    Route::post('/areas', [AreaController::class, 'store'])->name('areas.store');
    Route::post('/areas/order', [AreaController::class, 'updateOrder'])->name('areas.order');
    Route::post('/areas/{area}/duplicate', [AreaController::class, 'duplicate'])->name('areas.duplicate');
    Route::patch('/areas/{area}', [AreaController::class, 'update'])->name('areas.update');

    //Trash - muss vor /areas/{area} stehen!
    Route::delete('/areas/force-all', [AreaController::class, 'forceDeleteAll'])->name('areas.force.all');
    Route::delete('/areas/{id}/force', [AreaController::class, 'forceDelete'])->name('areas.force');
    Route::patch('/areas/{id}/restore', [AreaController::class, 'restore'])->name('areas.restore');

    Route::delete('/areas/{area}', [AreaController::class, 'destroy']);

    Route::get('/rooms/move', [RoomController::class, 'getMoveRooms'])->name('rooms.move');
    Route::post('/rooms/order/new', [RoomController::class, 'updateOrderNew'])->name('rooms.order.new');

    //Rooms
    // Liste und Sammelaktionen - müssen vor /rooms/{room} stehen!
    Route::get('/rooms/export', [RoomController::class, 'export'])->name('rooms.export');
    Route::post('/rooms/bulk-update', [RoomController::class, 'bulkUpdate'])->name('rooms.bulk-update');
    Route::post('/rooms/bulk-delete', [RoomController::class, 'bulkDestroy'])->name('rooms.bulk-delete');
    Route::post('/rooms', [RoomController::class, 'store'])->name('rooms.store');
    Route::get('/trashedRooms', [RoomController::class, 'getTrashed'])
        ->middleware('can:can access trash')->name('rooms.trashed');
    Route::post('/rooms/{room}/duplicate', [RoomController::class, 'duplicate'])->name('rooms.duplicate');
    Route::get('/rooms/{room}', [RoomController::class, 'show'])
        ->name('rooms.show')->middleware(CanViewRoom::class);
    Route::patch('/rooms/{room}', [RoomController::class, 'update'])->name('rooms.update');
    Route::patch('/rooms/{room}/users', [RoomController::class, 'updateRoomUsers'])->name('room.users.update');
    Route::put('/rooms/order', [RoomController::class, 'updateOrder']);
    //Trash - muss vor /rooms/{room} DELETE stehen!
    Route::delete('/rooms/force-all', [RoomController::class, 'forceDeleteAll'])->name('rooms.force.all');
    Route::delete('/rooms/{id}/force', [RoomController::class, 'forceDelete'])->name('rooms.force');
    Route::patch('/rooms/{id}/restore', [RoomController::class, 'restore'])->name('rooms.restore');

    Route::delete('/rooms/{room}', [RoomController::class, 'destroy']);

    //RoomFiles
    Route::post('/rooms/{room}/files', [RoomFileController::class, 'store'])->name('room_files.store');
    Route::get('/room_files/{room_file}', [RoomFileController::class, 'download'])->name('download_room_file');
    Route::delete('/room_files/{room_file}', [RoomFileController::class, 'destroy']);
    Route::delete('/room_files/{id}/force_delete', [RoomFileController::class, 'forceDelete']);

    //Room Categories (Raumrecht via RoomPolicy::create; der Permission-Name
    // enthält Kommas und ist daher nicht als can:-String nutzbar)
    Route::post('/rooms/categories', [RoomCategoryController::class, 'store'])
        ->can('create', \Artwork\Modules\Room\Models\Room::class)
        ->name('room_categories.store');
    Route::patch('/rooms/categories/{roomCategory}', [RoomCategoryController::class, 'update'])
        ->can('create', \Artwork\Modules\Room\Models\Room::class)
        ->name('room_categories.update');
    Route::delete('/rooms/categories/{roomCategory}', [RoomCategoryController::class, 'destroy'])
        ->can('create', \Artwork\Modules\Room\Models\Room::class)
        ->name('room_categories.destroy');

    //Room Attributes
    Route::post('/rooms/attributes', [RoomAttributeController::class, 'store'])
        ->can('create', \Artwork\Modules\Room\Models\Room::class)
        ->name('room_attribute.store');
    Route::patch('/rooms/attributes/{roomAttribute}', [RoomAttributeController::class, 'update'])
        ->can('create', \Artwork\Modules\Room\Models\Room::class)
        ->name('room_attribute.update');
    Route::delete('/rooms/attributes/{roomAttribute}', [RoomAttributeController::class, 'destroy'])
        ->can('create', \Artwork\Modules\Room\Models\Room::class)
        ->name('room_attribute.destroy');

    //Filters
    Route::get('/filters', [FilterController::class, 'index']);
    Route::post('/filters/{user}', [UserFilterTemplateController::class, 'store'])->name('filter.store');
    Route::delete('/filters/{filter}', [UserFilterTemplateController::class, 'destroy'])->name('filter.destroy');
    Route::post('/filters/{filter}/{user}', [FilterController::class, 'activate'])->name('filter.activate');

    //Shift Filters
    Route::get('/shifts/filters', [ShiftFilterController::class, 'index']);
    Route::post('/shifts/filters', [ShiftFilterController::class, 'store']);
    Route::delete('/shifts/filters/{filter}', [ShiftFilterController::class, 'destroy']);

    //Event Views
    Route::get('/calendar/view', [EventController::class, 'viewEventIndex'])->name('events');
    Route::get('/dashboard/redirect/calendar/{event}', [EventController::class, 'redirectToCalendar'])
        ->name('dashboard.redirect-to-calendar');
    Route::get('/calendar/redirect/day/{day}', [EventController::class, 'redirectToCalendarByDay'])
        ->name('calendar.redirect-by-day');
    Route::get('/response/all/events', [EventController::class, 'allEventsAPI'])->name('events.all');
    Route::get('/ticketing/calendar-summary', [TicketingCalendarController::class, 'summary'])
        ->name('ticketing.calendar-summary');
    Route::get('/ticketing/open', [TicketingCalendarController::class, 'open'])->name('ticketing.open');
    Route::get('/ticketing/events/{event}/sales', [TicketingCalendarController::class, 'sales'])
        ->name('ticketing.sales');
    Route::get('/ticketing/move-check', [TicketingCalendarController::class, 'moveCheck'])
        ->name('ticketing.move-check');
    Route::post('/ticketing/events/{event}/check-ins', [TicketingDoorController::class, 'checkIn'])
        ->name('ticketing.door.check-in');
    Route::post('/ticketing/events/{event}/check-ins/revert', [TicketingDoorController::class, 'revert'])
        ->name('ticketing.door.revert');
    Route::get('/ticketing/events/{event}/passes', [TicketingDoorController::class, 'passes'])
        ->name('ticketing.door.passes');
    Route::post('/ticketing/events/{event}/pass-admissions', [TicketingDoorController::class, 'admit'])
        ->name('ticketing.door.admit');
    Route::group([
        'prefix' => 'artwork-tickets',
        'middleware' => 'can:' . PermissionEnum::TICKETING_VIEW_SALES->value,
    ], function (): void {
        Route::get('/sales', [TicketingSectionController::class, 'sales'])->name('ticketing.section.sales');
        Route::get('/passes', [TicketingSectionController::class, 'passes'])->name('ticketing.section.passes');
        Route::get('/holdings', [TicketingSectionController::class, 'holdings'])->name('ticketing.section.holdings');
        Route::get('/passes/{pass}', [TicketingSectionController::class, 'pass'])
            ->whereUuid('pass')->name('ticketing.section.pass');
        Route::group(['middleware' => 'can:' . PermissionEnum::TICKETING_MANAGE_PASSES->value], function (): void {
            Route::post('/passes/{pass}/commands', [TicketingSectionController::class, 'correctPass'])
                ->whereUuid('pass')->name('ticketing.section.pass.correct');
            Route::post('/subscriptions/{subscription}/commands', [TicketingSectionController::class, 'changeSubscription'])
                ->whereUuid('subscription')->name('ticketing.section.subscription.change');
        });
    });
    Route::get('/response/all/shift-plan-events', [
        EventController::class,
        'shiftPlanEventAPI',
    ])->name('shift.plan.all')->can('can view shift plan');
    Route::get('/response/shift-plan-meta', [EventController::class, 'shiftPlanMetaAPI'])
        ->name('shift.plan.meta')
        ->can('can view shift plan');
    Route::get('/response/shift-plan-room', [EventController::class, 'shiftPlanRoomAPI'])
        ->name('shift.plan.room')
        ->can('can view shift plan');
    Route::get('/response/shift-plan-rooms', [
        EventController::class,
        'shiftPlanRoomsBatchAPI',
    ])->name('shift.plan.rooms.batch')->can('can view shift plan');
    Route::get('/calendar/room/events', [EventController::class, 'getEventsForRoomsByDaysAndProject'])
        ->name('events.for-rooms-by-days-and-project');
    // Tagesbemerkungen: Upsert pro Datum (leerer Text löscht); Feature-Check im Controller
    Route::put('/day-remarks/{date}', [DayRemarkController::class, 'upsert'])
        ->middleware('can:can edit day remarks')
        ->name('day-remarks.upsert');
    Route::get('/events/requests', function () {
        return redirect()->route('event-verifications.index');
    })->name('events.requests');
    Route::get('/trashedEvents', [EventController::class, 'getTrashed'])
        ->middleware('can:can access trash')->name('events.trashed');
    // Papierkorb "Schichten": eigenständige Schichten (Dienstplanung + Gewerks-Scoping im Controller/Service)
    Route::get('/trashedShifts', [ShiftTrashController::class, 'index'])
        ->middleware('can:can access trash')->name('shifts.trashed');
    Route::patch('/trashedShifts/{shiftId}/restore', [ShiftTrashController::class, 'restore'])
        ->middleware('can:can access trash')->whereNumber('shiftId')->name('shifts.trashed.restore');
    Route::delete('/trashedShifts/{shiftId}/force', [ShiftTrashController::class, 'forceDelete'])
        ->middleware('can:can access trash')->whereNumber('shiftId')->name('shifts.trashed.force');
    Route::delete('/trashedShifts/force-all', [ShiftTrashController::class, 'forceDeleteAll'])
        ->middleware('can:can access trash')->name('shifts.trashed.force-all');

    // Terminketten (Prozessbaukasten): liefern nur Vorschläge, angelegt wird über events.store
    Route::post(
        '/event-chains/match',
        [\Artwork\Modules\Process\Http\Controllers\EventChainController::class, 'match']
    )->name('event-chains.match');
    Route::post(
        '/event-chains/step',
        [\Artwork\Modules\Process\Http\Controllers\EventChainController::class, 'step']
    )->name('event-chains.step');
    Route::post(
        '/event-chains/preview',
        [\Artwork\Modules\Process\Http\Controllers\EventChainController::class, 'preview']
    )->name('event-chains.preview');
    Route::post(
        '/event-chains/start/{event}',
        [\Artwork\Modules\Process\Http\Controllers\EventChainController::class, 'start']
    )->name('event-chains.start');
    Route::post(
        '/event-chains/shift-preview/{event}',
        [\Artwork\Modules\Process\Http\Controllers\EventChainController::class, 'shiftPreview']
    )->name('event-chains.shift-preview');
    Route::post('/event-chains/shift/{event}', [EventController::class, 'shiftChainEvents'])
        ->name('event-chains.shift');
    Route::get(
        '/event-chains/event/{event}',
        [\Artwork\Modules\Process\Http\Controllers\EventChainController::class, 'event']
    )->name('event-chains.event');

    // Event Api
    Route::post('/events', [EventController::class, 'storeEvent'])->name('events.store');
    Route::put('/events/bulk-accept', [EventController::class, 'bulkAcceptEvents'])->name('events.bulk-accept');
    Route::put('/events/bulk-decline', [EventController::class, 'bulkDeclineEvents'])->name('events.bulk-decline');
    Route::put('/events/{event}', [EventController::class, 'updateEvent'])->name('events.update');
    Route::patch('/events/{event}/description', [EventController::class, 'updateDescription'])
        ->name('event.update.description');
    // Beschreibung haengt nicht mehr an jedem Termin des Kalender-Payloads,
    // das Termin-Modal laedt sie beim Oeffnen nach.
    Route::get('/events/{event}/description', [EventController::class, 'showDescription'])
        ->name('events.description');
    // Vor /events/{event}/convert-to-planning: "bulk" würde sonst als {event} gebunden (404)
    Route::post('/events/bulk/convert-to-planning', [EventController::class, 'bulkConvertToPlanning'])
        ->name('events.bulk.convert-to-planning');
    Route::post('/events/{event}/convert-to-planning', [EventController::class, 'convertToPlanning'])
        ->name('events.convertToPlanning');
    Route::patch('/events/{event}/single/bulk', [EventController::class, 'updateSingleBulkEvent'])
        ->name('event.update.single.bulk');
    Route::post('/events/{project}/single/bulk/create', [EventController::class, 'createSingleBulkEvent'])
        ->name('event.store.bulk.single');

    // events.bulk-multi-edit
    Route::post('/events/bulk/multi/edit', [EventController::class, 'bulkMultiEditEvent'])
        ->name('events.bulk-multi-edit');

    // Kalender-Multi-Edit: Termin in mehreren Tag×Raum-Zellen anlegen / Termine in Zellen duplizieren
    Route::post('/events/multi-cell/create', [EventController::class, 'createEventsInCells'])
        ->name('events.multi-cell.create');
    Route::post('/events/multi-cell/duplicate', [EventController::class, 'duplicateEventsToCells'])
        ->name('events.multi-cell.duplicate');
    Route::post('/events/multi-cell/move', [EventController::class, 'moveEventsToCell'])
        ->name('events.multi-cell.move');
    // Tagesansicht: Termin per Drag & Drop auf andere Uhrzeit, anderen Tag oder Raum ziehen
    Route::patch('/events/{event}/daily-view/move', [EventController::class, 'moveInDailyView'])
        ->name('events.daily-view.move');

    // event.bulk.delete
    Route::delete('/events/bulk/delete', [EventController::class, 'bulkDeleteEvent'])
        ->name('event.bulk.multi-edit.delete');

    //Trash - muss vor /events/{event} stehen!
    Route::delete('/events/force-all', [EventController::class, 'forceDeleteAll'])
        ->middleware('can:can access trash')->name('events.force.all');
    Route::delete('/events/{id}/force', [EventController::class, 'forceDelete'])
        ->middleware('can:can access trash')->name('events.force');
    Route::patch('/events/{id}/restore', [EventController::class, 'restore'])
        ->middleware('can:can access trash')->name('events.restore');

    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.delete');
    Route::delete('/events/{event}/bulk', [EventController::class, 'destroyWithoutReturn'])->name('event.bulk.delete');
    Route::post('/events/{event}/by/notification', [EventController::class, 'destroyByNotification'])
        ->name('events.delete.by.notification');
    Route::delete('/events/{event}/shifts', [EventController::class, 'destroyShifts'])->name('events.shifts.delete');

    Route::post('/event/requests/bulk-answer', [EventController::class, 'answerRoomRequests'])
        ->name('events.requests.bulk-answer');
    Route::put('/event/requests/{event}/accept', [EventController::class, 'acceptEvent'])->name('events.accept');
    Route::put('/event/requests/{event}/decline', [EventController::class, 'declineEvent'])->name('events.decline');
    Route::delete('/events/{event}/series', [
        EventController::class,
        'destroySeriesEvents',
    ])->name('events.series.delete');
    Route::patch('/events/{event}/series', [
        EventController::class,
        'updateSeriesEvents',
    ])->name('events.series.update');
    // Wiederholungstermine: Vorbelegung + Serien-Tab, Vorschau beim Anlegen, Warnung vor Turnus-Wechsel,
    // Termin lösen / Serie beenden, Serie aus dem Papierkorb holen (KONZEPT_Wiederholungstermine.md)
    Route::post('/events/series/preview', [EventSeriesController::class, 'preview'])
        ->name('events.series.preview');
    Route::patch('/events/series/{series}/restore', [EventSeriesController::class, 'restore'])
        ->middleware('can:can access trash')
        ->name('events.series.restore');
    Route::get('/events/{event}/series', [EventSeriesController::class, 'show'])
        ->name('events.series.show');
    Route::post('/events/{event}/series/impact', [EventSeriesController::class, 'impact'])
        ->name('events.series.impact');
    Route::post('/events/{event}/series/detach', [EventSeriesController::class, 'detach'])
        ->name('events.series.detach');
    Route::post('/event/answer/{event}', [EventController::class, 'answerOnEvent'])->name('event.answer');
    Route::get('/events/{event}/timelines', [EventController::class, 'getTimelines'])->name('events.timelines');

    //Shifts
    Route::get('/shifts/view', [EventController::class, 'viewShiftPlan'])
        ->name('shifts.plan')
        ->can('can view shift plan');

    Route::get('/shifts/list-view', [EventController::class, 'viewShiftPlanListView'])
        ->name('shifts.plan.list-view')
        ->can('can view shift plan');

    // Weitere Tagesblöcke der Listenansicht (erster Block kommt mit der Seite)
    Route::get('/shifts/list-view/days', [EventController::class, 'shiftPlanListViewDays'])
        ->name('shifts.plan.list-view.days')
        ->can('can view shift plan');

    // Wochenstatus: Gewerke × KW (Festschreibung, Anfragen, Änderungen, Verstöße, Besetzung, Frist)
    Route::get('/shifts/week-status', [
        \Artwork\Modules\Shift\Http\Controllers\ShiftWeekStatusController::class,
        'index',
    ])
        ->name('shifts.week-status')
        ->can('can view shift plan');

    Route::get('/shifts/workers', [EventController::class, 'getShiftPlanWorkers'])
        ->name('shifts.workers')
        ->can('can view shift plan');

    Route::get('/shifts/worker-single', [EventController::class, 'getShiftPlanWorkerSingle'])
        ->name('shifts.worker.single')
        ->can('can view shift plan');

    Route::get('/shifts/crafts', [EventController::class, 'getShiftPlanCrafts'])
        ->name('shifts.crafts')
        ->can('can view shift plan');

    Route::get('/shifts/export/work-time-overview', WorkTimeOverviewExportController::class)
        ->name('shifts.export.work-time-overview')
        ->can('can view shift plan');

    Route::get('/shifts/export/craft-distribution', CraftDistributionExportController::class)
        ->name('shifts.export.craft-distribution')
        ->can('can view shift plan')
        // Export enthält namentliche Stunden einzelner Personen — gleiches Gating wie
        // WorkingHourService/EventController (Stunden anderer nur mit dieser Permission)
        ->can('can view shift worker hours');

    Route::post('/shift/delete/calendar/cell', [ShiftController::class, 'deleteCalendarCell'])
        ->name('multi-edit.calendar.cell.delete')
        ->can('can plan shifts');

    Route::group(['prefix' => 'shift-plan', 'middleware' => 'can:can plan shifts'], function (): void {
        // POST event.shift.store.without.event
        Route::post('/event/shift/store/without/event', [ShiftController::class, 'storeShiftWithoutEvent'])
            ->name('event.shift.store.without.event');


        // POST:: shifts.updateIndividualShiftTime
        Route::post('/update/individual/shift/time', [ShiftController::class, 'updateIndividualShiftTime'])
            ->name('shifts.updateIndividualShiftTime');
    });

    // Eigene Schichtnotiz dürfen auch Personen ohne Planungsrecht bearbeiten — die Prüfung
    // (eigene Zuweisung ODER Planungsrecht + Gewerk) liegt im Controller
    Route::post('/shift-plan/update/short/description', [ShiftController::class, 'updateShortDescription'])
        ->name('shifts.updateShortDescription');

    // Bewusst OHNE 'can plan shifts': eingeplante Personen bestätigen ihre
    // eigene Zuweisung selbst; Proxy-Erfassung wird im Controller autorisiert.
    Route::patch('/shift-workers/{shiftWorker}/confirmation', [ShiftWorkerConfirmationController::class, 'update'])
        ->name('shift-worker.confirmation.update');


    Route::get('/shifts/presets', [ShiftPresetController::class, 'index'])
        ->middleware('shift-settings-area:shift-templates,view')
        ->name('shifts.presets');
    Route::post('/shift/{shiftPreset}/preset/store', [PresetShiftController::class, 'store'])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('shift.preset.store');
    Route::post('/shifts/commit', [EventController::class, 'commitShifts'])
        ->name('shifts.commit')
        ->can('can commit shifts');
    Route::post('/shifts/{shift}/commit/change', [EventController::class, 'changeCommitShifts'])
        ->name('shift.change.commit.status')
        ->can('can commit shifts');

    // patch shifts.qualifications.add
    Route::patch('/shifts/{shift}/qualifications/add', [ShiftQualificationController::class, 'updateValue'])
        ->name('shifts.qualifications.add')
        ->can('can plan shifts');

    // Überbuchungsplätze (nur bei aktivierter Überbuchung in den Schichteinstellungen)
    Route::patch('/shifts/{shift}/qualifications/overbook/increase', [
        ShiftQualificationController::class,
        'increaseOverbookedValue',
    ])
        ->name('shifts.qualifications.overbook.increase')
        ->can('can plan shifts');
    Route::patch('/shifts/{shift}/qualifications/overbook/decrease', [
        ShiftQualificationController::class,
        'decreaseOverbookedValue',
    ])
        ->name('shifts.qualifications.overbook.decrease')
        ->can('can plan shifts');

    // shift.plan.user.cell.update
    Route::post('/shiftplan/user/cell/update', [ShiftController::class, 'updateUserCell'])
        ->name('shift.plan.user.cell.update')
        ->can('can plan shifts');

    // multi-edit.cell.delete
    Route::post('/shiftplan/multi/edit/cell/delete', [ShiftController::class, 'deleteMultiEditCell'])
        ->name('multi-edit.cell.delete')
        ->can('can plan shifts');

    // event.shift.store.multi.add
    Route::post('/event/shift/store/multi/add', [ShiftController::class, 'storeShiftMultiAdd'])
        ->name('event.shift.store.multi.add')
        ->can('can plan shifts');



    Route::group(['prefix' => 'settings'], function (): void {
        Route::get('/event_types', [EventTypeController::class, 'index'])
            ->name('event_types.management')
            ->can('change event settings');
        Route::get('/event_types/bi-tags', [EventTypeController::class, 'biTags'])
            ->name('event_types.bi_tags')
            ->can('change event settings');
        Route::patch('/event_types/reorder', [EventTypeController::class, 'reorder'])
            ->name('event_types.reorder')
            ->can('change event settings');
        // Feiertagsseite: Termin-Einstellungen ODER Dienstplanung (read-only + Sondertag-Häkchen);
        // Spatie-"permission"-Middleware = ODER-Verknüpfung, geht über canAny() (Admin via Gate::before)
        Route::get('/holiday', [HolidayController::class, 'index'])
            ->middleware('permission:change event settings|can plan shifts')
            ->name('holiday.management');
        // Nur das Sondertag-Flag (Dienstplaner:innen); Anlegen/Bearbeiten/Löschen bleiben bei "change event settings"
        Route::patch('/holiday/{holiday}/special-day', [HolidayController::class, 'updateTreatAsSpecialDay'])
            ->can('can plan shifts')
            ->name('holiday.special-day.update');
        Route::post('/holiday/api', [HolidayController::class, 'create'])
            ->can('change event settings')
            ->name('holiday.api.call');
        Route::post('/holiday/api/preview', [HolidayController::class, 'previewImport'])
            ->can('change event settings')
            ->name('holiday.api.preview');
        Route::post('/holiday/store', [HolidayController::class, 'store'])
            ->can('change event settings')
            ->name('holiday.store');
        Route::delete('/holiday/{holiday}', [HolidayController::class, 'destroy'])
            ->can('change event settings')
            ->name('holiday.delete');
        Route::patch('/holiday/{holiday}', [HolidayController::class, 'update'])
            ->can('change event settings')
            ->name('holiday.update');
        Route::post('/holiday/batch-update', [HolidayController::class, 'batchUpdateTreatAsSpecialDay'])
            ->can('change event settings')
            ->name('holiday.batch-update');


        Route::group(['prefix' => 'event-status', 'middleware' => 'can:change event settings'], function (): void {
            Route::get('/', [EventStatusController::class, 'index'])
                ->name('event_status.management');

            // event_status.update_settings
            Route::patch('/update/settings', [EventStatusController::class, 'updateSettings'])
                ->name('event_status.update_settings');

            // event_status.reorder
            Route::patch('/reorder', [EventStatusController::class, 'reorder'])
                ->name('event_status.reorder');

            // event_status.store
            Route::post('/create', [EventStatusController::class, 'store'])
                ->name('event_status.store');

            // event_status.set_default
            Route::patch('/{eventStatus}/default', [EventStatusController::class, 'setDefault'])
                ->name('event_status.set_default');

            //event_status.update
            Route::patch('/{eventStatus}', [EventStatusController::class, 'update'])
                ->name('event_status.update');

            //event_status.delete
            Route::delete('/{eventStatus}', [EventStatusController::class, 'destroy'])
                ->name('event_status.delete');
        });

        Route::group(['prefix' => 'event_properties', 'middleware' => 'can:change event settings'], function (): void {
            Route::get('/', [EventPropertyController::class, 'index'])
                ->name('event_settings.event_properties.index');
            Route::post('/', [EventPropertyController::class, 'store'])
                ->name('event_settings.event_properties.store');
            Route::patch('/reorder', [EventPropertyController::class, 'reorder'])
                ->name('event_settings.event_properties.reorder');
            Route::patch('/{eventProperty}', [EventPropertyController::class, 'update'])
                ->name('event_settings.event_properties.update');
            Route::delete('/{eventProperty}', [EventPropertyController::class, 'destroy'])
                ->name('event_settings.event_properties.delete');
        });
    });

    //EventTypes

    Route::group(['middleware' => 'can:change event settings'], function (): void {
        Route::post('/event_types', [EventTypeController::class, 'store'])->name('event_types.store');
        Route::patch('/event_types/{event_type}', [EventTypeController::class, 'update'])->name('event_types.update');
        Route::delete('/event_types/{event_type}', [
            EventTypeController::class,
            'destroy',
        ])->name('event_types.destroy');
    });

    // notification
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/today', [NotificationController::class, 'todayPaginated'])
        ->name('notifications.today');
    Route::get('/notifications/list', [NotificationController::class, 'list'])
        ->name('notifications.list');
    Route::post('/collision/room', [RoomController::class, 'collisionsCount'])->name('collisions.room');
    Route::get('/collision/room/{room}/events', [RoomController::class, 'collisionEvents'])
        ->name('collisions.room.events');
    Route::patch('/notifications', [NotificationController::class, 'setReadAt'])->name('notifications.setReadAt');
    Route::patch('/notifications/all', [NotificationController::class, 'setOnReadAll'])
        ->name('notifications.setReadAtAll');
    Route::patch('/user/settings/bulk', [NotificationController::class, 'bulkUpdate'])->name('notifications.settings.bulk');
    Route::post('/user/settings/reset', [NotificationController::class, 'resetSettings'])
        ->name('notifications.settings.reset');
    Route::patch('/user/settings/{setting}', [NotificationController::class, 'updateSetting'])
        ->name('notifications.settings');
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->name('notifications.delete');
    Route::post('/notifications/{notificationKey}', [EventController::class, 'deleteOldNotifications'])
        ->name('event.notification.delete');

    //globalNotification
    Route::put('/globalNotification/create', [GlobalNotificationController::class, 'store'])
        ->middleware('can:change system notification')
        ->name('global_notification.store');
    Route::put('/globalNotification/{globalNotification}', [GlobalNotificationController::class, 'update'])
        ->middleware('can:change system notification')
        ->name('global_notification.update');
    Route::delete('/globalNotification/{globalNotification}', [GlobalNotificationController::class, 'destroy'])
        ->middleware('can:change system notification')
        ->name('global_notification.destroy');

    // Money Sources
    Route::get('/settings/money_sources', [MoneySourceController::class, 'showSettings'])
        ->middleware('can:change money source settings')
        ->name('money_sources.settings');
    Route::get('/money_sources/search/money_source', [MoneySourceController::class, 'search'])
        ->name('money_sources.search');
    Route::patch('/money_sources/{moneySource}', [MoneySourceController::class, 'update'])
        ->name('money_sources.update');
    Route::patch('/money_sources/{moneySource}/users', [MoneySourceController::class, 'updateUsers'])
        ->name('money_sources.update_users');
    Route::patch('/money_sources/{moneySource}/projects', [MoneySourceController::class, 'updateProjects'])
        ->name('money_sources.update_projects');
    Route::post('/money_sources', [MoneySourceController::class, 'store'])->name('money_sources.store');
    Route::post('/money_sources/{moneySource}/duplicate', [MoneySourceController::class, 'duplicate'])
        ->name('money_sources.duplicate');
    Route::post('/money_sources/{moneySource}/pin', [MoneySourceController::class, 'pin'])->name('money_sources.pin');
    Route::delete('/money_sources/{moneySource}', [MoneySourceController::class, 'destroy'])
        ->name('money_sources.destroy');
    Route::post('/money_sources/{moneySource}/categories', [MoneySourceController::class, 'syncCategories'])
        ->name('money_sources.categories.sync');

    // MoneySourceCategories
    Route::post('/money_source/categories', [MoneySourceCategoryController::class, 'store'])
        ->middleware('can:change money source settings')
        ->name('money_source_categories.store');
    Route::patch('/money_source/categories/{moneySourceCategory}', [MoneySourceCategoryController::class, 'update'])
        ->middleware('can:change money source settings')
        ->name('money_source_categories.update');
    Route::delete('/money_source/categories/{moneySourceCategory}', [MoneySourceCategoryController::class, 'destroy'])
        ->middleware('can:change money source settings')
        ->name('money_source_categories.destroy');

    // MoneySourceReminder
    Route::resource('money_source.reminder', MoneySourceReminderController::class)->only('store');

    //Contracts
    Route::get('/contracts/view', [ContractController::class, 'index'])->name('contracts.index');
    Route::post('/projects/{project}/contracts', [ContractController::class, 'store'])->name('contracts.store');
    Route::get('/contracts/{contract}/download', [ContractController::class, 'download'])->name('contracts.download');
    Route::get('/contracts/{contract}/details', [ContractController::class, 'details'])->name('contracts.details');
    Route::get('/contracts/{contract}/preview', [ContractController::class, 'preview'])->name('contracts.preview');
    Route::post('/contracts/bulk-delete', [ContractController::class, 'bulkDestroy'])->name('contracts.bulk-delete');
    Route::get('/contracts/export/excel', [ContractController::class, 'export'])->name('contracts.export');
    Route::patch('/contracts/{contract}', [ContractController::class, 'update'])->name('contracts.update');
    Route::delete('/contracts/{contract}', [ContractController::class, 'destroy'])->name('contract.delete');
    Route::post('/contracts/{contract}/duplicate', [ContractController::class, 'duplicate'])
        ->name('contracts.duplicate');
    Route::post('/contract', [ContractController::class, 'storeFile'])->name('contracts.store.file');
    Route::post('/contracts/filter/save', [ContractController::class, 'saveFilter'])->name('contracts.filter.save');

    //ContractModules
    Route::post('/contract_modules/store', [ContractModuleController::class, 'store'])->name('contracts.module.store');
    Route::get('/contract_modules/{module}/download', [ContractModuleController::class, 'download'])
        ->name('contracts.module.download');
    Route::delete('/contract_modules/{module}', [ContractModuleController::class, 'destroy']);

    //DocumentRequests
    Route::get('/document-requests', [DocumentRequestController::class, 'index'])->name('document-requests.index');
    Route::post('/document-requests', [DocumentRequestController::class, 'store'])
        ->middleware('can:can create document requests')
        ->name('document-requests.store');
    Route::patch('/document-requests/{documentRequest}', [DocumentRequestController::class, 'update'])
        ->middleware('can:can edit document requests')
        ->name('document-requests.update');
    Route::delete('/document-requests/{documentRequest}', [DocumentRequestController::class, 'destroy'])
        ->middleware('can:can edit document requests')
        ->name('document-requests.destroy');
    Route::post('/document-requests/{documentRequest}/link-contract', [
        DocumentRequestController::class,
        'linkContract',
    ])
        ->middleware('can:can edit document requests')
        ->name('document-requests.link-contract');
    Route::get('/document-requests/{documentRequest}/crm-contact', [
        DocumentRequestController::class,
        'getCrmContactData',
    ])
        ->name('document-requests.crm-contact');

    //MoneySourceTasks
    Route::patch('money_source/task/{moneySourceTask}/done', [MoneySourceTaskController::class, 'markAsDone'])
        ->name('money_source.task.done');
    Route::patch('money_source/task/{moneySourceTask}/undone', [MoneySourceTaskController::class, 'markAsUnDone'])
        ->name('money_source.task.undone');
    Route::post('/money_source/task', [MoneySourceTaskController::class, 'store'])->name('money_source.task.add');
    Route::get('/money_source/task', [MoneySourceTaskController::class, 'index'])->name('money_source.task.index');
    Route::delete('money_source/task/{moneySourceTask}', [MoneySourceTaskController::class, 'destroy'])
        ->name('money_source.task.destroy');
    Route::delete('/user/{user}/calendar/filter/reset', [UserCalendarFilterController::class, 'reset'])
        ->name('reset.user.calendar.filter');
    Route::delete('/user/{user}/calendar/shift/filter/reset', [UserShiftCalendarFilterController::class, 'reset'])
        ->name('reset.user.shift.calendar.filter');
    Route::patch('/user/{user}/calendar/filter/update', [UserFilterController::class, 'update'])
        ->name('update.user.calendar.filter');
    // Schichtplan-Personenfilter "nur Personen mit offenen Regelverstößen" (user_filters-Flag, eigener
    // Endpunkt, damit die übrigen Filterwerte unberührt bleiben)
    Route::patch('/user/{user}/calendar/filter/open-violations', [
        UserFilterController::class,
        'updateOpenViolationsFilter',
    ])
        ->name('update.user.calendar.filter.open-violations');
    // Schichtplan-Personenfilter "Freelancer einbinden" (user_filters-Flag, Wochenansicht)
    Route::patch('/user/{user}/calendar/filter/show-freelancers', [
        UserFilterController::class,
        'updateShowFreelancersFilter',
    ])
        ->name('update.user.calendar.filter.show-freelancers');
    Route::patch('/user/{user}/shift/calendar/filter/update', [UserShiftCalendarFilterController::class, 'update'])
        ->name('update.user.shift.calendar.filter');
    Route::patch('/user/{user}/calendar/filter/date/update', [UserCalendarFilterController::class, 'updateDates'])
        ->name('update.user.calendar.filter.dates');
    Route::patch(
        '/user/{user}/calendar/filter/single/update/calendar',
        [UserCalendarFilterController::class, 'singleValueUpdate']
    )->name('user.calendar.filter.single.value.update');
    Route::patch(
        '/user/{user}/calendar/filter/single/update/shift',
        [UserShiftCalendarFilterController::class, 'singleValueUpdate']
    )->name('user.shift.calendar.filter.single.value.update');
    Route::patch(
        '/user/{user}/shift/calendar/filter/date/update',
        [UserShiftCalendarFilterController::class, 'updateDates']
    )->name('update.user.shift.calendar.filter.dates');
    Route::patch(
        '/user/{user}/shift-list-view/filter/dates',
        [UserShiftCalendarFilterController::class, 'updateListViewDates']
    )->name('update.user.shift-list-view.filter.dates');
    Route::patch(
        '/user/{user}/shift-list-view/settings',
        [EventController::class, 'updateShiftListViewSettings']
    )->name('user.shift_list_view_settings.update');
    Route::patch(
        '/user/{user}/worker/shift-plan/filters/update',
        [UserShiftCalendarFilterController::class, 'updateUserWorkerShiftPlanFilters']
    )->name('update.user.worker.shift-plan.filters.update');
    Route::patch(
        '/user/{user}/inventory/article-plan/filters/update',
        [UserShiftCalendarFilterController::class, 'updateInventoryArticlePlanFilters']
    )->name('update.user.inventory.article-plan.filters.update');

    // Ref 1.18: persist planning view settings (only-planned toggle + collapse state)
    Route::patch(
        '/user/{user}/inventory/article-plan/view-settings/update',
        [UserShiftCalendarFilterController::class, 'updateInventoryArticlePlanViewSettings']
    )->name('update.user.inventory.article-plan.view-settings.update');

    //user.update.zoom_factor
    Route::patch('/user/{user}/update/zoom_factor', [UserController::class, 'updateZoomFactor'])
        ->name('user.update.zoom_factor');

    // Schichtplan-Spaltenzoom (eigener Faktor in user_shift_plan_settings)
    Route::patch('/user/{user}/update/shift-plan-zoom-factor', [UserController::class, 'updateShiftPlanZoomFactor'])
        ->name('user.update.shift_plan_zoom_factor');

    // user.update.at_a_glance
    Route::patch('/user/{user}/update/at_a_glance', [UserController::class, 'updateAtAGlance'])
        ->name('user.update.at_a_glance');

    Route::patch('/user/{user}/update/bulk/sort_id', [UserController::class, 'updateBulkSortId'])
        ->name('user.update_bulk_sort_id');

    // user.update.daily_view
    Route::patch('/user/{user}/update/daily_view', [UserController::class, 'updateDailyView'])
        ->name('user.update.daily_view');

    Route::patch('/user/{user}/update/bulk-column-size', [UserController::class, 'updateBulkColumnSize'])
        ->name('user.bulk-column-size.update');

    Route::patch('/user/{user}/update/bulk/show-description', [UserController::class, 'updateShowDescriptionInBulk'])
        ->name('user.update.show_description_in_bulk');

    Route::patch(
        '/user/{user}/update/bulk/group-event-chains',
        [UserController::class, 'updateGroupEventChainsInBulk']
    )->name('user.update.group_event_chains_in_bulk');

    Route::patch(
        '/user/{user}/update/shift-period-on-start-date-change',
        [UserController::class, 'updateShiftPeriodOnStartDateChange']
    )->name('user.update.shift_period_on_start_date_change');

    Route::patch(
        '/user/{user}/update/budget-account-display',
        [UserController::class, 'updateBudgetAccountDisplay']
    )->name('user.update.budget_account_display');

    Route::resource(
        'user.commentedBudgetItemsSettings',
        UserCommentedBudgetItemsSettingController::class
    )->only(['store', 'update']);

    Route::group(['prefix' => 'timeline-preset'], function (): void {
        //shifts.timeline-presets.index
        Route::get('/', [TimelinePresetController::class, 'index'])
            ->middleware('permission:can plan shifts|change event settings|shift.settings_view_edit')
            ->name('shifts.timeline-presets.index');

        // Dienstplanung ODER Termin-Einstellungen ODER Schichteinstellungen (Spatie-Middleware = ODER)
        // post: timeline-presets.store
        Route::post('/store', [TimelinePresetController::class, 'store'])
            ->middleware('permission:can plan shifts|change event settings|shift.settings_view_edit')
            ->name('timeline-presets.store');

        // patch timeline-presets.update
        Route::patch('/{shiftPresetTimeline}', [TimelinePresetController::class, 'update'])
            ->middleware('permission:can plan shifts|change event settings|shift.settings_view_edit')
            ->name('timeline-presets.update');

        // POST: timeline-preset.copy
        Route::post('/{shiftPresetTimeline}/duplicate', [TimelinePresetController::class, 'duplicate'])
            ->middleware('permission:can plan shifts|change event settings|shift.settings_view_edit')
            ->name('timeline-preset.duplicate');

        // delete timeline-preset.destroy
        Route::delete('/{shiftPresetTimeline}', [TimelinePresetController::class, 'destroy'])
            ->middleware('permission:can plan shifts|change event settings|shift.settings_view_edit')
            ->name('timeline-preset.destroy');

        // timeline-preset.time.delete
        Route::delete('/{presetTimelineTime}/time/destroy', [PresetTimelineTimeController::class, 'destroy'])
            ->middleware('permission:can plan shifts|change event settings|shift.settings_view_edit')
            ->name('timeline-preset.time.destroy');

        // post timeline-preset.import
        Route::post('/import/{event}/{shiftPresetTimeline}', [EventTimelineController::class, 'importPreset'])
            ->name('timeline-preset.import');

        // Vorlage aus dem Ablaufplan eines Termins: gleiche Gate wie das Bearbeiten des
        // Ablaufplans selbst (EventPolicy::editTimeline) — die Einstellungsrechte gelten
        // nur für die Vorlagenverwaltung in den Einstellungen.
        Route::post('/{event}/timeline-preset/store', [EventTimelineController::class, 'storePresetFromEvent'])
            ->name('timeline-preset.store.form.event');
    });

    // Project Routes
    Route::group(['prefix' => 'project'], function (): void {

        Route::group(['prefix' => 'artist-residencies'], function (): void {
            // store
            Route::post(
                '/{project}/contract-partners',
                [ArtistResidencyContractPartnerController::class, 'store']
            )->name('artist-residencies.contract-partners.store');
            Route::delete(
                '/{project}/contract-partners/{crmContact}',
                [ArtistResidencyContractPartnerController::class, 'destroy']
            )->name('artist-residencies.contract-partners.destroy');
            Route::post('/{project}/artist-residencies', [ArtistResidencyController::class, 'store'])
                ->middleware(CanViewProject::class)
                ->name('artist-residencies.store');

            // patch
            Route::patch('/{artistResidency}', [ArtistResidencyController::class, 'update'])
                ->name('artist-residencies.update');

            // artist_residencies.duplicate
            Route::post('/{artistResidency}/duplicate', [ArtistResidencyController::class, 'duplicate'])
                ->name('artist_residencies.duplicate');
            //artist_residencies.destroy
            Route::delete('/{artistResidency}', [ArtistResidencyController::class, 'destroy'])
                ->name('artist-residency.destroy');

            // artist-residencies.update-name (inline name edit for non-DB artists)
            Route::patch('/{artistResidency}/update-name', [ArtistResidencyController::class, 'updateName'])
                ->name('artist-residencies.update-name');

            //artist-residencies.export-pdf
            Route::post('/{project}/{language}/export-pdf', [ArtistResidencyController::class, 'exportPdf'])
                ->middleware([
                    CanViewProject::class,
                    EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::ARTIST_RESIDENCIES),
                ])
                ->name('artist-residencies.export-pdf');
            //artist-residencies.export-excel
            Route::get('/{project}/{language}/export-excel', [ArtistResidencyController::class, 'exportExcel'])
                ->middleware([
                    CanViewProject::class,
                    EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::ARTIST_RESIDENCIES),
                ])
                ->name('artist-residencies.export-excel');

            //artist-residencies.export-per-diem-pdf
            Route::post('/{project}/{language}/export-per-diem-pdf', [
                ArtistResidencyController::class,
                'exportPerDiemPdf',
            ])
                ->middleware([
                    CanViewProject::class,
                    EnsureUserCanSeeProjectComponent::for(ProjectTabComponentEnum::ARTIST_RESIDENCIES),
                ])
                ->name('artist-residencies.export-per-diem-pdf');

            //artist-residency.export.pdf.download
            // The constraint mirrors StoredFileName::PATTERN so the parameter
            // cannot escape the pdf/ directory.
            Route::get('/export-pdf/download/{filename}', [ArtistResidencyController::class, 'exportPdfDownload'])
                ->where('filename', '[a-f0-9]{32}\.pdf')
                ->name('artist-residency.export.pdf.download');
        });


        // GET
        Route::get('/user/search', [ProjectController::class, 'projectUserSearch'])->name('project.user.search');
        Route::get('/{project}/download/keyVisual', [ProjectController::class, 'downloadKeyVisual'])
            ->middleware(CanViewProject::class)
            ->name('project.download.keyVisual');

        Route::get('/{project}/exports/shifts-personal-plan', ProjectShiftPersonalPlanExportController::class)
            ->can('can view shift plan')
            ->name('projects.exports.shifts-personal-plan');

        // POST
        Route::post('/{shift}/assign', [ShiftController::class, 'assignToShift'])
            ->name('shift.assignUserByType');

        // „Ersatz suchen" nach Absage: Kandidat*innen + Tausch in einer Transaktion
        Route::get('/{shift}/replacement-candidates', [ShiftController::class, 'replacementCandidates'])
            ->can('can plan shifts')
            ->name('shift.replacement-candidates');
        Route::post('/{shift}/replace-worker', [ShiftController::class, 'replaceWorker'])
            ->can('can plan shifts')
            ->name('shift.replace-worker');
        // Vorabprüfung vor dem Drop (Überschneidung/Urlaub/nicht verfügbar), nur Warnung
        Route::post('/shift/assignment-preflight', [ShiftController::class, 'assignmentPreflight'])
            ->can('can plan shifts')
            ->name('shift.assignment-preflight');

        Route::post('/timeline/add/{event}', [ProjectController::class, 'addTimeLineRow'])->name('add.timeline.row');
        Route::post('/timeline/update/magic/{event}', [EventTimelineController::class, 'update'])
            ->name('edit.timeline.event');
        Route::post('/timeline/add/magic/{event}', [EventTimelineController::class, 'store'])
            ->name('create.timeline.event');
        Route::post('/sums/money-source', [SumDetailsController::class, 'store'])
            ->middleware(EnsureUserCanAccessProjectBudget::class)
            ->name('project.sum.money.source.store');

        // PATCH
        Route::patch('/timeline/{timeline}/update', [ProjectController::class, 'updateTimeline'])
            ->name('update.timeline');
        Route::patch('/shifts/commit', [ShiftController::class, 'updateCommitments'])
            ->name('update.shift.commitment')
            ->can('can commit shifts');
        Route::patch('/{shift}/update', [ShiftController::class, 'updateShift'])
            ->name('event.shift.update')
            ->can('can plan shifts');

        // shifts.updateTime
        Route::patch('/{shift}/update/time', [ShiftController::class, 'updateTime'])
            ->name('event.shift.update.updateTime')
            ->can('can plan shifts');
        Route::patch('/{shift}/update/description', [ShiftController::class, 'updateDescription'])
            ->name('event.shift.update.updateDescription')
            ->can('can plan shifts');
        Route::patch('/sums/money-source/{sumMoneySource}', [SumDetailsController::class, 'update'])
            ->middleware(EnsureUserCanAccessProjectBudget::class)
            ->name('project.sum.money.source.update');
        Route::patch('/{presetShift}/preset/update/description', [ShiftPresetController::class, 'updateDescription'])
            ->middleware('shift-settings-area:shift-templates,edit')
            ->name('preset.shift.update.updateDescription');
        // DELETE
        Route::delete('/{shift}/destroy', [ShiftController::class, 'destroy'])
            ->name('shifts.destroy')
            ->can('can plan shifts');
        Route::post('/bulk-delete', [ShiftController::class, 'bulkDelete'])
            ->name('shifts.multi.delete')
            ->can('can plan shifts');
        Route::post('/bulk-duplicate', [ShiftController::class, 'bulkDuplicate'])
            ->name('shifts.multi.duplicate')
            ->can('can plan shifts');
        Route::delete('/timeline/delete/{timeline}', [ProjectController::class, 'deleteTimeLineRow'])
            ->name('delete.timeline.row');
        Route::delete('/sums/money-source/{sumMoneySource}', [SumDetailsController::class, 'destroy'])
            ->middleware(EnsureUserCanAccessProjectBudget::class)
            ->name('project.sum.money.source.destroy');
        Route::post('/group/{projectGroup}/add/projects', [ProjectController::class, 'addProjectsToGroup'])
            ->name('project-group.add-projects');
        Route::delete('/{project}/delete/keyVisual', [ProjectController::class, 'deleteKeyVisual'])
            ->name('project.delete.keyVisual');
        Route::delete('/removeFromShift/{usersPivotId}/type/{userType}', [ShiftController::class, 'removeFromShift'])
            ->name('shift.removeUserByType')
            ->can('can plan shifts');
        Route::delete('/removeAllShiftUsers/{shift}', [ShiftController::class, 'removeAllShiftUsers'])
            ->name('shift.removeAllUsers')
            ->can('can plan shifts');
        Route::get('/dayAssignments', [ShiftController::class, 'dayAssignments'])
            ->name('shift.dayAssignments');
        Route::post('/removeWorkerFromDay', [ShiftController::class, 'removeWorkerFromDay'])
            ->name('shift.removeWorkerFromDay');

        Route::group([
            'prefix' => 'budget',
            'middleware' => EnsureUserCanAccessProjectBudget::class,
        ], function (): void {
            Route::get('/sum-details', [SumDetailsController::class, 'show'])
                ->name('project.budget.sum-details.show');

            Route::get('/trashed', [BudgetGeneralController::class, 'getTrashed'])
                ->name('project.budget.trashed');

            // patch project.budget.column.update.relevant
            Route::patch('/column/{column}/update/relevant', [BudgetGeneralController::class, 'updateColumnRelevant'])
                ->name('project.budget.column.update.relevant');

            // POST
            Route::post('/column/add', [ProjectController::class, 'addColumn'])->name('project.budget.column.add');
            Route::post('/cell-calculation/{cell}/add', [ProjectController::class, 'addCalculation'])
                ->name('project.budget.cell-calculation.add');
            Route::post('/sub-position/add', [ProjectController::class, 'addSubPosition'])
                ->name('project.budget.sub-position.add');
            Route::post('/main-position/add', [ProjectController::class, 'addMainPosition'])
                ->name('project.budget.main-position.add');
            Route::post('/sub-position-row/add', [ProjectController::class, 'addSubPositionRow'])
                ->name('project.budget.sub-position-row.add');

            Route::patch('/sub-position-row/reorder', [ProjectController::class, 'reorderSubPositionRows'])
                ->name('project.budget.sub-position-row.reorder');
            Route::patch('/main-position/reorder', [ProjectController::class, 'reorderMainPositions'])
                ->name('project.budget.main-position.reorder');
            Route::patch('/sub-position/reorder', [ProjectController::class, 'reorderSubPositions'])
                ->name('project.budget.sub-position.reorder');
            Route::patch('/column/reorder', [ProjectController::class, 'reorderColumns'])
                ->name('project.budget.column.reorder');

            // drop sage data
            Route::post('/drop/sage', [ProjectController::class, 'dropSageData'])
                ->name('project.budget.drop.sage');

            // move sage data on cell
            Route::post(
                '/move/sage/{sageNotAssignedData}/{columnCell}',
                [SageNotAssignedDataController::class, 'moveSageData']
            )->name('project.budget.move.sage');

            // project.budget.move.sage.row
            Route::post(
                '/move/sage/row/{columnCell}/{movedColumn}',
                [BudgetGeneralController::class, 'moveSageDataRow']
            )->name('project.budget.move.sage.row');

            // project.budget.move.sage.row
            Route::post(
                '/move/sage/row/to/row/{table_id}/{sub_position_id}/{positionBefore}/{columnCell}',
                [BudgetGeneralController::class, 'moveSageDataRowToNewRow']
            )->name('project.budget.move.sage.to.row');

            Route::post('/cell/{columnCell}/comment/add', [CellCommentsController::class, 'store'])
                ->name('project.budget.cell.comment.store');
            Route::post('/row/{row}/comment/add', [RowCommentController::class, 'store'])
                ->name('project.budget.row.comment.store');
            Route::post('/duplicate/{column}/column', [ProjectController::class, 'duplicateColumn'])
                ->name('project.budget.column.duplicate');
            Route::post('/duplicate/{subPosition}/subpostion', [ProjectController::class, 'duplicateSubPosition'])
                ->name('project.budget.sub-position.duplicate');
            Route::post(
                '/duplicate/{mainPosition}/mainPosition',
                [ProjectController::class, 'duplicateMainPosition']
            )->name('project.budget.main-position.duplicate');
            Route::post(
                '/verified/main-position/request',
                [ProjectController::class, 'verifiedRequestMainPosition']
            )->name('project.budget.verified.main-position.request')
                ->middleware('can:can add and remove verified states');
            Route::post('/verified/sub-position/request', [ProjectController::class, 'verifiedRequestSubPosition'])
                ->name('project.budget.verified.sub-position.request')
                ->middleware('can:can add and remove verified states');
            Route::post('/verified/take-back/position', [ProjectController::class, 'takeBackVerification'])
                ->name('project.budget.take-back.verification')
                ->middleware('can:can add and remove verified states');
            Route::post('/verified/remove/position', [ProjectController::class, 'removeVerification'])
                ->name('project.budget.remove.verification')
                ->middleware('can:can add and remove verified states');
            Route::post('/template/{table}/create', [BudgetTemplateController::class, 'store'])
                ->name('project.budget.template.create');
            Route::post('/template/{table}/use', [BudgetTemplateController::class, 'useTemplate'])
                ->name('project.budget.template.use');
            Route::post('/template/use/project', [BudgetTemplateController::class, 'useTemplateFromProject'])
                ->name('project.budget.template.project');
            Route::post('/subposition/row/{subPositionRow}/duplicate', [ProjectController::class, 'duplicateRow'])
                ->name('project.budget.sub-position.duplicate.row');

            // PATCH
            Route::patch('/cell', [ProjectController::class, 'updateCellValue'])->name('project.budget.cell.update');
            Route::patch('/column/update-name', [ProjectController::class, 'updateColumnName'])
                ->name('project.budget.column.update-name');
            Route::patch('/table/update-name', [ProjectController::class, 'updateTableName'])
                ->name('project.budget.table.update-name');
            Route::patch('/main-position/update-name', [ProjectController::class, 'updateMainPositionName'])
                ->name('project.budget.main-position.update-name');
            Route::patch('/sub-position/update-name', [ProjectController::class, 'updateSubPositionName'])
                ->name('project.budget.sub-position.update-name');
            Route::patch('/cell-source/update', [ProjectController::class, 'updateCellSource'])
                ->name('project.budget.cell-source.update');
            Route::patch('/cell-calculation/update', [ProjectController::class, 'updateCellCalculation'])
                ->name('project.budget.cell-calculation.update');
            Route::patch('/row/{row}/commentedStatus', [ProjectController::class, 'updateCommentedStatusOfRow'])
                ->name('project.budget.row.commented');
            Route::patch(
                '/cell/{columnCell}/commentedStatus',
                [ProjectController::class, 'updateCommentedStatusOfCell']
            )->name('project.budget.cell.commented');
            Route::patch('/column-color/change', [ProjectController::class, 'changeColumnColor'])
                ->name('project.budget.column-color.change');
            Route::patch('/verified/main-position', [ProjectController::class, 'verifiedMainPosition'])
                ->name('project.budget.verified.main-position')
                ->middleware('can:can add and remove verified states');
            Route::patch('/verified/sub-position', [ProjectController::class, 'verifiedSubPosition'])
                ->name('project.budget.verified.sub-position')
                ->middleware('can:can add and remove verified states');
            Route::patch('/lock/column', [ProjectController::class, 'lockColumn'])->name('project.budget.lock.column')
                ->middleware('can:can add and remove verified states');
            Route::patch('/unlock/column', [ProjectController::class, 'unlockColumn'])
                ->name('project.budget.unlock.column')
                ->middleware('can:can add and remove verified states');
            Route::patch('/fix/sub-position', [ProjectController::class, 'fixSubPosition'])
                ->name('project.budget.fix.sub-position')
                ->middleware('can:can add and remove verified states');
            Route::patch('/unfix/sub-position', [ProjectController::class, 'unfixSubPosition'])
                ->name('project.budget.unfix.sub-position')
                ->middleware('can:can add and remove verified states');
            Route::patch('/fix/main-position', [ProjectController::class, 'fixMainPosition'])
                ->name('project.budget.fix.main-position')
                ->middleware('can:can add and remove verified states');
            Route::patch('/unfix/main-position', [ProjectController::class, 'unfixMainPosition'])
                ->name('project.budget.unfix.main-position')
                ->middleware('can:can add and remove verified states');
            Route::patch('/column/{column}/commented', [ProjectController::class, 'updateCommentedStatusOfColumn'])
                ->name('project.budget.column.update.commented');
            Route::patch('/columns/update-orders', [TableColumnOrderController::class, 'updateTableColumnOrders'])
                ->name('project.budget.updateTableColumnOrders');

            // DELETE
            Route::delete('/sub-position-row/{subPositionRow}', [ProjectController::class, 'deleteRow'])
                ->name('project.budget.sub-position-row.delete');
            Route::delete('/cell/comment/{cellComment}', [CellCommentsController::class, 'destroy'])
                ->name('project.budget.cell.comment.delete');
            Route::delete('/cell/calculation/{cellCalculation}', [CellCalculationsController::class, 'destroy'])
                ->name('project.budget.cell.calculation.delete');
            Route::delete('/row/comment/{rowComment}', [RowCommentController::class, 'destroy'])
                ->name('project.budget.row.comment.delete');
            Route::delete('/column/{column}/delete', [ProjectController::class, 'columnDelete'])
                ->name('project.budget.column.delete');
            Route::get('/table/{table}/trashed-columns', [ProjectController::class, 'getTrashedColumns'])
                ->name('project.budget.column.trashed');
            Route::patch('/column/{column}/restore', [ProjectController::class, 'columnRestore'])
                ->name('project.budget.column.restore')->withTrashed();
            Route::delete('/main-position/{mainPosition}', [ProjectController::class, 'deleteMainPosition'])
                ->name('project.budget.main-position.delete');
            Route::delete('/sub-position/{subPosition}', [ProjectController::class, 'deleteSubPosition'])
                ->name('project.budget.sub-position.delete');
            Route::delete('/table/{table}', [ProjectController::class, 'deleteTable'])
                ->name('project.budget.table.delete')->withTrashed();

            Route::delete('/table/{table}/soft', [ProjectController::class, 'softTable'])
                ->name('project.budget.table.soft.delete');

            Route::patch('/table/{table}/restore', [ProjectController::class, 'restoreTable'])
                ->name('project.budget.table.restore')->withTrashed();

            Route::get('/sageNotAssignedData/trashed', [SageNotAssignedDataController::class, 'getTrashed'])
                ->name('sageNotAssignedData.trashed');

            // vor der Parameter-Route: sonst bindet Laravel "force-all" als {sageNotAssignedData} (404)
            Route::delete(
                '/sageNotAssignedData/force-all',
                [SageNotAssignedDataController::class, 'forceDeleteAll']
            )->name('sageNotAssignedData.forceDeleteAll');
            Route::delete(
                '/sageNotAssignedData/{sageNotAssignedData}',
                [
                    SageNotAssignedDataController::class, 'destroy'
                ]
            )
                ->name('sageNotAssignedData.destroy');
            Route::delete(
                '/sageNotAssignedData/{sageNotAssignedData}/forceDelete',
                [
                    SageNotAssignedDataController::class, 'forceDelete'
                ]
            )
                ->name('sageNotAssignedData.forceDelete')
                ->withTrashed();
            Route::patch(
                '/sageNotAssignedData/{sageNotAssignedData}/restore',
                [
                    SageNotAssignedDataController::class, 'restore'
                ]
            )
                ->name('sageNotAssignedData.restore')
                ->withTrashed();

            Route::resource('sageAssignedDataComments', SageAssignedDataCommentController::class)
                ->only(['store', 'destroy']);

            Route::delete(
                '/sageAssignedData/{sageAssignedData}',
                [
                    SageAssignedDataController::class, 'destroy'
                ]
            )
                ->name('sageAssignedData.destroy');
        });
    });

    Route::patch('/project/{project}/budget/reset', [ProjectController::class, 'resetTable'])
        ->name('project.budget.reset.table')
        ->middleware(EnsureUserCanAccessProjectBudget::class);

    // Budget Settings
    Route::group(['prefix' => 'budget-settings'], function (): void {
        Route::get('/general', [BudgetGeneralController::class, 'index'])
            ->middleware('can:change budget settings')
            ->name('budget-settings.general');
        Route::patch('/general', [BudgetGeneralController::class, 'updateAll'])
            ->middleware('can:change budget settings')
            ->name('budget-settings.general.update-all');
        Route::patch('/general/{budgetColumnSetting}', [BudgetGeneralController::class, 'update'])
            ->middleware('can:change budget settings')
            ->name('budget-settings.general.update');

        Route::get('/account-management', [BudgetAccountManagementController::class, 'index'])
            ->middleware('can:change budget settings')
            ->name('budget-settings.account-management');
        Route::patch(
            '/account-management/updateGlobalSetting',
            [
                GeneralSettingsController::class,
                'updateBudgetAccountManagementGlobal'
            ]
        )->middleware('can:change budget settings')
            ->name('budget-settings.account-management.updateBudgetAccountManagementGlobal');
        Route::post(
            '/account-management/account',
            [
                BudgetManagementAccountController::class,
                'store'
            ]
        )->name('budget-settings.account-management.store-account');
        Route::patch(
            '/account-management/account/{budgetManagementAccount}',
            [
                BudgetManagementAccountController::class,
                'update'
            ]
        )->name('budget-settings.account-management.update-account');
        Route::delete(
            '/account-management/account/{budgetManagementAccount}',
            [
                BudgetManagementAccountController::class,
                'destroy'
            ]
        )->name('budget-settings.account-management.destroy-account');
        Route::post(
            '/account-management/cost-unit',
            [
                BudgetManagementCostUnitController::class,
                'store'
            ]
        )->name('budget-settings.account-management.store-cost-unit');
        Route::patch(
            '/account-management/cost-unit/{budgetManagementCostUnit}',
            [
                BudgetManagementCostUnitController::class,
                'update'
            ]
        )->name('budget-settings.account-management.update-cost-unit');
        Route::delete(
            '/account-management/cost-unit/{budgetManagementCostUnit}',
            [
                BudgetManagementCostUnitController::class,
                'destroy'
            ]
        )->name('budget-settings.account-management.destroy-cost-unit');
        Route::get(
            '/account-management/accounts/trashed',
            [
                BudgetManagementAccountController::class,
                'indexTrash'
            ]
        )->middleware('can:change budget settings')
            ->name('budget-settings.account-management.trash-accounts');
        Route::patch(
            '/account-management/accounts/trashed/{budgetManagementAccount}',
            [
                BudgetManagementAccountController::class,
                'restore'
            ]
        )->withTrashed()->middleware('can:change budget settings')
            ->name('budget-settings.account-management.trash-accounts.restore');
        Route::delete(
            '/account-management/accounts/trashed/{budgetManagementAccount}',
            [
                BudgetManagementAccountController::class,
                'forceDelete'
            ]
        )->withTrashed()->middleware('can:change budget settings')
            ->name('budget-settings.account-management.trash-accounts.forceDelete');
        Route::delete(
            '/account-management/accounts/force-all',
            [BudgetManagementAccountController::class, 'forceDeleteAll']
        )->middleware('can:change budget settings')
            ->name('budget-settings.account-management.trash-accounts.forceDeleteAll');
        Route::get(
            '/account-management/cost-units/trashed',
            [
                BudgetManagementCostUnitController::class,
                'indexTrash'
            ]
        )->middleware('can:change budget settings')
            ->name('budget-settings.account-management.trash-cost-units');
        Route::patch(
            '/account-management/cost-units/trashed/{budgetManagementCostUnit}',
            [
                BudgetManagementCostUnitController::class,
                'restore'
            ]
        )->withTrashed()->middleware('can:change budget settings')
            ->name('budget-settings.account-management.trash-cost-units.restore');
        Route::delete(
            '/account-management/cost-units/trashed/{budgetManagementCostUnit}',
            [
                BudgetManagementCostUnitController::class,
                'forceDelete'
            ]
        )->withTrashed()->middleware('can:change budget settings')
            ->name('budget-settings.account-management.trash-cost-units.forceDelete');
        Route::delete(
            '/account-management/cost-units/force-all',
            [BudgetManagementCostUnitController::class, 'forceDeleteAll']
        )->middleware('can:change budget settings')
            ->name('budget-settings.account-management.trash-cost-units.forceDeleteAll');
        Route::get(
            '/account-management/accounts/search',
            [
                BudgetManagementAccountController::class,
                'search'
            ]
        )->name('budget-settings.account-management.search-accounts');
        Route::get(
            '/account-management/cost-units/search',
            [
                BudgetManagementCostUnitController::class,
                'search'
            ]
        )->name('budget-settings.account-management.search-cost-units');

        Route::get('/templates', [BudgetTemplateController::class, 'index'])
            ->name('budget-settings.templates')
            ->can('view budget templates');
    });

    Route::post('/project/{project}/copyright/update', [ProjectController::class, 'updateCopyright'])
        ->middleware(CanViewProject::class)
        ->name('project.copyright.update');

    Route::post('/project/{project}/cost-center/update', [ProjectController::class, 'updateCostCenter'])
        ->middleware(CanViewProject::class)
        ->name('projects.update.cost-center');

    // ContractTypes
    Route::get('/contract_types', [ContractTypeController::class, 'index'])->name('contract_types.index');
    Route::post('/contract_types', [ContractTypeController::class, 'store'])
        ->middleware('can:change project settings')->name('contract_types.store');
    Route::delete('/contract_types/{contract_type}', [ContractTypeController::class, 'destroy'])
        ->middleware('can:change project settings')->name('contract_types.delete');
    Route::patch('/contract_types/{contract_type}/restore', [ContractTypeController::class, 'restore'])
        ->middleware('can:change project settings')->name('contract_types.restore');
    Route::delete('/contract_types/{id}/force', [ContractTypeController::class, 'forceDelete'])
        ->middleware('can:change project settings')->name('contract_types.force');
    Route::patch('/contract_types/{contract_type}/update', [ContractTypeController::class, 'update'])
        ->middleware('can:change project settings')->name('contract_types.update');

    // Vertragsstatus (Auswahlliste für Verträge und Dokumentenanfragen)
    Route::get('/contract_statuses', [ContractStatusController::class, 'index'])->name('contract_statuses.index');
    Route::post('/contract_statuses', [ContractStatusController::class, 'store'])
        ->middleware('can:change project settings')->name('contract_statuses.store');
    Route::patch('/contract_statuses/{contract_status}/update', [ContractStatusController::class, 'update'])
        ->middleware('can:change project settings')->name('contract_statuses.update');
    Route::delete('/contract_statuses/{contract_status}', [ContractStatusController::class, 'destroy'])
        ->middleware('can:change project settings')->name('contract_statuses.delete');

    // CompanyTypes
    Route::post('/company_types', [CompanyTypeController::class, 'store'])
        ->middleware('can:change project settings')->name('company_types.store');
    Route::delete('/company_types/{company_type}', [CompanyTypeController::class, 'destroy'])
        ->middleware('can:change project settings')->name('company_types.delete');
    Route::patch('/company_types/{company_type}/restore', [CompanyTypeController::class, 'restore'])
        ->middleware('can:change project settings')->name('company_types.restore');
    Route::delete('/company_types/{id}/force', [CompanyTypeController::class, 'forceDelete'])
        ->middleware('can:change project settings')->name('company_types.force');
    Route::patch('/company_types/{company_type}/update', [CompanyTypeController::class, 'update'])
        ->middleware('can:change project settings')->name('company_types.update');

    // Collecting Societies
    Route::get('/collecting_societies', [CollectingSocietyController::class, 'index'])
        ->name('collecting_societies.index');
    Route::post('/collecting_societies', [CollectingSocietyController::class, 'store'])
        ->middleware('can:change project settings')->name('collecting_societies.store');
    Route::delete('/collecting_societies/{collecting_society}', [CollectingSocietyController::class, 'destroy'])
        ->middleware('can:change project settings')->name('collecting_societies.delete');
    Route::patch(
        '/collecting_societies/{collecting_society}/restore',
        [CollectingSocietyController::class, 'restore']
    )->middleware('can:change project settings')->name('collecting_societies.restore');
    Route::delete('/collecting_societies/{id}/force', [CollectingSocietyController::class, 'forceDelete'])
        ->middleware('can:change project settings')->name('collecting_societies.force');
    Route::patch(
        '/collecting_societies/{collecting_society}/update',
        [CollectingSocietyController::class, 'update']
    )->middleware('can:change project settings')->name('collecting_societies.update');
    // Currencies
    Route::post('/currencies', [CurrencyController::class, 'store'])
        ->middleware('can:change project settings')->name('currencies.store');
    Route::delete('/currencies/{currency}', [CurrencyController::class, 'destroy'])
        ->middleware('can:change project settings')->name('currencies.delete');
    Route::patch('/currencies/{currency}/restore', [CurrencyController::class, 'restore'])
        ->middleware('can:change project settings')->name('currencies.restore');
    Route::patch('/currencies/{currency}/update', [CurrencyController::class, 'update'])
        ->middleware('can:change project settings')->name('currencies.update');
    Route::delete('/currencies/{id}/force', [CurrencyController::class, 'forceDelete'])
        ->middleware('can:change project settings')->name('currencies.force');

    // Project States (Stammdaten-CRUD wie die Nachbarn currencies/collecting_societies gegated;
    // der Projekt-Status selbst läuft über update.project.state mit ProjectPolicy::update)
    Route::post('/state', [ProjectStatesController::class, 'store'])
        ->middleware('can:change project settings')->name('state.store');
    Route::patch('/project/{project}/state', [ProjectController::class, 'updateProjectState'])
        ->name('update.project.state');

    Route::post('/projects/{project}/request-verification', [
        EventVerificationController::class,
        'requestVerificationForProject',
    ])
        ->name('projects.request-verification');
    Route::post('/projects/{project}/convert-to-planning', [EventVerificationController::class, 'convertToPlanning'])
        ->name('projects.convert-to-planning');
    Route::delete('/state/{projectStates}', [ProjectStatesController::class, 'destroy'])
        ->middleware('can:change project settings')->name('state.delete');
    Route::patch('/states/{state}/restore', [ProjectStatesController::class, 'restore'])
        ->middleware('can:change project settings')->name('state.restore');
    Route::patch('/states/{projectStates}/update', [ProjectStatesController::class, 'update'])
        ->middleware('can:change project settings')->name('state.update');
    Route::delete('/states/{id}/force', [ProjectStatesController::class, 'forceDelete'])
        ->middleware('can:change project settings')->name('state.force');

    // Project Settings
    Route::get('/trashedProjects/settings', [ProjectController::class, 'getTrashedSettings'])
        ->middleware('can:can access trash')
        ->name('projects.settings.trashed');
    Route::delete('/trashedProjects/settings/force-all', [ProjectController::class, 'forceDeleteAllSettings'])
        ->middleware(['can:can access trash', 'can:change project settings'])
        ->name('projects.settings.force.all');

    // Sub Event
    Route::post('/sub-event/add', [SubEventsController::class, 'store'])->name('subEvent.add');
    Route::delete('/sub-event/{subEvents}', [SubEventsController::class, 'destroy'])->name('subEvent.delete');
    Route::patch('/sub-event/{subEvents}', [SubEventsController::class, 'update'])->name('subEvent.update');

    // MultiEdit
    Route::patch('/multi-edit', [EventController::class, 'updateMultiEdit'])->name('multi-edit.save');
    Route::patch('/multi-duplicate', [EventController::class, 'updateMultiDuplicate'])->name('multi-duplicate.save');
    Route::post('/multi-edit', [EventController::class, 'deleteMultiEdit'])->name('multi-edit.delete');

    // Calendar
    Route::get(
        '/calendars/filters',
        [CalendarController::class, 'getCalendarFilterDefinitions']
    )->name('calendar.filters');

    // Freelancer
    Route::get('/freelancer/{freelancer}', [FreelancerController::class, 'show'])->name('freelancer.show');
    Route::patch('/freelancer/update/{freelancer}', [FreelancerController::class, 'update'])->name('freelancer.update');
    Route::post('/freelancer/profile-image/{freelancer}', [FreelancerController::class, 'updateProfileImage'])
        ->name('freelancer.change.profile-image');
    Route::post('freelancer/add', [FreelancerController::class, 'store'])->name('freelancer.add');
    Route::delete('freelancer/{freelancer}', [FreelancerController::class, 'destroy'])->name('freelancer.destroy');
    // Recht prüft der Controller (Policy updateWorkProfile: Personal- ODER Externenverwaltung)
    Route::patch('/freelancer/{freelancer}/workProfile', [FreelancerController::class, 'updateWorkProfile'])
        ->name('freelancer.update.workProfile');
    Route::patch('/freelancer/{freelancer}/terms', [FreelancerController::class, 'updateTerms'])
        ->name('freelancer.update.terms');
    Route::patch(
        '/freelancer/{freelancer}/updateCraftSettings',
        [FreelancerController::class, 'updateCraftSettings']
    )->name('freelancer.update.craftSettings');
    Route::patch(
        '/freelancer/{freelancer}/{qualification}/shift-qualification',
        [FreelancerController::class, 'updateShiftQualification']
    )->name('freelancer.update.shift-qualification');
    Route::patch(
        '/freelancer/{freelancer}/assignCraft',
        [FreelancerController::class, 'assignCraft']
    )->name('freelancer.assign.craft');
    Route::patch(
        '/freelancer/{freelancer}/assignCraft/bulk',
        [FreelancerController::class, 'assignCraftsBulk']
    )->name('freelancer.assign.crafts.bulk');
    Route::delete(
        '/freelancer/{freelancer}/removeCraft/{craft}',
        [FreelancerController::class, 'removeCraft']
    )->name('freelancer.remove.craft');

    //Vacation

    Route::post('/freelancer/vacation/{freelancer}/add', [VacationController::class, 'storeFreelancerVacation'])
        ->name('freelancer.vacation.add');
    Route::patch('/freelancer/vacation/{vacation}/update', [VacationController::class, 'update'])
        ->name('freelancer.vacation.update');
    Route::delete('/freelancer/vacation/{vacation}/delete', [VacationController::class, 'destroy'])
        ->name('freelancer.vacation.delete');


    // vacation and availability
    Route::patch('/update/vacation/{vacation}', [VacationController::class, 'update'])
        ->name('update.vacation');

    Route::patch('/update/availability/{availability}', [AvailabilityController::class, 'update'])
        ->name('update.availability');

    // Eintrag als Ganzes ersetzen (Einzeltag, Zeitraum oder Serie): löscht Zeile bzw. Serie und legt neu an
    Route::patch('/update/vacation-entry/{vacation}', [VacationController::class, 'updateEntry'])
        ->name('update.vacation.entry');

    Route::patch('/update/availability-entry/{availability}', [AvailabilityController::class, 'updateEntry'])
        ->name('update.availability.entry');

    Route::delete('/delete/availability/{availability}', [AvailabilityController::class, 'destroy'])
        ->name('delete.availability');

    Route::delete('/delete/vacation/{vacation}', [VacationController::class, 'destroy'])
        ->name('delete.vacation');

    // delete.availability.series
    Route::delete('/delete/availability/series/{availabilitySeries}', [AvailabilityController::class, 'destroySeries'])
        ->name('delete.availability.series');

    // delete.vacation.series
    Route::delete('/delete/vacation/series/{vacationSeries}', [VacationController::class, 'destroySeries'])
        ->name('delete.vacation.series');


    // Service Provider
    Route::get('/service-provider/{serviceProvider}', [ServiceProviderController::class, 'show'])
        ->name('service_provider.show');
    Route::patch('/service-provider/update/{serviceProvider}', [ServiceProviderController::class, 'update'])
        ->name('service_provider.update');
    Route::post(
        '/service-provider/profile-image/{serviceProvider}',
        [ServiceProviderController::class, 'updateProfileImage']
    )->name('service_provider.change.profile-image');
    Route::post('service-provider/add', [ServiceProviderController::class, 'store'])->name('service_provider.add');
    Route::delete('service-provider/{serviceProvider}', [ServiceProviderController::class, 'destroy'])
        ->name('service_provider.destroy');
    Route::patch(
        '/service-provider/{serviceProvider}/workProfile',
        [ServiceProviderController::class, 'updateWorkProfile']
    )->name('service_provider.update.workProfile');
    Route::patch(
        '/service-provider/{serviceProvider}/terms',
        [ServiceProviderController::class, 'updateTerms']
    )->name('service_provider.update.terms');
    Route::patch(
        '/service-provider/{serviceProvider}/updateCraftSettings',
        [ServiceProviderController::class, 'updateCraftSettings']
    )->name('service_provider.update.craftSettings');
    Route::patch(
        '/service-provider/{serviceProvider}/{qualification}/shift-qualification',
        [ServiceProviderController::class, 'updateShiftQualification']
    )->name('service_provider.update.shift-qualification');
    Route::patch(
        '/service-provider/{serviceProvider}/assignCraft',
        [ServiceProviderController::class, 'assignCraft']
    )->name('service_provider.assign.craft');
    Route::patch(
        '/service-provider/{serviceProvider}/assignCraft/bulk',
        [ServiceProviderController::class, 'assignCraftsBulk']
    )->name('service_provider.assign.crafts.bulk');
    Route::delete(
        '/service-provider/{serviceProvider}/removeCraft/{craft}',
        [ServiceProviderController::class, 'removeCraft']
    )->name('service_provider.remove.craft');
    Route::post(
        '/service-provider/contact/{serviceProvider}/add/',
        [ServiceProviderContactsController::class, 'store']
    )->name('service-provider.contact.store');

    // Vacation

    Route::post('/user/vacation/{user}/add', [VacationController::class, 'store'])->name('user.vacation.add');
    Route::patch('/user/vacation/{vacation}/update', [VacationController::class, 'update'])
        ->name('user.vacation.update');
    Route::delete('/user/vacation/{vacation}/delete', [VacationController::class, 'destroy'])
        ->name('user.vacation.delete');


    Route::group(['prefix' => 'settings'], function (): void {

        Route::group([
            'prefix' => 'global-qualifications',
            'middleware' => 'shift-settings-area:general,edit',
        ], function (): void {
            // global-qualification.update
            Route::patch(
                '/{globalQualification}/update',
                [\Artwork\Modules\Shift\Http\Controllers\GlobalQualificationController::class, 'update']
            )->name('global-qualification.update');

            // global-qualification.store
            Route::post(
                '/store',
                [\Artwork\Modules\Shift\Http\Controllers\GlobalQualificationController::class, 'store']
            )->name('global-qualification.store');

            // global-qualification.delete
            Route::delete(
                '/{globalQualification}/delete',
                [\Artwork\Modules\Shift\Http\Controllers\GlobalQualificationController::class, 'destroy']
            )->name('global-qualification.delete');
        });


        Route::get('shift', [ShiftSettingsController::class, 'index'])
            ->middleware('shift-settings-area:general,view')
            ->name('shift.settings');
        Route::patch(
            'shift-settings/updateShiftSettingsUseFirstNameForSort',
            [
                ShiftSettingsController::class,
                'updateShiftSettingsUseFirstNameForSort'
            ]
        )->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.shift-settings.use-first-name-for-sort');

        Route::patch(
            'shift-settings/updateCalendarAboShowAllShifts',
            [
                ShiftSettingsController::class,
                'updateCalendarAboShowAllShifts'
            ]
        )->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.calendar-abo-show-all-shifts');

        Route::patch(
            'shift-settings/updateAllowShiftOverbooking',
            [
                ShiftSettingsController::class,
                'updateAllowShiftOverbooking'
            ]
        )->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.allow-shift-overbooking');

        Route::patch(
            'shift-settings/updateGranularPermissions',
            [ShiftSettingsController::class, 'updateGranularPermissions']
        )->middleware(['role:artwork admin', 'shift-settings-area:general,edit'])
            ->name('shift.settings.update.granular-permissions');

        Route::patch(
            'shift-settings/updateOwnRosterUncommittedShiftVisibility',
            [ShiftSettingsController::class, 'updateOwnRosterUncommittedShiftVisibility']
        )->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.own-roster-uncommitted-visibility');

        Route::patch(
            'shift-settings/updateShiftConfirmationSettings',
            [ShiftSettingsController::class, 'updateShiftConfirmationSettings']
        )->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.shift-confirmation');

        Route::patch(
            'shift-settings/updateProjectAssignmentsEnabled',
            [ShiftSettingsController::class, 'updateProjectAssignmentsEnabled']
        )->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.project-assignments-enabled');

        Route::patch(
            'shift-settings/updateWorkTimeAccountingEnabled',
            [ShiftSettingsController::class, 'updateWorkTimeAccountingEnabled']
        )->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.work-time-accounting-enabled');

        Route::patch(
            'shift-settings/updateShortNoticeMarking',
            [ShiftSettingsController::class, 'updateShortNoticeMarking']
        )->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.short-notice-marking');

        Route::patch(
            'shift-settings/updateNightTimes',
            [ShiftSettingsController::class, 'updateNightTimes']
        )->middleware('shift-settings-area:general,edit')
            ->name('shift.settings.update.night-times');

        Route::post('shift/add/craft', [
            CraftController::class,
            'store',
        ])->middleware('shift-settings-area:general,edit')->name('craft.store');
        Route::patch('shift/update/craft/{craft}', [
            CraftController::class,
            'update',
        ])->middleware('shift-settings-area:general,edit')->name('craft.update');
        Route::delete('shift/delete/craft/{craft}', [
            CraftController::class,
            'destroy',
        ])->middleware('shift-settings-area:general,edit')->name('craft.delete');
        Route::post('/crafts/reorder', [
            CraftController::class,
            'reorder',
        ])->middleware('shift-settings-area:general,edit')->name('craft.reorder');
        Route::patch(
            'shift/update/relevant/event-type/{eventType}',
            [EventTypeController::class, 'updateRelevant']
        )->middleware('shift-settings-area:general,edit')->name('event-type.update.relevant');
        Route::patch(
            'inventory/update/relevant/event-type/{eventType}',
            [EventTypeController::class, 'updateRelevantForInventory']
        )->middleware('can:change event settings')->name('event-type.update.inventory.relevant');


        Route::group(
            ['prefix' => 'inventory-tags', 'middleware' => 'can:' . PermissionEnum::INVENTORY_SETTINGS->value],
            static function (): void {
                Route::get('/', [InventoryTagGroupController::class, 'index'])
                ->name('settings.inventory-tags.index');

            // inventory.tag-groups.store
                Route::post('/tag-groups/store', [InventoryTagGroupController::class, 'store'])
                ->name('settings.inventory-tag-groups.store');

            // settings.inventory-tag-groups.update (AddEditTagGroupModal)
                Route::put('/tag-groups/{inventoryTagGroup}/update', [InventoryTagGroupController::class, 'update'])
                ->name('settings.inventory-tag-groups.update');

            // settings.inventory-tags.store
                Route::post('/store', [InventoryTagController::class, 'store'])
                ->name('settings.inventory-tags.store');

            // settings.inventory-tags.update
                Route::patch('/{inventoryTag}/update', [InventoryTagController::class, 'update'])
                ->name('settings.inventory-tags.update');

                Route::post('settings/inventory-tag-groups/reorder', [
                    InventoryTagGroupController::class,
                    'reorderGroups',
                ])
                ->name('settings.inventory-tag-groups.reorder');

                Route::post('settings/inventory-tags/reorder', [InventoryTagController::class, 'reorderTags'])
                ->name('settings.inventory-tags.reorder');

            // settings.inventory-tags.move (Ziehen: Gruppe und Reihenfolge eines Tags)
                Route::post('/move', [InventoryTagController::class, 'move'])
                ->name('settings.inventory-tags.move');

            // settings.inventory-tag-groups.destroy
                Route::delete('/tag-groups/{inventoryTagGroup}/delete', [InventoryTagGroupController::class, 'destroy'])
                ->name('settings.inventory-tag-groups.destroy');

            // settings.inventory-tags.destroy
                Route::delete('/{inventoryTag}/delete', [InventoryTagController::class, 'destroy'])
                ->name('settings.inventory-tags.destroy');
            }
        );
    });

    Route::post('/empty/preset/store', [
        ShiftPresetController::class,
        'storeEmpty',
    ])->middleware('shift-settings-area:shift-templates,edit')->name('empty.presets.store');
    Route::delete('/preset/{presetShift}/shift/delete', [PresetShiftController::class, 'destroy'])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('preset.shift.destroy');
    Route::patch('/preset/{presetShift}/shift/update', [PresetShiftController::class, 'update'])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('shift.preset.update');
    Route::delete('/shift/preset/{shiftPreset}/destroy', [ShiftPresetController::class, 'destroy'])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('destroy.shift.preset');
    Route::post('/shift/preset/{shiftPreset}/duplicate', [ShiftPresetController::class, 'duplicate'])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('duplicate.shift.preset');
    Route::patch('/shift/preset/{shiftPreset}/update', [ShiftPresetController::class, 'update'])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('update.shift.preset');

    Route::patch('/user/{user}/check/vacation', [VacationController::class, 'checkVacation'])
        ->name('user.check.vacation');

    Route::patch('/service-provider/{service_provider}/check/vacation', [
        VacationController::class,
        'checkVacationServiceProvider',
    ])
        ->name('service_provider.check.vacation');

    Route::post('/individual-times/add', [IndividualTimeController::class, 'store'])
        ->name('add.update.individualTimesAndShiftPlanComment');

    Route::delete('/individual-times/{individualTime}/delete', [IndividualTimeController::class, 'destroy'])
        ->name('delete.individualTimes');

    Route::patch('/individual-times/{individualTime}/update-single', [IndividualTimeController::class, 'updateSingle'])
        ->name('individual-times.update-single');

    Route::patch('/freelancer/{freelancer}/check/vacation', [VacationController::class, 'checkVacationFreelancer'])
        ->name('freelancer.check.vacation');

    Route::post('/calendar/export/pdf', [ExportPDFController::class, 'createPDF'])->name('calendar.export.pdf');
    Route::post('/calendar/export/monthly-pdf', [
        ExportPDFController::class,
        'createMonthlyPDF',
    ])->name('calendar.export.monthly-pdf');
    Route::post('/calendar/export/season-schedule-pdf', \App\Http\Controllers\SeasonSchedulePdfExportController::class)
        ->name('calendar.export.season-schedule-pdf');
    Route::post('/shift-plan/export/pdf', [ExportPDFController::class, 'createShiftPlanPDF'])
        ->name('shift.plan.export.pdf')
        ->can('can view shift plan');
    Route::post('/shift-plan/export/worker-matrix-pdf', WorkerShiftPlanPdfExportController::class)
        ->name('shift.plan.export.worker-matrix.pdf')
        ->can('can view shift plan');
    Route::post('/users/{user}/shiftplan/export/monthly-pdf', [ExportPDFController::class, 'createUserShiftPlanPDF'])
        ->name('user.shiftplan.export.monthly-pdf');
    // Wochenplan je Person (eine Kalenderwoche plus unverbindliche Vorschau auf die Folgewoche):
    // einzeln aus dem Einsatzplan, als Sammel-PDF aus dem Schichtplan
    Route::post(
        '/users/{user}/shiftplan/export/weekly-pdf',
        [\App\Http\Controllers\WeeklyPlanPdfExportController::class, 'single']
    )->name('user.shiftplan.export.weekly-pdf');
    Route::post(
        '/shift-plan/export/weekly-plan-pdf',
        [\App\Http\Controllers\WeeklyPlanPdfExportController::class, 'bulk']
    )->name('shift.plan.export.weekly-plan.pdf')
        ->can('can view shift plan');
    // The constraint mirrors StoredFileName::PATTERN so the parameter cannot
    // escape the pdf/ directory.
    Route::get(
        '/calendar/export/pdf/{filename}/download',
        [ExportPDFController::class, 'download']
    )->where('filename', '[a-f0-9]{32}\.pdf')
        ->name('calendar.export.pdf.download');

    Route::get('/pdf-export-user-filters', [
        \Artwork\Modules\User\Http\Controllers\PdfExportUserFilterController::class,
        'index',
    ])
        ->name('pdf-export-user-filters.index');
    Route::post('/pdf-export-user-filters', [
        \Artwork\Modules\User\Http\Controllers\PdfExportUserFilterController::class,
        'store',
    ])
        ->name('pdf-export-user-filters.store');
    Route::delete('/pdf-export-user-filters/{pdfExportUserFilter}', [
        \Artwork\Modules\User\Http\Controllers\PdfExportUserFilterController::class,
        'destroy',
    ])
        ->name('pdf-export-user-filters.destroy');

    Route::post('/shift/multiedit/save', [ShiftController::class, 'saveMultiEdit'])
        ->name('shift.multi.edit.save')
        ->can('can plan shifts');

    Route::get('/permissions/reference', [PermissionPresetController::class, 'reference'])
        ->middleware('can:can manage workers')
        ->name('permissions.reference');
    Route::resource('permission-presets', PermissionPresetController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->middleware('role:artwork admin');

    Route::post('/shift-qualifications/reorder', [ShiftQualificationController::class, 'reorder'])
        ->name('shift-qualifications.reorder')
        ->middleware('shift-settings-area:general,edit');

    Route::resource('shift-qualifications', ShiftQualificationController::class)->only(
        [
            'store',
            'update',
            'destroy'
        ]
    )->middleware('shift-settings-area:general,edit');

    Route::get('/shift-history', [ShiftHistoryController::class, 'index'])
        ->name('shift.history.index')
        ->can('can view shift plan');

    // Excel-Export des Schichtverlaufs — gleiche Filter und Rechte wie das Modal
    Route::get('/shift-history/export', [ShiftHistoryController::class, 'export'])
        ->name('shift-history.export')
        ->can('can view shift plan');

    Route::get('/event/standard-values', [EventController::class, 'standardEventValues'])
        ->middleware('can:change event settings')
        ->name('event.standard.values');

    Route::patch('/event/standard-values/update', [EventController::class, 'saveStandardEventValues'])
        ->middleware('can:change event settings')
        ->name('event.standard.values.update');

    Route::group([
        'prefix' => 'day-service',
        'middleware' => 'shift-settings-area:day-services,view',
    ], function (): void {
        Route::get('index', [DayServiceController::class, 'index'])->name('day-service.index');
        Route::post('store', [
            DayServiceController::class,
            'store',
        ])->middleware('shift-settings-area:day-services,edit')->name('day-service.store');
        Route::patch('update/{dayService}', [DayServiceController::class, 'update'])
            ->middleware('shift-settings-area:day-services,edit')
            ->name('day-service.update');
        Route::delete('destroy/{dayService}', [DayServiceController::class, 'destroy'])
            ->middleware('shift-settings-area:day-services,edit')
            ->name('day-service.destroy');
    });

    Route::group(['prefix' => 'settings'], function (): void {
        // lightweight list of tabs for client-side selection (OwnTasks checklist creation) — bewusst ohne
        // Settings-Recht
        Route::get('tab/list', [ProjectTabController::class, 'list'])
            ->name('tab.list');
        Route::group(['prefix' => 'tab', 'middleware' => 'can:change project settings'], function (): void {
            Route::get('index', [ProjectTabController::class, 'index'])
                ->name('tab.index');
            Route::post('/{projectTab}/update/component/order', [ProjectTabController::class,
                'updateComponentOrder'])
                ->name('tab.update.component.order');
            //tab.add.component
            Route::post('/{projectTab}/add/component', [ProjectTabController::class,
                'addComponent'])->name('tab.add.component');
            // tab.remove.component
            Route::delete('/{projectTab}/remove/component', [
                ProjectTabController::class,
                'removeComponent'
            ])->name('tab.remove.component');

            // post tab.update.component.note
            Route::patch('/{componentInTab}/update/component/note', [
                ProjectTabController::class,
                'updateComponentNote',
            ])
                ->name('tab.update.component.note');

            // post project-management-builder.add.disclosure.component
            Route::post('/add/disclosure/component', [ProjectTabController::class, 'addDisclosureComponent'])
                ->name('project-management-builder.add.disclosure.component');

            // post project-management-builder.add.disclosure.component.with.scopes
            Route::post('/add/disclosure/component/with/scopes', [
                ProjectTabController::class,
                'addDisclosureComponentWithScopes',
            ])
                ->name('project-management-builder.add.disclosure.component.with.scopes');

            // tab.destroy
            Route::delete('/{projectTab}/destroy', [ProjectTabController::class, 'destroy'])
                ->name('tab.destroy');
            // tab.update
            Route::patch('/{projectTab}/update', [ProjectTabController::class, 'update'])
                ->name('tab.update');

            //delete tab.remove.component.in.disclosure
            Route::delete('/remove/component/disclosure', [
                ProjectTabController::class,
                'removeComponentFormDisclosure',
            ])
                ->name('tab.remove.component.in.disclosure');

            // tab.store
            Route::post('/store', [ProjectTabController::class, 'store'])->name('tab.store');
            // tab.templates.apply — Tab aus Vorlage anlegen (ergibt normalen Tab + normale Komponenten)
            Route::post('/templates/{template}/apply', [ProjectTabController::class, 'applyTemplate'])
                ->name('tab.templates.apply');
            //tab.reorder
            Route::post('/reorder', [ProjectTabController::class, 'reorder'])
                ->name('tab.reorder');
            //tab.add.component.sidebar
            Route::post(
                '/{projectTabSidebarTab}/add/component/sidebar',
                [ProjectTabController::class,
                    'addComponentSidebar']
            )
                ->name('tab.add.component.sidebar');
            // tab.add.component.with.scopes
            Route::post('/{projectTab}/add/component/with/scopes', [
                ProjectTabController::class,
                'addComponentWithScopes'
            ])->name('tab.add.component.with.scopes');

            // tab.update.component.scope
            Route::patch('/component-in-tab/{componentInTab}/update-scope', [
                ProjectTabController::class,
                'updateComponentScope'
            ])->name('tab.update.component.scope');

            // Upload-Bereiche der Dateiupload-Komponente: erlaubte Typen, Größe, Anzahl
            Route::patch('/component-in-tab/{componentInTab}/upload-settings', [
                ProjectTabController::class,
                'updateUploadSettings'
            ])->name('tab.update.component.upload-settings');
            Route::patch('/disclosure-component/{disclosureComponent}/upload-settings', [
                ProjectTabController::class,
                'updateFolderUploadSettings'
            ])->name('tab.update.disclosure-component.upload-settings');

            // patch tab.update.default
            Route::patch('/{projectTab}/update/default', [ProjectTabController::class, 'updateDefault'])
                ->name('tab.update.default');
        });
        // project.tab.component.update — Projektwerte einer Komponente schreiben: Projektrecht, kein Settings-Recht
        Route::patch('component/{project}/{component}/update', [ProjectComponentValueController::class,
            'update'])
            ->name('project.tab.component.update');
        // project.tab.component.value — Wert nachladen nach Broadcast (data.updated trägt nur Kennungen)
        Route::get('component/{project}/{component}/value', [ProjectComponentValueController::class,
            'value'])
            ->name('project.tab.component.value');
        Route::group(['prefix' => 'component', 'middleware' => 'can:change project settings'], function (): void {
            // index
            Route::get('index', [ComponentController::class, 'index'])
                ->name('component.index');
            // component.show - lazy load single component with relations
            Route::get('/{component}', [ComponentController::class, 'show'])
                ->name('component.show');
            //component.store
            Route::post('/store', [ComponentController::class, 'store'])
                ->name('component.store');
            //component.update
            Route::patch('/{component}/update', [ComponentController::class, 'update'])
                ->name('component.update');
            // component.destroy
            Route::delete('/{component}/destroy', [ComponentController::class, 'destroy'])
                ->name('component.destroy');
        });
        // Sidebar-Konfiguration der Projekt-Tabs ist globale Projekt-Einstellung (wie 'tab' und 'component')
        Route::group(['prefix' => 'sidebar', 'middleware' => 'can:change project settings'], function (): void {
            Route::delete('/component/{sidebarTabComponent}/remove', [
                SidebarTabComponentController::class,
                'removeComponent'
            ])
                ->name('sidebar.component.remove');
            //tab.sidebar.update
            Route::patch('/{projectTabSidebarTab}/update', [ProjectTabSidebarTabController::class,
                'update'])
                ->name('tab.sidebar.update');

            //tab.sidebar.store
            Route::post('/{projectTab}/store', [ProjectTabSidebarTabController::class, 'store'])
                ->name('tab.sidebar.store');
            //sidebar.tab.destroy
            Route::delete('/{projectTabSidebarTab}/destroy', [ProjectTabSidebarTabController::class, 'destroy'])
                ->name('sidebar.tab.destroy');
            //sidebar.tab.update.component.order
            Route::post('/{projectTabSidebarTab}/update/component/order', [
                ProjectTabSidebarTabController::class,
                'updateComponentOrder'
            ])
                ->name('sidebar.tab.update.component.order');
            // tab.sidebar.update
            Route::patch('/{projectTabSidebarTab}/update', [ProjectTabSidebarTabController::class,
                'update'])
                ->name('tab.sidebar.update');
            //sidebar.tab.reorder
            Route::post('/reorder', [ProjectTabSidebarTabController::class,
                'reorder'])
                ->name('sidebar.tab.reorder');
        });

        // PROZESSBAUKASTEN (Regeln aus WENN und DANN, Version 1.0 Terminketten): eigene Seite im Menü "System"
        Route::group([
            'prefix' => 'process-builder',
            'middleware' => 'can:' . PermissionEnum::PROCESS_RULES_MANAGE->value,
        ], function (): void {
            Route::get('/', [\Artwork\Modules\Process\Http\Controllers\ProcessRuleController::class, 'index'])
                ->name('process-builder.index');
            Route::post('/', [\Artwork\Modules\Process\Http\Controllers\ProcessRuleController::class, 'store'])
                ->name('process-builder.store');
            Route::post('/test', [\Artwork\Modules\Process\Http\Controllers\ProcessRuleController::class, 'test'])
                ->name('process-builder.test');
            Route::post(
                '/reorder',
                [\Artwork\Modules\Process\Http\Controllers\ProcessRuleController::class, 'reorder']
            )->name('process-builder.reorder');
            Route::put(
                '/{processRule}',
                [\Artwork\Modules\Process\Http\Controllers\ProcessRuleController::class, 'update']
            )->name('process-builder.update');
            Route::post(
                '/{processRule}/duplicate',
                [\Artwork\Modules\Process\Http\Controllers\ProcessRuleController::class, 'duplicate']
            )->name('process-builder.duplicate');
            Route::patch(
                '/{processRule}/toggle',
                [\Artwork\Modules\Process\Http\Controllers\ProcessRuleController::class, 'toggle']
            )->name('process-builder.toggle');
            Route::delete(
                '/{processRule}',
                [\Artwork\Modules\Process\Http\Controllers\ProcessRuleController::class, 'destroy']
            )->name('process-builder.destroy');
        });

        Route::group(['prefix' => 'calendar'], function (): void {
            Route::get('/', [CalendarController::class, 'settingIndex'])
                ->middleware('can:change calendar settings')
                ->name('calendar.settings');

            // post: calendar-settings.store
            Route::post('/store', [CalendarController::class, 'storeSettings'])->name('calendar-settings.store');
        });
    });

    Route::group(['prefix' => 'user'], function (): void {
        Route::patch('/{user}/update/checklist/filter', [UserController::class, 'updateChecklistFilter'])
            ->name('user.update.checklist.filter');
        // Autorisierung im Controller (UserPolicy::viewOperationPlan): eigener Plan
        // via "can view own roster", fremde Pläne via Dienstplan-Sichtrechte
        Route::get('/{user}/own/operation/plan', [UserController::class, 'operationPlan'])
            ->name('user.operationPlan');
        Route::post('/{user}/toggle/compactMode', [UserController::class, 'compactMode'])
            ->name('user.compact.mode.toggle');
        Route::post('/{user}/toggle/showProjectTeamNames', [UserController::class, 'toggleShowProjectTeamNames'])
            ->name('user.show.project.team.names.toggle');
        // user.update.show_crafts
        Route::patch('/{user}/update/show/crafts', [UserController::class, 'updateShowCrafts'])
            ->name('user.update.show_crafts');
        Route::patch(
            '/{user}/update/show/shift-qualifications',
            [
                UserController::class,
                'updateShowShiftQualifications'
            ]
        )->name('user.update.show_shift-qualifications');
        Route::patch(
            '/{user}/update/shift-plan-user-sort-by',
            [
                UserController::class, 'updateShiftPlanUserSortBy'
            ]
        )->name('user.update.shiftPlanUserSortBy');
        Route::patch(
            '/{user}/update/sort-workers-by-qualification',
            [
                UserController::class, 'updateSortWorkersByQualification'
            ]
        )->name('user.update.sort_workers_by_qualification');
        Route::patch(
            '/{user}/update/closed-qualification-groups',
            [
                UserController::class, 'updateClosedQualificationGroups'
            ]
        )->name('user.update.closed_qualification_groups');
        Route::patch(
            '/{user}/update/show-qualification-duplicates',
            [
                UserController::class, 'updateShowQualificationDuplicates'
            ]
        )->name('user.update.show_qualification_duplicates');

        Route::patch(
            '/{user}/update/shift-tab-user-sort-by',
            [
                UserController::class, 'updateShiftTabUserSortBy'
            ]
        )->name('user.update.shift_tab_sort');


        //user.calendar.go.to.stepper
        Route::patch('/{user}/calendar/go/to/stepper', [UserController::class, 'calendarGoToStepper'])
            ->name('user.calendar.go.to.stepper');

        Route::patch('/{user}/update/userOverviewHeight', [UserController::class, 'updateUserOverviewHeight'])
            ->name('user.update.userOverviewHeight');

        // save user shift calendar abo
        // (DP-16: nur das Anlegen verlangt "Dienstplan abonnieren". Bestehende Abos bleiben unberührt:
        // Ändern, Link erneuern und der Feed selbst laufen ohne dieses Recht weiter.)
        Route::post(
            '/shift/calendar/abo/create',
            [UserShiftCalendarAboController::class, 'store']
        )->middleware('can:' . PermissionEnum::CAN_SUBSCRIBE_SHIFT_CALENDAR->value)
            ->name('user.shift.calendar.abo.create');

        // user.shift.calendar.abo.update
        Route::patch(
            '/shift/calendar/abo/{userShiftCalendarAbo}/update',
            [UserShiftCalendarAboController::class, 'update']
        )->name('user.shift.calendar.abo.update');

        // user.shift.calendar.abo.renew — Widerruf: neuer Feed-Token, alter Link wird ungültig
        // (Besitzer-Prüfung im Controller, wie beim Update-Request)
        Route::delete(
            '/shift/calendar/abo/{userShiftCalendarAbo}/renew',
            [UserShiftCalendarAboController::class, 'destroy']
        )->name('user.shift.calendar.abo.renew');

        // save user calendar abo
        Route::post(
            '/calendar/abo/create',
            [UserCalenderAboController::class, 'store']
        )->name('user.calendar.abo.create');

        // user.shift.calendar.abo.update
        Route::patch(
            '/calendar/abo/{userCalenderAbo}/update',
            [UserCalenderAboController::class, 'update']
        )->name('user.calendar.abo.update');

        // user.calendar.abo.renew — Widerruf: neuer Feed-Token, alter Link wird ungültig
        Route::delete(
            '/calendar/abo/{userCalenderAbo}/renew',
            [UserCalenderAboController::class, 'destroy']
        )->name('user.calendar.abo.renew');
    });

    // Reihenfolge der Projektrollen (bewusst vor der Resource-Route mit {project_role})
    Route::patch('project-roles/reorder', [ProjectRoleController::class, 'reorder'])
        ->middleware('can:change project settings')
        ->name('project-roles.reorder');
    Route::patch(
        'project-roles/document-request-auto-assign',
        [ProjectRoleController::class, 'updateDocumentRequestAutoAssignRole']
    )->middleware('can:change project settings')
        ->name('project-roles.document-request-auto-assign');
    Route::resource('project-roles', ProjectRoleController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->middleware('can:change project settings');

    // route for shift time preset
    Route::group(['prefix' => 'shift-time-preset'], function (): void {
        Route::resource('shift-time-preset', ShiftTimePresetController::class)
            ->middleware('shift-settings-area:general,edit')
            ->only(['store', 'update', 'destroy']);
    });

    // SingleShiftPreset Routes
    Route::get('/single-shift-presets', [
        \Artwork\Modules\Shift\Http\Controllers\SingleShiftPresetController::class,
        'index',
    ])
        ->middleware('shift-settings-area:shift-templates,view')
        ->name('single-shift-presets.index');
    Route::post('/single-shift-presets', [
        \Artwork\Modules\Shift\Http\Controllers\SingleShiftPresetController::class,
        'store',
    ])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('single-shift-presets.store');
    Route::put('/single-shift-presets/{singleShiftPreset}', [
        \Artwork\Modules\Shift\Http\Controllers\SingleShiftPresetController::class,
        'update',
    ])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('single-shift-presets.update');
    Route::delete('/single-shift-presets/{singleShiftPreset}', [
        \Artwork\Modules\Shift\Http\Controllers\SingleShiftPresetController::class,
        'destroy',
    ])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('single-shift-presets.destroy');

    // attach DayService to entity
    Route::post(
        '/day-service/{dayService}/attach/{dayServiceable}',
        [DayServiceController::class, 'attachDayServiceable']
    )
        ->can('can plan shifts')
        ->name('day-service.attach');


    Route::group(['prefix' => 'inventory'], function (): void {
        // Übersicht: Recht "Inventar sehen" (Gate view-inventory). Die Artikel-Endpunkte darunter bleiben offen,
        // weil Materialausgaben und Material-Sets sie auch ohne Übersichtsrecht nutzen.
        Route::get('/', [\Artwork\Modules\Inventory\Http\Controllers\InventoryCategoryController::class, 'index'])
            ->middleware('can:view-inventory')
            ->name('inventory.index');

        Route::get('/category/{inventoryCategory}', [
            \Artwork\Modules\Inventory\Http\Controllers\InventoryCategoryController::class,
            'index',
        ])
            ->middleware('can:view-inventory')
            ->name('inventory.category.show');

        Route::get('/category/{inventoryCategory}/sub/{inventorySubCategory}', [
            \Artwork\Modules\Inventory\Http\Controllers\InventoryCategoryController::class,
            'index',
        ])
            ->middleware('can:view-inventory')
            ->name('inventory.sub.category.show');

        // Excel-Export der gefilterten Artikelübersicht
        Route::get('/articles/export', [
            \Artwork\Modules\Inventory\Http\Controllers\InventoryCategoryController::class,
            'export',
        ])
            ->middleware('can:view-inventory')
            ->name('inventory.articles.export');

        // Sammelaktionen der Artikelübersicht
        Route::post('/articles/bulk-update', [InventoryArticleController::class, 'bulkUpdate'])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory-management.articles.bulk-update');
        Route::post('/articles/bulk-delete', [InventoryArticleController::class, 'bulkDestroy'])
            ->middleware('can:' . PermissionEnum::INVENTORY_DELETE->value)
            ->name('inventory-management.articles.bulk-delete');

        // post inventory-management.articles.store
        Route::post('/articles/store', [InventoryArticleController::class, 'store'])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory-management.articles.store');

        // patch inventory-management.articles.update
        Route::patch('/articles/{inventoryArticle}/update', [InventoryArticleController::class, 'update'])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory-management.articles.update');

        // patch inventory-management.articles.update-field (inline autosave)
        Route::patch('/articles/{inventoryArticle}/update-field', [InventoryArticleController::class, 'updateField'])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory-management.articles.update-field');

        // patch inventory-management.articles.detailed.update-field (inline autosave for detailed articles)
        Route::patch('/articles/detailed/{inventoryDetailedQuantityArticle}/update-field', [
            InventoryArticleController::class,
            'updateDetailedArticleField',
        ])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory-management.articles.detailed.update-field');

        // patch inventory-management.articles.detailed.update-property (inline autosave for detailed article
        // properties)
        Route::patch('/articles/detailed/{inventoryDetailedQuantityArticle}/update-property', [
            InventoryArticleController::class,
            'updateDetailedArticlePropertyValue',
        ])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory-management.articles.detailed.update-property');

        // File uploads for article properties of type "file" (single file per property/article)
        Route::post('/articles/property-file/upload', [
            \Artwork\Modules\Inventory\Http\Controllers\InventoryArticlePropertyFileController::class,
            'upload',
        ])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory-management.articles.property-file.upload');
        Route::get('/articles/property-file/download', [
            \Artwork\Modules\Inventory\Http\Controllers\InventoryArticlePropertyFileController::class,
            'download',
        ])
            ->name('inventory-management.articles.property-file.download');
        Route::delete('/articles/property-file/delete', [
            \Artwork\Modules\Inventory\Http\Controllers\InventoryArticlePropertyFileController::class,
            'destroy',
        ])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory-management.articles.property-file.delete');

        // delete articles.destroy
        Route::delete('/articles/{inventoryArticle}/destroy', [InventoryArticleController::class, 'destroy'])
            ->middleware('can:' . PermissionEnum::INVENTORY_DELETE->value)
            ->name('articles.destroy');

        // Warnhinweis vor dem Löschen: künftige Ausgaben, in denen der Artikel reserviert ist
        Route::get('/articles/{inventoryArticle}/future-issues', [InventoryArticleController::class, 'futureIssues'])
            ->middleware('can:' . PermissionEnum::INVENTORY_DELETE->value)
            ->name('articles.future-issues');

        // get inventory.articles.trash
        Route::get('/articles/trash', [InventoryArticleController::class, 'indexTrash'])
            ->middleware('can:' . PermissionEnum::INVENTORY_DELETE->value)
            ->name('inventory.articles.trash');

        // delete articles.forceDelete
        Route::delete('/articles/force-all', [InventoryArticleController::class, 'forceDeleteAll'])
            ->middleware('can:' . PermissionEnum::INVENTORY_DELETE->value)
            ->name('articles.forceDeleteAll');
        Route::delete('/articles/{inventoryArticle}/forceDelete', [InventoryArticleController::class, 'forceDelete'])
            ->middleware('can:' . PermissionEnum::INVENTORY_DELETE->value)
            ->name('articles.forceDelete');

        // patch articles.restore
        Route::patch('/articles/{inventoryArticle}/restore', [InventoryArticleController::class, 'restore'])
            ->middleware('can:' . PermissionEnum::INVENTORY_DELETE->value)
            ->name('articles.restore');

        Route::get('/articles/{inventoryArticle}/detail', [InventoryArticleController::class, 'detail'])
            ->whereNumber('inventoryArticle')
            ->name('inventory.articles.detail');

        // Kennungen (Data Matrix, später QR-Code/Barcode/RFID). Lesen und Auflösen bleiben offen wie die
        // übrigen Artikel-Endpunkte; Anlegen, Löschen und Drucken brauchen das Bearbeiten-Recht.
        Route::get('/articles/{inventoryArticle}/identifiers', [InventoryIdentifierController::class, 'index'])
            ->name('inventory.identifiers.index');
        Route::post('/identifiers/resolve', [InventoryIdentifierController::class, 'resolve'])
            ->middleware('throttle:240,1,identifier-resolve')
            ->name('inventory.identifiers.resolve');
        Route::post('/identifiers', [InventoryIdentifierController::class, 'store'])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory.identifiers.store');
        Route::post('/identifiers/assignable', [InventoryIdentifierController::class, 'assignable'])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory.identifiers.assignable');
        Route::delete('/identifiers/{inventoryIdentifier}', [InventoryIdentifierController::class, 'destroy'])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory.identifiers.destroy');
        Route::post('/identifiers/labels', [InventoryIdentifierController::class, 'labels'])
            ->middleware('can:' . PermissionEnum::INVENTORY_CREATE_EDIT->value)
            ->name('inventory.identifiers.labels');

        // Anfragen aus dem öffentlichen Shop: ansehen, in eine Ausgabe übernehmen oder ablehnen
        // (Recht "Verleih" oder Inventardisposition)
        Route::middleware('can:work-rental-desk')->group(function (): void {
            Route::get('/shop-requests', [
                \Artwork\Modules\Inventory\Http\Controllers\InventoryShopRequestController::class,
                'index',
            ])->name('inventory.shop-requests.index');
            Route::get('/shop-requests/count', [
                \Artwork\Modules\Inventory\Http\Controllers\InventoryShopRequestController::class,
                'count',
            ])->name('inventory.shop-requests.count');
            Route::post('/shop-requests/{inventoryShopRequest}/decline', [
                \Artwork\Modules\Inventory\Http\Controllers\InventoryShopRequestController::class,
                'decline',
            ])->name('inventory.shop-requests.decline');
            Route::post('/shop-requests/{inventoryShopRequest}/reopen', [
                \Artwork\Modules\Inventory\Http\Controllers\InventoryShopRequestController::class,
                'reopen',
            ])->name('inventory.shop-requests.reopen');
        });

        //inventory.filter.store
        Route::post('/filter/store', [InventoryUserFilterController::class, 'store'])
            ->name('inventory.filter.store');

        // get articles form api
        Route::get('/articles/', [InventoryArticleController::class, 'loadArticlesByFilter'])
            ->name('inventory.articles.api');

        // Nutzungsdaten für UsageModal eines Artikels an einem Tag
        Route::get('/articles/usage', [InventoryArticleController::class, 'usageData'])
            ->name('inventory.articles.usage');

        // Side-panel cell-detail JSON endpoint (B8: replaces Inertia partial reload)
        // Nur für die Inventarplanung (gleiches Recht wie die Planungsseite), liefert volle Ausgabedaten
        Route::get('/articles/planning-cell', [InventoryArticleController::class, 'planningCellDetails'])
            ->middleware('can:' . PermissionEnum::INVENTORY_DISPOSITION->value)
            ->name('inventory.articles.planning-cell');

        // Update user's inventory grid layout preference
        Route::post('/update-grid-layout', [InventoryCategoryController::class, 'updateInventoryGridLayout'])
            ->name('inventory.update-grid-layout');

        // Update user's inventory "hide article images" preference
        Route::post('/update-hide-images', [InventoryCategoryController::class, 'updateInventoryHideImages'])
            ->name('inventory.update-hide-images');
    });


    Route::group(['prefix' => 'basket'], function (): void {
        // inventory.basket.add
        Route::post('/add', [
            \Artwork\Modules\Inventory\Http\Controllers\ProductBasketArticleController::class,
            'store',
        ])
            ->name('inventory.basket.add');

        // inventory.product_basket.get_baskets
        Route::get('/get_baskets', [
            \Artwork\Modules\Inventory\Http\Controllers\ProductBasketController::class,
            'index',
        ])
            ->name('inventory.product_basket.get_baskets');

        // inventory.product_basket.update_quantity
        Route::post('/update_quantity/{basketArticle}', [
            \Artwork\Modules\Inventory\Http\Controllers\ProductBasketArticleController::class,
            'updateQuantity',
        ])
            ->name('inventory.product_basket.update_quantity');
        Route::post('/update_quantity/{basketArticle}/single', [
            \Artwork\Modules\Inventory\Http\Controllers\ProductBasketArticleController::class,
            'updateQuantitySingle',
        ])
            ->name('inventory.product_basket.update_quantity.single');

        Route::delete('/{basketArticle}', [
            \Artwork\Modules\Inventory\Http\Controllers\ProductBasketArticleController::class,
            'destroy',
        ])
            ->name('inventory.product_basket.remove');

        // inventory.product_basket.remove_articles
        Route::post('/remove_articles/{productBasket}', [
            \Artwork\Modules\Inventory\Http\Controllers\ProductBasketArticleController::class,
            'removeArticles',
        ])
            ->name('inventory.product_basket.remove_articles');
    });



    // Herstellerliste mit Kontaktdaten: gleiches Recht wie Pflege und Menü
    Route::resource('manufacturers', ManufacturerController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->middleware('can:inventory.settings');
    // Hinweis: Manufacturer-Menü ist im Frontend mit 'inventory.settings' gegated -> deckungsgleich.

    // External access global settings (admin only)
    Route::middleware('role:' . \Artwork\Modules\Role\Enums\RoleEnum::ARTWORK_ADMIN->value)
        ->prefix('settings/external-access')
        ->name('settings.external-access.')
        ->group(function (): void {
            Route::get('/', [ExternalAccessSettingsController::class, 'index'])->name('index');
            Route::patch('/', [ExternalAccessSettingsController::class, 'update'])->name('update');
            Route::post('recipients', [ExternalAccessSettingsController::class, 'addRecipient'])
                ->name('recipients.add');
            Route::patch('recipients/{recipient}', [ExternalAccessSettingsController::class, 'updateRecipient'])
                ->name('recipients.update');
            Route::delete('recipients/{recipient}', [ExternalAccessSettingsController::class, 'removeRecipient'])
                ->name('recipients.remove');
        });

    // CRM Routes
    Route::group(['prefix' => 'crm'], function (): void {
        Route::get('/', [CrmController::class, 'index'])->middleware('can:can view crm')->name('crm.index');

        // Import routes (before contacts to avoid {crmContact} param conflict)
        Route::get('/import', [CrmImportController::class, 'showUpload'])->name('crm.import');
        Route::post('/import/upload', [CrmImportController::class, 'upload'])->name('crm.import.upload');
        Route::post('/import/map-types', [CrmImportController::class, 'mapTypes'])->name('crm.import.map-types');
        Route::get('/import/column-values/{columnIndex}', [
            CrmImportController::class,
            'columnValues',
        ])->name('crm.import.column-values');
        Route::post('/import/execute', [CrmImportController::class, 'execute'])->name('crm.import.execute');
        Route::delete('/import', [CrmImportController::class, 'cancel'])->name('crm.import.cancel');

        // Export
        Route::post('/export', [CrmExportController::class, 'export'])->name('crm.export');

        // Duplikate finden & zusammenführen
        Route::get('/duplicates', [\Artwork\Modules\Crm\Http\Controllers\CrmDuplicateController::class, 'index'])
            ->middleware('can:crm manager')->name('crm.duplicates');
        Route::post('/duplicates/merge', [\Artwork\Modules\Crm\Http\Controllers\CrmDuplicateController::class, 'merge'])
            ->middleware('can:crm manager')->name('crm.duplicates.merge');
        Route::post('/duplicates/merge-all', [
            \Artwork\Modules\Crm\Http\Controllers\CrmDuplicateController::class,
            'mergeAll',
        ])
            ->middleware('can:crm manager')->name('crm.duplicates.merge-all');

        // Verknüpfungen eines Kontakts mit Organisationen bzw. einer Organisation mit ihren Kontakten
        Route::get('/contacts/{crmContact}/links', [
            \Artwork\Modules\Crm\Http\Controllers\CrmContactLinkController::class,
            'index',
        ])->middleware('can:can view crm')->name('crm.contacts.links.index');
        Route::post('/contacts/{crmContact}/links', [
            \Artwork\Modules\Crm\Http\Controllers\CrmContactLinkController::class,
            'store',
        ])->middleware('can:can view crm')->name('crm.contacts.links.store');
        Route::patch('/contacts/{crmContact}/links/{crmContactLink}', [
            \Artwork\Modules\Crm\Http\Controllers\CrmContactLinkController::class,
            'update',
        ])->middleware('can:can view crm')->name('crm.contacts.links.update');
        Route::delete('/contacts/{crmContact}/links/{crmContactLink}', [
            \Artwork\Modules\Crm\Http\Controllers\CrmContactLinkController::class,
            'destroy',
        ])->middleware('can:can view crm')->name('crm.contacts.links.destroy');
        // Weitere Kontakttypen eines Kontakts
        Route::post('/contacts/{crmContact}/types', [CrmContactController::class, 'addType'])
            ->middleware('can:crm manager')->name('crm.contacts.types.add');
        Route::delete('/contacts/{crmContact}/types/{crmContactType}', [CrmContactController::class, 'removeType'])
            ->middleware('can:crm manager')->name('crm.contacts.types.remove');

        // Lookups werden auch außerhalb des CRM genutzt → Gate crm.contacts.lookup (AuthServiceProvider)
        Route::get('/contacts-search', [CrmContactController::class, 'search'])
            ->middleware('can:crm.contacts.lookup')->name('crm.contacts.search');
        // Papierkorb — muss vor den /contacts/{crmContact}-Routen stehen!
        Route::get('/contacts/trashed', [CrmContactController::class, 'getTrashed'])
            ->middleware('can:crm manager')->name('crm.contacts.trashed');
        Route::delete('/contacts/force-all', [CrmContactController::class, 'forceDeleteAll'])
            ->middleware('can:crm manager')->name('crm.contacts.force.all');
        Route::delete('/contacts/{id}/force', [CrmContactController::class, 'forceDelete'])
            ->middleware('can:crm manager')->name('crm.contacts.force');
        Route::patch('/contacts/{id}/restore', [CrmContactController::class, 'restore'])
            ->middleware('can:crm manager')->name('crm.contacts.restore');
        Route::get('/contact-mask', [CrmContactController::class, 'createMask'])
            ->middleware('can:can view crm')->name('crm.contacts.mask');
        // Ausleihen aus dem Fundus im Kontaktprofil (nur mit Verleih-Arbeitsplatz)
        Route::get('/contacts/{crmContact}/rentals', [ExternalIssueController::class, 'contactRentals'])
            ->middleware('can:can view crm')->name('crm.contacts.rentals');
        Route::get('/contacts/{crmContact}/data', [CrmContactController::class, 'getData'])
            ->middleware('can:crm.contacts.lookup')->name('crm.contacts.data');
        // Tooltip bekommt den Kontakt mit: Mitglieder eines sichtbaren Projektteams sind auch ohne Lookup-Recht erlaubt
        Route::get('/contacts/{crmContact}/tooltip', [
            CrmContactController::class,
            'tooltipInfo',
        ])->middleware('can:crm.contacts.lookup,crmContact')->name('crm.contacts.tooltip');
        Route::get('/contacts/{crmContact}/ticketing', [TicketingCustomerController::class, 'show'])
            ->middleware('can:can view crm')->name('crm.contacts.ticketing');
        Route::post('/ticketing-customers/sync', [TicketingCustomerController::class, 'sync'])
            ->middleware('can:crm manager')->name('crm.ticketing-customers.sync');
        Route::get('/contacts/{crmContact}', [
            CrmController::class,
            'show',
        ])->middleware('can:can view crm')->name('crm.contacts.show');
        // Frontend gated die Kontakt-Aktionen auf 'can view crm' (Seitenzugang); Backend daran
        // angleichen, um keine Lese-CRM-User auszusperren. Schützt weiterhin Nicht-CRM-User
        // vor gefälschten Requests. Strenger ('crm manager') wäre eine Produktentscheidung.
        Route::post('/contacts', [CrmContactController::class, 'store'])
            ->middleware('can:can view crm')->name('crm.contacts.store');
        Route::post('/contacts/bulk-delete', [CrmContactController::class, 'bulkDestroy'])
            ->middleware('can:crm manager')->name('crm.contacts.bulk-destroy');
        Route::patch('/contacts/{crmContact}/type', [CrmContactController::class, 'changeType'])
            ->middleware('can:crm manager')->name('crm.contacts.change-type');
        Route::patch('/contacts/{crmContact}', [CrmContactController::class, 'update'])
            ->middleware('can:can view crm')->name('crm.contacts.update');
        Route::delete('/contacts/{crmContact}', [CrmContactController::class, 'destroy'])
            ->middleware('can:crm manager')->name('crm.contacts.destroy');
        // Profilbild/Eigenschaftsdateien: Gruppen-Editrecht im Controller; Zimmertypen: nur CRM-Verwaltung.
        Route::post('/contacts/{crmContact}/profile-image', [
            CrmContactController::class,
            'updateProfileImage',
        ])->middleware('can:can view crm')->name('crm.contacts.profile-image');
        Route::post('/contacts/{crmContact}/property-file', [
            CrmContactController::class,
            'uploadPropertyFile',
        ])->middleware('can:can view crm')->name('crm.contacts.property-file.upload');
        Route::delete('/contacts/{crmContact}/property-file', [
            CrmContactController::class,
            'deletePropertyFile',
        ])->middleware('can:can view crm')->name('crm.contacts.property-file.delete');
        Route::patch('/contacts/{crmContact}/property-file', [
            CrmContactController::class,
            'renamePropertyFile',
        ])->middleware('can:can view crm')->name('crm.contacts.property-file.rename');
        // Eigenschaftsdateien liegen privat: Download nur hier (Gruppen-Sichtbarkeit im Controller)
        Route::get('/contacts/{crmContact}/property-file/{property}', [
            CrmContactController::class,
            'downloadPropertyFile',
        ])->middleware('can:can view crm')->name('crm.contacts.property-file.download');
        Route::patch('/contacts/{crmContact}/room-types', [
            CrmContactController::class,
            'updateRoomTypes',
        ])->middleware('can:crm manager')->name('crm.contacts.room-types.update');
        Route::post('/contacts/{crmContact}/room-types', [
            CrmContactController::class,
            'storeRoomType',
        ])->middleware('can:crm manager')->name('crm.contacts.room-types.store');
        Route::patch('/contacts/{crmContact}/room-types/{roomType}/name', [
            CrmContactController::class,
            'updateRoomTypeName',
        ])->middleware('can:crm manager')->name('crm.contacts.room-types.update-name');
        Route::delete('/contacts/{crmContact}/room-types/{roomType}', [
            CrmContactController::class,
            'destroyRoomType',
        ])->middleware('can:crm manager')->name('crm.contacts.room-types.destroy');

        // External access invitations (requires the "invite externals" permission, enforced in the request)
        Route::post('/externals/invitations', [ExternalInvitationController::class, 'store'])
            ->name('crm.externals.invitations.store');
        Route::get('/externals/contact-types', [ExternalInvitationController::class, 'contactTypes'])
            ->name('crm.externals.contact-types.index');
        Route::get('/externals/contact-types/{crmContactType}/requirements', [
            ExternalInvitationController::class, 'showContactTypeRequirements',
        ])->name('crm.externals.contact-types.requirements');
        Route::get('/externals/contacts/{crmContact}/invite-info', [ExternalInvitationController::class, 'inviteInfo'])
            ->name('crm.externals.contacts.invite-info');

        // External self-edit submission review (Inviter/Admin authorization enforced in service)
        Route::prefix('contacts/{contact}/external-submissions')
            ->name('crm.contacts.external-submissions.')
            ->group(function (): void {
                Route::get('/', [ExternalSubmissionReviewController::class, 'index'])->name('index');
                Route::get('{submission}', [ExternalSubmissionReviewController::class, 'show'])->name('show');
                // Vorgeschlagene Datei einer Upload-Änderung (Prüfrecht im Controller)
                Route::get('{submission}/changes/{fieldChange}/file', [
                    ExternalSubmissionReviewController::class,
                    'proposedFile',
                ])->whereNumber('fieldChange')->name('proposed-file');
                Route::post('{submission}/approve-all', [ExternalSubmissionReviewController::class, 'approveAll'])
                    ->name('approve-all');
                Route::post('{submission}/reject-all', [ExternalSubmissionReviewController::class, 'rejectAll'])
                    ->name('reject-all');
                Route::post('{submission}/partial-decisions', [
                    ExternalSubmissionReviewController::class,
                    'partialDecisions',
                ])
                    ->name('partial-decisions');
            });

        // External access management UI (CRM_VIEW to view; manage/relink enforced via policy)
        Route::prefix('external-access')->name('crm.external-access.')->group(function (): void {
            Route::get('/', [ExternalAccessManagementController::class, 'index'])
                ->middleware('can:' . PermissionEnum::CRM_VIEW->value)
                ->name('index');
            Route::get('{access}', [ExternalAccessManagementController::class, 'show'])->name('show');
            Route::patch('{access}/crm-access', [ExternalAccessManagementController::class, 'extendCrmAccess'])
                ->name('extend-crm-access');
            Route::post('{access}/revoke', [ExternalAccessManagementController::class, 'revoke'])->name('revoke');
            Route::post('{access}/reactivate', [ExternalAccessManagementController::class, 'reactivate'])
                ->name('reactivate');
            Route::patch('{access}/scopes/{scope}', [ExternalAccessManagementController::class, 'updateScope'])
                ->name('scope.update');
            Route::post('{access}/scopes/{scope}/end', [ExternalAccessManagementController::class, 'endScope'])
                ->name('scope.end');
            Route::post('{access}/relink', [ExternalAccessManagementController::class, 'relink'])->name('relink');
            Route::post('{access}/resend-invitation', [ExternalAccessManagementController::class, 'resendInvitation'])
                ->name('resend-invitation');
        });

        Route::group(['prefix' => 'settings', 'middleware' => 'can:crm manager'], function (): void {
            Route::get('/', [CrmSettingsController::class, 'index'])->name('crm.settings.index');
            Route::post('/types', [CrmContactTypeController::class, 'store'])->name('crm.types.store');
            Route::patch('/types/reorder', [CrmContactTypeController::class, 'reorder'])->name('crm.types.reorder');
            Route::patch('/types/{crmContactType}/properties', [
                CrmContactTypeController::class,
                'syncProperties',
            ])->name('crm.types.sync-properties');
            Route::patch('/types/{crmContactType}', [
                CrmContactTypeController::class,
                'update',
            ])->name('crm.types.update');
            Route::delete('/types/{crmContactType}', [
                CrmContactTypeController::class,
                'destroy',
            ])->name('crm.types.destroy');
            Route::post('/groups', [CrmPropertyGroupController::class, 'store'])->name('crm.groups.store');
            Route::patch('/groups/reorder', [CrmPropertyGroupController::class, 'reorder'])->name('crm.groups.reorder');
            Route::patch('/groups/{crmPropertyGroup}', [
                CrmPropertyGroupController::class,
                'update',
            ])->name('crm.groups.update');
            Route::delete('/groups/{crmPropertyGroup}', [
                CrmPropertyGroupController::class,
                'destroy',
            ])->name('crm.groups.destroy');
            Route::patch('/groups/{crmPropertyGroup}/permissions', [
                CrmPropertyGroupController::class,
                'updatePermissions',
            ])->name('crm.groups.permissions');
            Route::post('/properties', [CrmPropertyController::class, 'store'])->name('crm.properties.store');
            Route::patch('/properties/reorder', [
                CrmPropertyController::class,
                'reorder',
            ])->name('crm.properties.reorder');
            Route::patch('/properties/{crmProperty}', [
                CrmPropertyController::class,
                'update',
            ])->name('crm.properties.update');
            Route::delete('/properties/{crmProperty}', [
                CrmPropertyController::class,
                'destroy',
            ])->name('crm.properties.destroy');
        });
    });

    Route::group(['prefix' => 'planning-event-calendar'], function (): void {
        Route::get('/', [EventController::class, 'viewPlanningCalendar'])->name('planning-event-calendar.index');
    });


    //remove.day.service.from.user
    Route::patch(
        '/day-service/remove/{dayServiceable}',
        [DayServiceController::class, 'removeDayServiceable']
    )
        ->can('can plan shifts')
        ->name('remove.day.service.from.user');

    Route::group(['prefix' => 'inventory-management'], function (): void {

        Route::get('/article/planning', [InventoryArticleController::class, 'index'])
            ->middleware('can:' . PermissionEnum::INVENTORY_DISPOSITION->value)
            ->name('inventory-management.article.planning');

        Route::group(
            ['prefix' => 'settings', 'middleware' => 'can:' . PermissionEnum::INVENTORY_SETTINGS->value],
            function (): void {

                Route::get('/general', [GeneralSettingsController::class, 'inventoryGeneral'])
                ->name('inventory-management.settings.general');

                Route::patch('/general/detailed-articles-always-quantity-one', [
                    GeneralSettingsController::class,
                    'updateInventoryDetailedArticlesAlwaysQuantityOne',
                ])
                ->name('inventory-management.settings.general.update-detailed-articles-always-quantity-one');

                Route::patch('/general/inventory-display-settings', [
                    GeneralSettingsController::class,
                    'updateInventoryDisplaySettings',
                ])
                ->name('inventory-management.settings.general.update-inventory-display-settings');

                Route::patch('/general/article-image-max-size', [
                    GeneralSettingsController::class,
                    'updateInventoryArticleImageMaxSize',
                ])
                ->name('inventory-management.settings.general.update-article-image-max-size');

                Route::patch('/general/article-image-keep-original', [
                    GeneralSettingsController::class,
                    'updateInventoryArticleImageKeepOriginal',
                ])
                ->name('inventory-management.settings.general.update-article-image-keep-original');

                Route::get('/general/article-image-optimization', [
                    InventoryImageOptimizationController::class,
                    'status',
                ])
                ->name('inventory-management.settings.general.article-image-optimization.status');

                Route::patch('/general/identifiers', [InventoryIdentifierController::class, 'updateSettings'])
                ->name('inventory-management.settings.general.update-identifiers');

                Route::patch('/general/shop', [
                    \Artwork\Modules\Inventory\Http\Controllers\InventoryLendingSettingsController::class,
                    'updateShop',
                ])
                ->name('inventory-management.settings.general.update-shop');

                Route::patch('/general/rental', [
                    \Artwork\Modules\Inventory\Http\Controllers\InventoryLendingSettingsController::class,
                    'updateRental',
                ])
                ->name('inventory-management.settings.general.update-rental');

                Route::patch('/general/pricing', [
                    \Artwork\Modules\Inventory\Http\Controllers\InventoryLendingSettingsController::class,
                    'updatePricing',
                ])
                ->name('inventory-management.settings.general.update-pricing');

                Route::get('/categories', [InventoryCategoryController::class, 'settings'])
                ->name('inventory-management.settings.category');

                Route::get('/status', [InventoryArticleStatusController::class, 'index'])
                ->name('inventory-management.settings.status');

                Route::put('/status/{inventoryArticleStatus}', [InventoryArticleStatusController::class, 'update'])
                ->name('inventory.article-status.update');

                Route::post('/status/reorder', [InventoryArticleStatusController::class, 'reorder'])
                ->name('inventory.article-status.reorder');

                Route::get('/properties', [InventoryArticlePropertiesController::class, 'index'])
                ->name('inventory-management.settings.properties');

            // post create Article Property
                Route::post('/properties/create', [InventoryArticlePropertiesController::class, 'store'])
                ->name('inventory-management.settings.properties.create');

            // delete Article Property
                Route::delete('/properties/{inventoryArticleProperty}', [
                    InventoryArticlePropertiesController::class,
                    'destroy',
                ])
                ->name('inventory-management.settings.properties.delete');

            // patch inventory-management.settings.properties.update
                Route::patch('/properties/{inventoryArticleProperty}/update', [
                    InventoryArticlePropertiesController::class,
                    'update',
                ])
                ->name('inventory-management.settings.properties.update');

            // reorder global property order (Ref 1.41)
                Route::post('/properties/reorder', [InventoryArticlePropertiesController::class, 'reorder'])
                ->name('inventory-management.settings.properties.reorder');

            // in welchen (Unter-)Kategorien eine Eigenschaft geführt wird
                Route::patch('/properties/{inventoryArticleProperty}/assignments', [
                    InventoryArticlePropertiesController::class,
                    'updateAssignments',
                ])
                ->name('inventory-management.settings.properties.assignments');

            // inventory-management.settings.categories.create
                Route::post('/categories/create', [InventoryCategoryController::class, 'store'])
                ->name('inventory-management.settings.categories.create');

            // update inventory-management.settings.categories.update
                Route::patch('/categories/{inventoryCategory}/update', [InventoryCategoryController::class, 'update'])
                ->name('inventory-management.settings.categories.update');

                Route::post('/categories/{inventoryCategory}/duplicate', [
                    InventoryCategoryController::class,
                    'duplicate',
                ])
                ->name('inventory-management.settings.categories.duplicate');

            // delete inventory-management.settings.categories.subcategories.delete
                Route::delete('/sub-categories/{inventorySubCategory}/destroy', [
                    InventorySubCategoryController::class,
                    'destroy',
                ])
                ->name('inventory-management.settings.categories.subcategories.delete');

            // delete categories.destroy
                Route::delete('/categories/{inventoryCategory}/destroy', [
                    InventoryCategoryController::class,
                    'destroy',
                ])
                ->name('inventory-management.settings.categories.delete');
            }
        );
    });

    Route::group(['prefix' => 'searching'], function (): void {
        Route::post('/search/users', [UserController::class, 'scoutSearch'])->name('user.scoutSearch');
        Route::post('/search/workers', [WorkerController::class, 'scoutWorkerSearch'])->name('worker.scoutSearch');
        Route::post('/search/projects', [ProjectController::class, 'scoutSearch'])->name('project.scoutSearch');
        Route::post('/projects/existing', [ProjectController::class, 'filterExistingProjectIds'])
            ->name('project.filterExistingIds');
        // Projektgruppen eines Projekts, Anzeige neben dem Projektnamen im Termin-Modal
        Route::get('/projects/{project}/groups', [ProjectController::class, 'projectGroupNames'])
            ->name('project.groupNames');
        // Unterprojekte einer Gruppe, falls das Basisdaten-Modal sie nicht mitbekommt
        Route::get('/projects/{project}/group-projects', [ProjectController::class, 'projectsOfGroupNames'])
            ->name('project.groupProjectNames');
    });

    Route::group(['prefix' => 'chat'], function (): void {
        // get chat-system.get-chats
        Route::get('/get-chats', [ChatController::class, 'getChats'])->name('chat-system.get-chats');

        // chat-system.get-chat-messages
        Route::get('/get-chat-messages/{chat}', [ChatController::class, 'getChatMessages'])
            ->name('chat-system.get-chat-messages');

        // post chat-system.send-message
        Route::post('/send-message/{chat}', [ChatController::class, 'sendMessage'])
            ->middleware('throttle:60,1')
            ->name('chat-system.send-message');

        // patch chat-system.update-chat (rename group chat)
        Route::patch('/update-chat/{chat}', [ChatController::class, 'update'])->name('chat-system.update-chat');

        // delete chat-system.delete-chat (delete group chat)
        Route::delete('/delete-chat/{chat}', [ChatController::class, 'destroy'])->name('chat-system.delete-chat');

        // post chat-system.leave-chat (eigene Mitgliedschaft aus einem Gruppenchat entfernen)
        Route::post('/leave-chat/{chat}', [ChatController::class, 'leave'])->name('chat-system.leave-chat');
    });

    // Alt-Resource (EditHolidayModal nutzt holidays.update): gleiche Rechte wie der settings/holiday-Block
    Route::resource('holidays', HolidayController::class)
        ->only(['index', 'store', 'update', 'destroy', 'show'])
        ->middleware('can:change event settings');

    Route::group(['prefix' => 'export'], function (): void {
        Route::post(
            '/event-list-or-calendar',
            [EventListOrCalendarExportController::class, 'cacheExportConfiguration']
        )->name('export.cache-filter');
        Route::get(
            '/event-list-xlsx/{cacheToken}',
            [EventListOrCalendarExportController::class, 'downloadEventListXlsx']
        )->name('export.download-event-list-xlsx');
        Route::get(
            '/calendar-xlsx/{cacheToken}',
            [EventListOrCalendarExportController::class, 'downloadCalendarXlsx']
        )->name('export.download-calendar-xlsx');
    });

    Route::group([
        'prefix' => 'project-management-builder',
        'middleware' => 'can:change project settings',
    ], function (): void {
        Route::get('/', [ProjectManagementBuilderController::class, 'index'])
            ->name('project-management-builder.index');

        // patch: project-management-builder.update.order
        Route::patch('/update/order', [ProjectManagementBuilderController::class, 'updateOrder'])
            ->name('project-management-builder.update.order');

        // post project-management-builder.store
        Route::post('/store/{component}', [ProjectManagementBuilderController::class, 'store'])
            ->name('project-management-builder.store');

        // delete project-management-builder.destroy
        Route::delete('/destroy/{component}', [ProjectManagementBuilderController::class, 'destroy'])
            ->name('project-management-builder.destroy');
    });

    // Druckansicht eines Projekts — Projektzugang statt Settings-Recht
    Route::get('/project-print-layout/print/{project}/{projectPrintLayout}', [
        ProjectPrintLayoutController::class,
        'show',
    ])
        ->middleware(CanViewProject::class)
        ->name('project-print-layout.show');
    Route::group([
        'prefix' => 'project-print-layout',
        'middleware' => 'can:change project settings',
    ], function (): void {
        Route::get('/', [ProjectPrintLayoutController::class, 'index'])
            ->name('project-print-layout.index');

        Route::post('/store', [ProjectPrintLayoutController::class, 'store'])
            ->name('project-print-layout.store');

        // project.print.layout.add.component
        Route::post('/{projectPrintLayout}/add/component', [ProjectPrintLayoutController::class, 'addComponent'])
            ->name('project.print.layout.add.component');

        // project-print-layout.components.destroy
        Route::delete('/components/{printLayoutComponent}', [ProjectPrintLayoutController::class, 'destroyComponent'])
            ->name('project-print-layout.components.destroy');

        // project-print-layout.components.move
        Route::patch('/components/{printLayoutComponent}/move', [ProjectPrintLayoutController::class, 'moveComponent'])
            ->name('project-print-layout.components.move');

        // project-print-layout.appearance.update
        Route::patch('/{projectPrintLayout}/appearance', [ProjectPrintLayoutController::class, 'updateAppearance'])
            ->name('project-print-layout.appearance.update');

        // project-print-layout.rows.move
        Route::patch('/{projectPrintLayout}/rows/move', [ProjectPrintLayoutController::class, 'moveRow'])
            ->name('project-print-layout.rows.move');

        // project-print-layout.update
        Route::patch('/{projectPrintLayout}/update', [ProjectPrintLayoutController::class, 'update'])
            ->name('project-print-layout.update');

        // project-print-layout.update.header.note
        Route::patch('/{projectPrintLayout}/update/header/note', [
            ProjectPrintLayoutController::class,
            'updateHeaderNote',
        ])
            ->name('project-print-layout.update.header.note');

        // project.print.layout

        // project-print-layout.destroy
        Route::delete('/destroy/{projectPrintLayout}', [ProjectPrintLayoutController::class, 'destroy'])
            ->name('project-print-layout.destroy');
    });


    Route::group(['prefix' => 'event-verifications'], function (): void {
        // POST events.sendToVerification
        Route::post('/event/{event}/sendToVerification', [EventVerificationController::class, 'store'])
            ->name('events.sendToVerification');

        // GET event-verifications.index
        Route::get('/', [EventVerificationController::class, 'index'])
            ->name('event-verifications.index');

        Route::get('/sent', [EventVerificationController::class, 'sent'])
            ->name('event-verifications.sent');

        Route::get('/open-count', [EventVerificationController::class, 'openCount'])
            ->name('event-verifications.open-count');

        Route::get('/requests', function () {
            return redirect()->route('event-verifications.index');
        })->name('event-verifications.requests');

        Route::post('/verification-request/{eventVerification}/approved', [
            EventVerificationController::class,
            'approved',
        ])
            ->name('event-verifications.approved');

        // event-verifications.rejected
        Route::post('/verification-request/{eventVerification}/rejected', [
            EventVerificationController::class,
            'rejected',
        ])
            ->name('event-verifications.rejected');

        // event-verifications.cancel-verification
        Route::post('/verification-request/{event}/cancel-verification', [
            EventVerificationController::class,
            'cancelVerification',
        ])
            ->name('event-verifications.cancel-verification');

        // event-verifications.approved-by-event
        Route::post('/verification-request/{event}/approved-by-event', [
            EventVerificationController::class,
            'approvedByEvent',
        ])
            ->name('event-verifications.approved-by-event');

        // event-verifications.reject-by-event
        Route::post('/verification-request/{event}/reject-by-event', [
            EventVerificationController::class,
            'rejectByEvent',
        ])
            ->name('event-verifications.reject-by-event');

        // event-verifications.reject-by-events
        Route::post('/verification-request/reject-by-events', [EventVerificationController::class, 'rejectByEvents'])
            ->name('event-verifications.reject-by-events');

        // event-verifications.approved-by-events
        Route::post('/verification-request/approved-by-events', [
            EventVerificationController::class,
            'approvedByEvents',
        ])
            ->name('event-verifications.approved-by-events');

        // event-verifications.request-verification
        Route::post('/verification-request/request-verification', [
            EventVerificationController::class,
            'requestVerification',
        ])
            ->name('events-verifications.request-verification');

        Route::get('/redirect-to-calendar/{event}', [EventVerificationController::class, 'redirectToCalendar'])
            ->name('event-verifications.redirect-to-calendar');
    });

    Route::group(['prefix' => 'accommodation'], function (): void {
        Route::get('/', [AccommodationController::class, 'index'])->name('accommodation.index');
        Route::get('/show/{accommodation}', [AccommodationController::class, 'show'])->name('accommodation.show');
        Route::post('/store', [AccommodationController::class, 'store'])->name('accommodation.store');
        Route::patch('/update/{accommodation}', [
            AccommodationController::class,
            'update',
        ])->name('accommodation.update');
        Route::delete('/destroy/{accommodation}', [
            AccommodationController::class,
            'destroy',
        ])->name('accommodation.destroy');
    });

    Route::group(['prefix' => 'accommodation-room-types'], function (): void {
        Route::post('/store', [
            AccommodationRoomTypeController::class,
            'store',
        ])->name('accommodation-room-types.store');
    });

    Route::group(['prefix' => 'contact'], function (): void {
        Route::post('/store/{model}/{modelId}', [ContactController::class, 'store'])->name('contact.store');
        Route::patch('/update/{contact}', [ContactController::class, 'update'])->name('contact.update');
        Route::delete('/destroy/{contact}', [ContactController::class, 'destroy'])->name('contact.destroy');
    });

    Route::controller(InternalIssueController::class)->prefix('issue-of-material')->group(function (): void {
        Route::get('/', 'index')->name('issue-of-material.index');
        // Muss vor der {internalIssue}-Wildcard stehen
        Route::get('/search/for-copy', 'searchForCopy')->name('issue-of-material.search-for-copy');
        // vor {internalIssue}, sonst fängt die Detail-Route diese Pfade ab
        Route::get('/export', 'export')->name('issue-of-material.export');
        Route::get('/print-many', 'printMany')->name('issue-of-material.print-many');
        Route::post('/bulk-delete', 'bulkDestroy')->name('issue-of-material.bulk-delete');
        Route::get('/{internalIssue}', 'show')->name('issue-of-material.show');
        Route::post('/store', 'store')->name('issue-of-material.store');
        Route::match(['patch', 'post'], '/{internalIssue}/update', 'update')->name('issue-of-material.update');
        Route::delete('/{internalIssue}/destroy', 'destroy')->name('issue-of-material.destroy');
        // issue-of-material.set-special-items-done
        Route::post(
            '/{internalIssue}/set-special-items-done',
            'setSpecialItemsDone'
        )->name('issue-of-material.set-special-items-done');
        Route::get('/{internalIssue}/print', 'print')->name('issue-of-material.print');
    });

    Route::controller(ExternalIssueController::class)->prefix('extern-issue-of-material')->group(function (): void {
        Route::get('/', 'index')->name('extern-issue-of-material.index');
        Route::get('/search/for-copy', 'searchForCopy')->name('extern-issue-of-material.search-for-copy');
        Route::get('/export', 'export')->name('extern-issue-of-material.export');
        Route::get('/print-many', 'printMany')->name('extern-issue-of-material.print-many');
        Route::get('/lent-overview', 'lentOverview')->name('extern-issue-of-material.lent-overview');
        Route::get('/rental-desk', 'rentalDesk')->name('extern-issue-of-material.rental-desk');
        Route::get('/payments', 'payments')->name('extern-issue-of-material.payments');
        Route::get('/payments/export', 'paymentsExport')->name('extern-issue-of-material.payments.export');
        Route::get('/{externalIssue}/return-options', 'returnOptions')
            ->name('extern-issue-of-material.return-options');
        Route::post('/{externalIssue}/extend', 'extend')->name('extern-issue-of-material.extend');
        Route::post('/{externalIssue}/hand-over', 'handOver')->name('extern-issue-of-material.hand-over');
        Route::post('/{externalIssue}/cancel-reservation', 'cancelReservation')
            ->name('extern-issue-of-material.cancel-reservation');
        Route::post('/{externalIssue}/remind', 'remind')->name('extern-issue-of-material.remind');
        Route::post('/{externalIssue}/late-fee', 'lateFee')->name('extern-issue-of-material.late-fee');
        Route::post('/{externalIssue}/signature', 'sign')->name('extern-issue-of-material.signature');
        Route::delete('/{externalIssue}/signature', 'unsign')->name('extern-issue-of-material.signature.destroy');
        Route::get('/customer-contact/{crmContact}', 'customerContact')
            ->name('extern-issue-of-material.customer-contact');
        Route::post('/{externalIssue}/payment', 'payment')->name('extern-issue-of-material.payment');
        Route::get('/statement/{externalIssue}', 'statement')->name('extern-issue-of-material.statement');
        Route::post('/bulk-delete', 'bulkDestroy')->name('extern-issue-of-material.bulk-delete');
        Route::post('/store', 'store')->name('extern-issue-of-material.store');
        Route::match(['patch', 'post'], '/{externalIssue}/update', 'update')->name('extern-issue-of-material.update');
        Route::delete('/{externalIssue}/destroy', 'destroy')->name('extern-issue-of-material.destroy');
        //extern-issue-of-material.return
        Route::post('/{externalIssue}/return', 'returnExternal')->name('extern-issue-of-material.return');
        // Rückmeldung aus der Rückgabe-Erinnerung: Material ist noch nicht zurück
        Route::post(
            '/{externalIssue}/return-decline',
            'declineReturn'
        )->name('extern-issue-of-material.return-decline');
        // extern-issue-of-material.set-special-items-done
        Route::post(
            '/{externalIssue}/set-special-items-done',
            'setSpecialItemsDone'
        )->name('extern-issue-of-material.set-special-items-done');
        // extern-issue-of-material.print
        Route::get('/print/{externalIssue}', 'print')->name('extern-issue-of-material.print');
    });

    // Anhänge/Ausgabe-PDFs liegen auf der privaten Disk: Download nur über MaterialIssuePolicy::view
    Route::get('/issue-of-material/{internalIssue}/files/{internalIssueFile}', [
        InternalIssueController::class,
        'fileDownload',
    ])->name('issue-of-material.file.download');
    Route::get('/extern-issue-of-material/{externalIssue}/files/{externalIssueFile}', [
        ExternalIssueController::class,
        'fileDownload',
    ])->name('extern-issue-of-material.file.download');
    Route::delete('/issue-of-material/file/{internalIssueFile}/delete', [InternalIssueController::class, 'fileDelete'])
        ->middleware('can:inventory.disposition')->name('issue-of-material.file.delete');
    Route::delete('/extern-issue-of-material/file/{externalIssueFile}/delete', [
        ExternalIssueController::class,
        'fileDelete',
    ])
        ->middleware('can:inventory.disposition')->name('extern-issue-of-material.file.delete');

    Route::get('/material-issue-log', [MaterialIssueLogController::class, 'index'])
        ->middleware('can:' . PermissionEnum::MATERIAL_ISSUE_LOG_VIEW->value)
        ->name('material-issue-log.index');

    Route::prefix('material-sets')
        ->as('material-sets.')
        ->controller(MaterialSetController::class)
        ->group(function (): void {
            // Sichtbar für Set-Verwalter UND Inventar-Settings-Nutzer (Tab in den Inventar-Einstellungen)
            Route::get('/', 'index')
                ->middleware(sprintf(
                    'permission:%s|%s|%s',
                    PermissionEnum::SET_CREATE_EDIT->value,
                    PermissionEnum::SET_DELETE->value,
                    PermissionEnum::INVENTORY_SETTINGS->value
                ))
                ->name('index');     // material-sets.index
            // Frontend gated diese Buttons mit 'set.create_edit' -> Backend daran angleichen.
            Route::post('/', 'store')->middleware('can:set.create_edit')->name('store');
            Route::patch('{set}', 'update')->middleware('can:set.create_edit')->name('update');
            // Frontend zeigt den Löschen-Button nur mit 'set.delete' — Backend daran angleichen.
            Route::delete('{set}', 'destroy')->middleware('can:set.delete')->name('destroy');
        });

    // get inventory.articles.available-stock article.id, start_date, end_date
    Route::get('/articles/available-stock/{inventoryArticle}/{startDate}/{endDate}', [
        InventoryArticleController::class,
        'availableStock',
    ])
        ->name('inventory.articles.available-stock');

    Route::post('inventory/articles/available-stock-batch', [InventoryArticleController::class, 'availableStockBatch'])
        ->name('inventory.articles.available-stock.batch');


    Route::group(['prefix' => 'shift'], function (): void {
        // shift.work-time-pattern
        Route::get(
            '/work-time-pattern/',
            [\Artwork\Modules\User\Http\Controllers\UserWorkTimePatternController::class, 'index']
        )->middleware('shift-settings-area:work-time-patterns,view')->name('shift.work-time-pattern');

        // shift.work-time-pattern.store
        Route::post(
            '/work-time-pattern/store',
            [\Artwork\Modules\User\Http\Controllers\UserWorkTimePatternController::class, 'store']
        )->middleware('shift-settings-area:work-time-patterns,edit')->name('shift.work-time-pattern.store');

        // shift.work-time-pattern.update
        Route::patch(
            '/work-time-pattern/{userWorkTimePattern}/update',
            [\Artwork\Modules\User\Http\Controllers\UserWorkTimePatternController::class, 'update']
        )->middleware('shift-settings-area:work-time-patterns,edit')->name('shift.work-time-pattern.update');

        // work-time-patterns.destroy
        Route::delete(
            '/work-time-pattern/{userWorkTimePattern}/destroy',
            [\Artwork\Modules\User\Http\Controllers\UserWorkTimePatternController::class, 'destroy']
        )->middleware('shift-settings-area:work-time-patterns,edit')->name('shift.work-time-pattern.destroy');

        // user.work-time-pattern.update
        // Speichern-Endpunkt des Userprofil-Tabs "Arbeitszeitmuster" — gleiche Gate wie die GET-Route
        // (user.edit.work-time-pattern, "can manage workers"), NICHT die Schicht-Settings-Permission
        Route::patch(
            '/work-time-pattern/{user}/update-user',
            [\Artwork\Modules\User\Http\Controllers\UserContractAssignController::class, 'store']
        )->middleware('can:can manage workers')->name('shift.work-time-pattern.update-user');

        // Arbeitszeit-Satz (Historie) der Person entfernen — gleiche Gate wie update-user
        Route::delete(
            '/work-time-pattern/{user}/work-time/{workTime}',
            [\Artwork\Modules\User\Http\Controllers\UserContractAssignController::class, 'destroyWorkTime']
        )->middleware('can:can manage workers')->name('shift.work-time-pattern.work-time.destroy');
    });

    // group user contracts
    Route::group(['prefix' => 'user-contracts'], function (): void {
        // user-contract-settings.index
        Route::get('/', [
            UserContractController::class,
            'index',
        ])->middleware('shift-settings-area:user-contracts,view')->name('user-contract-settings.index');

        // user-contract-settings.store
        Route::post('/store', [
            UserContractController::class,
            'store',
        ])->middleware('shift-settings-area:user-contracts,edit')->name('user-contract-settings.store');

        // user-contract-settings.update
        Route::patch('/{userContract}/update', [UserContractController::class, 'update'])
            ->middleware('shift-settings-area:user-contracts,edit')
            ->name('user-contract-settings.update');

        // user-contract-settings.destroy
        Route::delete('/{userContract}/destroy', [UserContractController::class, 'destroy'])
            ->middleware('shift-settings-area:user-contracts,edit')
            ->name('user-contract-settings.destroy');

        // Speichern-Endpunkt des Userprofil-Tabs "Arbeitsvertrag" — gleiche Gate wie die GET-Route
        // (user.edit.contract, "can manage workers"), NICHT die Schicht-Settings-Permission
        Route::patch(
            '/contract/{user}/update-user',
            [\Artwork\Modules\User\Http\Controllers\UserContractAssignController::class, 'store']
        )->middleware('can:can manage workers')->name('user-contract-settings.update-user');

        // Vertragszeitraum (Historie) der Person entfernen — gleiche Gate wie update-user
        Route::delete(
            '/contract/{user}/assign/{assign}',
            [\Artwork\Modules\User\Http\Controllers\UserContractAssignController::class, 'destroyAssign']
        )->middleware('can:can manage workers')->name('user-contract-settings.assign.destroy');
    });

    // users.worktimes.store
    Route::post(
        '/users/worktimes/store/{user}',
        [\Artwork\Modules\WorkTime\Http\Controllers\WorkTimeBookingController::class, 'store']
    )->middleware('can:can manage workers')->name('users.worktimes.store');

    // users.worktimes.rebook – vergangene Tage nach aktueller Rechnung (neu) buchen
    Route::post(
        '/users/worktimes/rebook/{user}',
        [\Artwork\Modules\WorkTime\Http\Controllers\WorkTimeBookingController::class, 'rebook']
    )->middleware('can:can manage workers')->name('users.worktimes.rebook');

    // shifts.requestWorkTimeChange
    Route::post(
        '/shifts/requestWorkTimeChange',
        [\Artwork\Modules\WorkTime\Http\Controllers\WorkTimeChangeRequestController::class, 'store']
    )->name('shifts.requestWorkTimeChange');

    Route::group(['prefix' => 'work-time-request'], static function (): void {
        // work-time-request.index
        Route::get('/', [\Artwork\Modules\WorkTime\Http\Controllers\WorkTimeChangeRequestController::class, 'index'])
            ->name('work-time-request.index');

        // Work time adjustment requests received
        Route::get('/received', [
            \Artwork\Modules\WorkTime\Http\Controllers\WorkTimeChangeRequestController::class,
            'received',
        ])
            ->name('work-time-request.received');

        // worktime.change-request.approve
        Route::post(
            '/change-request/{workTimeChangeRequest}/approve',
            [\Artwork\Modules\WorkTime\Http\Controllers\WorkTimeChangeRequestController::class, 'approve']
        )->name('worktime.change-request.approve');

        // worktime.change-request.decline
        Route::post(
            '/change-request/{workTimeChangeRequest}/decline',
            [\Artwork\Modules\WorkTime\Http\Controllers\WorkTimeChangeRequestController::class, 'decline']
        )->name('worktime.change-request.decline');

        // worktime.change-request.destroy
        Route::delete(
            '/change-request/{workTimeChangeRequest}',
            [\Artwork\Modules\WorkTime\Http\Controllers\WorkTimeChangeRequestController::class, 'destroy']
        )->name('worktime.change-request.destroy');
    });


    Route::group(['prefix' => 'artist'], function (): void {
        Route::get('/', [ArtistController::class, 'index'])->name('artist.index');
        Route::post('/store', [ArtistController::class, 'store'])->name('artist.store');
        Route::patch('/{artist}/update', [ArtistController::class, 'update'])->name('artist.update');
        Route::delete('/{artist}/destroy', [ArtistController::class, 'destroy'])->name('artist.destroy');
        // export artists
        Route::get('/export', [ArtistController::class, 'export'])->name('artist.export');
    });

    // user.update.craft-shift-qualification
    Route::patch(
        '/user/{user}/update/{craft}/{qualification}/craft-shift-qualification',
        [UserController::class, 'updateCraftShiftQualification']
    )->name('user.update.craft-shift-qualification');

    // freelancer.update.craft-shift-qualification
    Route::patch(
        '/freelancer/{freelancer}/update/{craft}/{qualification}/craft-shift-qualification',
        [FreelancerController::class, 'updateCraftShiftQualification']
    )->name('freelancer.update.craft-shift-qualification');

    // service_provider.update.craft-shift-qualification
    Route::patch(
        '/service-provider/{serviceProvider}/update/{craft}/{qualification}/craft-shift-qualification',
        [ServiceProviderController::class, 'updateCraftShiftQualification']
    )->name('service_provider.update.craft-shift-qualification');

    Route::group([
        'prefix' => 'shift-groups',
        'middleware' => 'shift-settings-area:shift-groups,view',
    ], function (): void {
        Route::get('/', [ShiftGroupController::class, 'index'])->name('shift-groups.index');
        Route::post('/', [
            ShiftGroupController::class,
            'store',
        ])->middleware('shift-settings-area:shift-groups,edit')->name('shift-groups.store');
        Route::patch('/{shiftGroup}/update', [
            ShiftGroupController::class,
            'update',
        ])->middleware('shift-settings-area:shift-groups,edit')->name('shift-groups.update');
        Route::delete('/{shiftGroup}/destroy', [
            ShiftGroupController::class,
            'destroy',
        ])->middleware('shift-settings-area:shift-groups,edit')->name('shift-groups.destroy');
    });

    // patch shift-settings.update-warn-multiple-assignments
    Route::patch(
        '/shift-settings/update-warn-multiple-assignments',
        [ShiftSettingsController::class, 'saveWarningMultipleAssignments']
    )->middleware('shift-settings-area:shift-groups,edit')
        ->name('shift-settings.update-warn-multiple-assignments');

    Route::prefix('shifts/approvals')->name('shifts.approvals.')->group(function (): void {
        Route::get('/review', [\App\Http\Controllers\ShiftPlanRequestController::class, 'index'])
            ->name('review')           // Prüfungsanfragen
            ->can('approve-shift-plan-requests');

        Route::get('/changes', [\App\Http\Controllers\ShiftPlanRequestController::class, 'changes'])
            ->name('changes')          // Änderungsliste
            ->can('approve-shift-plan-requests');

        Route::get('/{craft?}/changes', [\App\Http\Controllers\ShiftPlanRequestController::class, 'changes'])
            ->name('changes-craft')    // Änderungsliste
            ->can('approve-shift-plan-requests');

        Route::get('/requests', [\App\Http\Controllers\ShiftPlanRequestController::class, 'requests'])
            ->name('requests');        // Angefragte Dienstpläne (Controller filtert selbst nach Zuständigkeit)

        Route::get('/{craft}/past-requests', [\App\Http\Controllers\ShiftPlanRequestController::class, 'pastRequests'])
            ->name('past-requests');
    });



    Route::prefix('shift-plan-requests')
        ->name('shift-plan-requests.')
        ->group(function (): void {
            /*Route::get('/', [ShiftPlanRequestController::class, 'index'])
                ->name('index');*/

            // My views (read-only index + show for planners) — vor der Wildcard-Route
            // registrieren, sonst matcht /{shiftPlanRequest} den Pfad /my zuerst.
            Route::get('/my', [\App\Http\Controllers\ShiftPlanRequestController::class, 'requests'])
                ->name('my.index');

            Route::get('/my/{shiftPlanRequest}', [\App\Http\Controllers\ShiftPlanRequestController::class, 'myShow'])
                ->name('my.show');

            Route::get('/{shiftPlanRequest}', [ShiftPlanRequestController::class, 'show'])
                ->name('show')
                ->can('approve-shift-plan-requests');

            // accept
            Route::post('/{shiftPlanRequest}/accept', [ShiftPlanRequestController::class, 'accept'])
                ->name('accept')
                ->can('approve-shift-plan-requests');

            Route::post('/{shiftPlanRequest}/reject', [ShiftPlanRequestController::class, 'reject'])
                ->name('reject')
                ->can('approve-shift-plan-requests');

            // Anfrage zurückziehen und zugeordnete Schichten wieder freigeben:
            // Genehmiger*innen immer, Antragsteller*innen nur die eigene offene Anfrage
            // (ShiftPlanRequestPolicy::withdraw).
            Route::delete('/{shiftPlanRequest}', [ShiftPlanRequestController::class, 'destroy'])
                ->name('destroy')
                ->can('withdraw', 'shiftPlanRequest');
        });


    Route::post(
        '/committed-shift-changes/{change}/acknowledge',
        [ShiftPlanRequestController::class, 'acknowledge']
    )->name('committed-shift-changes.acknowledge')
        ->can('approve-shift-plan-requests');

    // Bulk: alle offenen Änderungen der aktuellen Filterauswahl (Craft + Suche +
    // Intern/Extern) genehmigen — ein einzelnes UPDATE, skaliert auch bei tausenden Zeilen.
    Route::post(
        '/committed-shift-changes/acknowledge-all',
        [ShiftPlanRequestController::class, 'acknowledgeAll']
    )->name('committed-shift-changes.acknowledge-all')
        ->can('approve-shift-plan-requests');

    // Grund einer kurzfristigen Änderung (nach der Stichzeit am Vortag) festhalten
    Route::patch(
        '/committed-shift-changes/{change}/short-notice-reason',
        [ShiftPlanRequestController::class, 'updateShortNoticeReason']
    )->name('committed-shift-changes.short-notice-reason')
        ->can('approve-shift-plan-requests');

    // Excel-Export der Änderungsübersicht (Filter wie die Liste, optional Zeitraum)
    Route::get(
        '/committed-shift-changes/export',
        [ShiftPlanRequestController::class, 'exportChanges']
    )->name('committed-shift-changes.export')
        ->can('approve-shift-plan-requests');

    Route::patch('/shift-plan-requests/{shiftPlanRequest}/change/{shiftChange}/revert', [
        App\Http\Controllers\ShiftPlanRequestController::class,
        'revertChange',
    ])
        ->name('shift-plan-requests.change.revert')
        ->can('approve-shift-plan-requests');

    Route::post('/commit-shift-workflow-request', [\App\Http\Controllers\ShiftPlanRequestController::class, 'store'])
        ->name('commit-shift-workflow-request.store')
        ->can('can commit shifts');


    Route::group(['prefix' => 'api/helper'], function (): void {
        Route::get('/calendar-week', [HelperController::class, 'getDateRangeByCalendarWeekAndYear'])
            ->name('api.helper.calendar-week');
    });

    Route::post('/individual-time-series', [
        IndividualTimeSeriesController::class,
        'store'
    ])->name('individual-time-series.store');

    Route::get(
        '/api/individual-times/subjects',
        IndividualTimeSubjectsSearchController::class
    )->name('api.individual-times.subjects');

    Route::get('/individual-time-series/{series:uuid}', [IndividualTimeSeriesController::class, 'show'])
        ->name('individual-time-series.show');

    Route::put('/individual-time-series/{series:uuid}', [IndividualTimeSeriesController::class, 'update'])
        ->name('individual-time-series.update');

    // Serie nur für eine Person löschen (optional ab einem Tag); vor der allgemeinen Löschroute
    Route::delete(
        '/individual-time-series/{series:uuid}/subject',
        [IndividualTimeSeriesController::class, 'destroyForSubject']
    )->name('individual-time-series.destroy-for-subject');

    // individual-time-series.destroy
    Route::delete('/individual-time-series/{series:uuid}', [IndividualTimeSeriesController::class, 'destroy'])
        ->name('individual-time-series.destroy');


    // project routes
    Route::group(['prefix' => 'projects'], static function (): void {


        Route::group(['prefix' => 'exports'], function (): void {
            // pdf Shift plan exprot
            Route::get('/pdf/{project}/{privacyMode}/shift-plan', [
                ExportPDFController::class,
                'exportDailyViewShiftPlanInProject',
            ])
                ->can('can view shift plan')
                ->name('projects.exports.shift-plan');
        });
    });

    Route::get('/shift-preset-groups', [
        \Artwork\Modules\Shift\Http\Controllers\ShiftPresetGroupController::class,
        'index',
    ])
        ->middleware('shift-settings-area:shift-templates,view')
        ->name('shift-preset-groups.index');
    Route::post('/shift-preset-groups', [
        \Artwork\Modules\Shift\Http\Controllers\ShiftPresetGroupController::class,
        'store',
    ])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('shift-preset-groups.store');
    Route::patch('/shift-preset-groups/{shiftPresetGroup}', [
        \Artwork\Modules\Shift\Http\Controllers\ShiftPresetGroupController::class,
        'update',
    ])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('shift-preset-groups.update');
    Route::delete('/shift-preset-groups/{shiftPresetGroup}', [
        \Artwork\Modules\Shift\Http\Controllers\ShiftPresetGroupController::class,
        'destroy',
    ])
        ->middleware('shift-settings-area:shift-templates,edit')
        ->name('shift-preset-groups.destroy');

    // shifts.createFromPresets
    Route::post('/shifts/createFromPresets', [
        \Artwork\Modules\Shift\Http\Controllers\ShiftController::class,
        'createFromPresets',
    ])
        ->name('shifts.createFromPresets')
        ->can('can plan shifts');

    Route::prefix('inventory')->group(function (): void {
        Route::post('/filter-presets', [
            \Artwork\Modules\Inventory\Http\Controllers\InventoryArticleFilterPresetController::class,
            'store',
        ])
            ->name('inventory.filter-presets.store');

        Route::put('/filter-presets/{preset}', [
            \Artwork\Modules\Inventory\Http\Controllers\InventoryArticleFilterPresetController::class,
            'update',
        ])
            ->name('inventory.filter-presets.update');

        Route::delete('/filter-presets/{preset}', [
            \Artwork\Modules\Inventory\Http\Controllers\InventoryArticleFilterPresetController::class,
            'destroy',
        ])
            ->name('inventory.filter-presets.destroy');
    });
});

Route::get(
    '/shift/calendar/abo/{calendar_abo_id}',
    [UserShiftCalendarAboController::class, 'show']
)->name('user-shift-calendar-abo.show');

Route::get(
    '/calendar/abo/{calendar_abo_id}',
    [UserCalenderAboController::class, 'show']
)->name('user-calendar-abo.show');


// /shift/check-collisions — liefert Zuweisungs-/Zeitdaten beliebiger Worker, daher zwingend hinter Auth
Route::middleware(['auth'])
    ->post('/shift/check-collisions', [ShiftController::class, 'checkCollisions'])
    ->can('can plan shifts')
    ->name('shift.check-collisions');

Route::get('/generate-avatar-image/{letters}', [
    \Artwork\Modules\User\Http\Controllers\UserController::class,
    'createAvatarImage',
])
    ->name('generate-avatar-image');

// BI Event Type Tags
Route::middleware(['auth', 'can:change event settings'])->prefix('bi/tags')->group(function (): void {
    Route::get('/', [BiEventTypeTagController::class, 'index'])->name('bi.tags.index');
    Route::post('/', [BiEventTypeTagController::class, 'store'])->name('bi.tags.store');
    Route::put('/{biEventTypeTag}', [BiEventTypeTagController::class, 'update'])->name('bi.tags.update');
    Route::delete('/{biEventTypeTag}', [BiEventTypeTagController::class, 'destroy'])->name('bi.tags.destroy');
    Route::post('/{biEventTypeTag}/sync-event-types', [BiEventTypeTagController::class, 'syncEventTypes'])
        ->name('bi.tags.sync-event-types');
});

// BI Project Data
// Lesen erfordert Projekt-Sichtrecht und Sicht auf die BI-Komponente (Komponenten-Einstellung und Tab-
// Sichtbarkeit wie bei den übrigen Tab-Daten-Endpunkten); wer BI bearbeiten darf, liest auch ohne Tab
// (Schnellerfassung im BI-Dashboard). Schreiben folgt ProjectPolicy::writeComponentType, deckungsgleich
// zum Frontend-"canEditComponent": Projekt-Schreibrecht plus Bearbeiten-Einstellung der BI-Komponente.
// Schreib-Routen bewusst NICHT zusätzlich mit view gestackt: 'write projects'-Inhaber ohne
// Projektmitgliedschaft haben nicht zwingend view.
Route::middleware(['auth'])->prefix('projects/{project}/bi')->group(function (): void {
    Route::middleware([
        'can:view,project',
        EnsureUserCanSeeProjectComponent::forOrComponentWriters(ProjectTabComponentEnum::BUSINESS_INTELLIGENCE),
    ])->group(function (): void {
        Route::get('/', [BiProjectDataController::class, 'show'])->name('projects.bi.show');
        Route::get('/room-capacities', [BiProjectDataController::class, 'roomCapacities'])
            ->name('projects.bi.room-capacities');
        Route::get('/snapshots', [BiSnapshotController::class, 'index'])->name('projects.bi.snapshots.index');
        Route::get('/snapshots/{biSnapshot}', [BiSnapshotController::class, 'show'])
            ->name('projects.bi.snapshots.show');
        Route::get('/time-efforts', [BiTimeEffortController::class, 'index'])->name('projects.bi.time-efforts.index');
        Route::get('/metrics-summary', [BiProjectDataController::class, 'metricsSummary'])
            ->name('projects.bi.metrics-summary');
    });

    Route::middleware([
        EnsureUserCanWriteProjectComponent::for(ProjectTabComponentEnum::BUSINESS_INTELLIGENCE),
    ])->group(function (): void {
        Route::put('/data', [BiProjectDataController::class, 'updateData'])->name('projects.bi.update-data');
        Route::put('/visitor-mode', [BiProjectDataController::class, 'switchVisitorMode'])
            ->name('projects.bi.switch-visitor-mode');
        Route::put('/sold-tickets-mode', [BiProjectDataController::class, 'switchSoldTicketsMode'])
            ->name('projects.bi.switch-sold-tickets-mode');
        Route::put('/revenue-mode', [BiProjectDataController::class, 'switchRevenueMode'])
            ->name('projects.bi.switch-revenue-mode');
        Route::put('/events/{event}', [BiProjectDataController::class, 'upsertEventData'])
            ->name('projects.bi.upsert-event-data');
        Route::put('/room-capacities/{room}', [BiProjectDataController::class, 'updateRoomCapacity'])
            ->name('projects.bi.update-room-capacity');
        Route::put('/category-values', [BiProjectDataController::class, 'upsertCategoryValues'])
            ->name('projects.bi.upsert-category-values');
        Route::post('/plan/initialize', [BiProjectDataController::class, 'initializePlan'])
            ->name('projects.bi.plan.initialize');
        Route::post('/snapshots', [BiSnapshotController::class, 'store'])->name('projects.bi.snapshots.store');
        Route::delete('/snapshots/{biSnapshot}', [BiSnapshotController::class, 'destroy'])
            ->name('projects.bi.snapshots.destroy');
        Route::post('/time-efforts', [BiTimeEffortController::class, 'store'])->name('projects.bi.time-efforts.store');
        Route::put('/time-efforts/{biTimeEffort}', [BiTimeEffortController::class, 'update'])
            ->name('projects.bi.time-efforts.update');
        Route::delete('/time-efforts/{biTimeEffort}', [BiTimeEffortController::class, 'destroy'])
            ->name('projects.bi.time-efforts.destroy');
    });
});

// BI Export
Route::middleware(['auth'])->prefix('bi/dashboard')->group(function (): void {
    Route::get('/', [BiDashboardController::class, 'index'])->name('bi.dashboard');
});

Route::middleware(['auth'])->prefix('bi/export')->group(function (): void {
    // Optionen für den gemeinsamen Export-Dialog (Projekt-Tab + Dashboard)
    Route::get('/options', [BiExportController::class, 'options'])->name('bi.export.options');
    Route::post('/cache', [BiExportController::class, 'cacheExportConfiguration'])->name('bi.export.cache');
    Route::get('/status/{cacheToken}', [BiExportController::class, 'status'])
        ->where('cacheToken', '[A-Za-z0-9\-_]{16,128}')
        ->middleware('can:can export bi data')->name('bi.export.status');
    Route::get('/download/{cacheToken}', [BiExportController::class, 'download'])
        ->where('cacheToken', '[A-Za-z0-9\-_]{16,128}')
        ->middleware('can:can export bi data')->name('bi.export.download');

    // Projektunabhängiger Budget-Export (KTO/KST/Kostenträger, Baustein G)
    Route::middleware(['can:can export bi data'])->prefix('budget')->group(function (): void {
        Route::get('/options', [BiBudgetExportController::class, 'options'])->name('bi.budget-export.options');
        Route::get('/match-counts', [BiBudgetExportController::class, 'matchCounts'])
            ->name('bi.budget-export.match-counts');
        Route::post('/cache', [BiBudgetExportController::class, 'cacheExportConfiguration'])
            ->name('bi.budget-export.cache');
        Route::get('/status/{cacheToken}', [BiBudgetExportController::class, 'status'])
            ->where('cacheToken', '[A-Za-z0-9\-_]{16,128}')
            ->name('bi.budget-export.status');
        Route::get('/download/{cacheToken}', [BiBudgetExportController::class, 'download'])
            ->where('cacheToken', '[A-Za-z0-9\-_]{16,128}')
            ->name('bi.budget-export.download');
    });

    Route::get('/presets', [BiExportPresetController::class, 'index'])->name('bi.export.presets.index');
    Route::post('/presets', [BiExportPresetController::class, 'store'])->name('bi.export.presets.store');
    Route::put('/presets/{biExportPreset}', [BiExportPresetController::class, 'update'])
        ->name('bi.export.presets.update');
    Route::delete('/presets/{biExportPreset}', [BiExportPresetController::class, 'destroy'])
        ->name('bi.export.presets.destroy');
});

// BI Component Settings (Custom Fields): Reiter der Projekt-Einstellungen, deshalb genügt auch deren Recht
Route::middleware(['auth', 'permission:change tool settings|change project settings'])
    ->prefix('settings/bi')
    ->group(function (): void {
        Route::get('/', [BiComponentSettingsController::class, 'index'])->name('bi.settings.index');

        // Besucher*innen-Kategorien (Order-Route bewusst vor der {biAudienceCategory}-Route)
        Route::get('/audience-categories', [BiAudienceCategoryController::class, 'index'])
            ->name('bi.audience-categories.index');
        Route::post('/audience-categories/order', [BiAudienceCategoryController::class, 'updateOrder'])
            ->name('bi.audience-categories.order');
        Route::post('/audience-categories', [BiAudienceCategoryController::class, 'store'])
            ->name('bi.audience-categories.store');
        Route::patch('/audience-categories/{biAudienceCategory}', [BiAudienceCategoryController::class, 'update'])
            ->name('bi.audience-categories.update');
        Route::delete('/audience-categories/{biAudienceCategory}', [BiAudienceCategoryController::class, 'destroy'])
            ->name('bi.audience-categories.destroy');
        Route::post('/fields', [BiComponentSettingsController::class, 'store'])->name('bi.settings.store');
        Route::post('/fields/order', [
            BiComponentSettingsController::class,
            'updateOrder',
        ])->name('bi.settings.update-order');
        Route::get('/fields/{component}', [BiComponentSettingsController::class, 'show'])
            ->name('bi.settings.show');
        Route::patch('/fields/{component}', [BiComponentSettingsController::class, 'update'])
            ->name('bi.settings.update');
        Route::delete('/fields/{component}', [
            BiComponentSettingsController::class,
            'destroy',
        ])->name('bi.settings.destroy');
    });

// Design-Katalog (Design-Basis v1) — Vergleichsbasis für den Design-System-Umbau, nur lokal erreichbar
if (app()->environment('local')) {
    Route::get('/_design', fn () => Inertia::render('DesignCatalog'))->name('design.catalog');
}
