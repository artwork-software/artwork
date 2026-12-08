<?php

use Artwork\Modules\AppApi\Http\Controllers\AppAuthController;
use Artwork\Modules\AppApi\Http\Controllers\AppCalendarController;
use Artwork\Modules\AppApi\Http\Controllers\AppChecklistController;
use Artwork\Modules\AppApi\Http\Controllers\AppCrmController;
use Artwork\Modules\AppApi\Http\Controllers\AppCrmFileController;
use Artwork\Modules\AppApi\Http\Controllers\AppDashboardController;
use Artwork\Modules\AppApi\Http\Controllers\AppInventoryController;
use Artwork\Modules\AppApi\Http\Controllers\AppInventoryFilterController;
use Artwork\Modules\AppApi\Http\Controllers\AppNotificationController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectCommentController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectComponentValueController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectDocumentController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectEventController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectFileController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectMaterialIssueController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectShiftController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectShiftWorkerController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectTaskController;
use Artwork\Modules\AppApi\Http\Controllers\AppProjectTeamController;
use Artwork\Modules\AppApi\Http\Controllers\AppShiftListController;
use Artwork\Modules\AppApi\Http\Controllers\AppShiftPlanController;
use Artwork\Modules\AppApi\Http\Controllers\AppTicketingController;
use Artwork\Modules\AppApi\Http\Middleware\EnsureAppModuleEnabled;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Middleware\CheckToken;

/*
|--------------------------------------------------------------------------
| App API Routes (v1)
|--------------------------------------------------------------------------
|
| Consumed by the artwork app. Response shapes are validated on the device
| and by AppContractTest against artwork/Modules/AppApi/openapi.yaml —
| change spec and implementation together. Tokens are Passport personal
| access tokens (auth:api guard) carrying the "app" scope; that scope is
| what keeps machine keys out of here and device tokens out of /api/v1.
|
*/

Route::post('auth/discover', [AppAuthController::class, 'discover'])
    ->middleware('throttle:app-discover')
    ->name('auth.discover');

Route::post('auth/login', [AppAuthController::class, 'login'])
    ->middleware('throttle:app-login')
    ->name('auth.login');

Route::middleware(['auth:api', 'throttle:api-token', CheckToken::using('app')])->group(function (): void {
    Route::get('me', [AppAuthController::class, 'me'])->name('me');
    Route::post('auth/logout', [AppAuthController::class, 'logout'])->name('auth.logout');

    Route::get('dashboard', [AppDashboardController::class, 'show'])->name('dashboard');
    Route::get('notifications', [AppNotificationController::class, 'index'])->name('notifications');
    Route::post('notifications/{notification}/archive', [AppNotificationController::class, 'archive'])
        ->name('notifications.archive');
    // The to-do page is the web's /tasks/own behind the tasks module; ticking (also on the dashboard)
    // and new lists (also in a project tab) stay open like the web's
    Route::middleware(EnsureAppModuleEnabled::class . ':tasks')->group(function (): void {
        Route::get('tasks', [AppProjectTaskController::class, 'index'])->name('tasks');
        Route::get('checklists', [AppChecklistController::class, 'index'])->name('checklists');
        Route::post('checklists/{checklist}/tasks', [AppProjectTaskController::class, 'storeOwn'])
            ->name('checklists.tasks.store');
    });
    Route::patch('tasks/{task}/done', [AppProjectTaskController::class, 'toggleOwnDone'])->name('tasks.toggle-done');
    Route::post('checklists', [AppChecklistController::class, 'store'])->name('checklists.store');
    // Modul-Schalter wie im Web (ModuleSettingsMiddleware): abgeschaltete Module antworten 403
    Route::middleware(EnsureAppModuleEnabled::class . ':shift_plan')->group(function (): void {
        Route::get('shift-plan', [AppShiftPlanController::class, 'show'])->name('shift-plan');
        Route::get('shift-plan/shifts/{shift}', [AppShiftPlanController::class, 'showShift'])
            ->name('shift-plan.shift');
        Route::get('shift-list', [AppShiftListController::class, 'show'])->name('shift-list');
        Route::get('shift-list/shifts/{shift}', [AppShiftListController::class, 'showShift'])
            ->name('shift-list.shift');
    });
    Route::middleware(EnsureAppModuleEnabled::class . ':room_assignment')->group(function (): void {
        Route::get('calendar', [AppCalendarController::class, 'show'])->name('calendar');
        Route::get('calendar/events/{event}', [AppCalendarController::class, 'showEvent'])->name('calendar.event');
    });

    // Der Einlass von Artwork-Tickets; tickets bleibt die Quelle, artwork reicht durch.
    Route::prefix('ticketing/dates')->name('ticketing.')->group(function (): void {
        Route::get('', [AppTicketingController::class, 'dates'])->name('dates');
        Route::get('{event}', [AppTicketingController::class, 'show'])->name('dates.show');
        Route::post('{event}/check-ins', [AppTicketingController::class, 'checkIn'])->name('check-ins');
        Route::post('{event}/check-ins/revert', [AppTicketingController::class, 'revert'])
            ->name('check-ins.revert');
        Route::get('{event}/passes', [AppTicketingController::class, 'passes'])->name('passes');
        Route::post('{event}/pass-admissions', [AppTicketingController::class, 'admit'])
            ->name('pass-admissions');
    });

    // Inventar vor Ort; Ansehen wie im Web mit "Inventar sehen", solange das Modul an ist. Bearbeiten
    // prüft der Controller wie das Web (Recht "Inventar anlegen/bearbeiten" und Tag-Freigaben).
    Route::prefix('inventory')
        ->middleware([EnsureAppModuleEnabled::class . ':inventory', 'can:view-inventory'])
        ->name('inventory.')
        ->group(function (): void {
            Route::get('categories', [AppInventoryController::class, 'categories'])->name('categories');
            Route::get('articles', [AppInventoryController::class, 'index'])->name('articles');
            Route::get('filter-options', [AppInventoryFilterController::class, 'options'])->name('filter-options');
            Route::get('filter-presets', [AppInventoryFilterController::class, 'presets'])->name('filter-presets');
            Route::post('filter-presets', [AppInventoryFilterController::class, 'storePreset'])
                ->name('filter-presets.store');
            Route::patch('filter-presets/{preset}', [AppInventoryFilterController::class, 'updatePreset'])
                ->name('filter-presets.update');
            Route::delete('filter-presets/{preset}', [AppInventoryFilterController::class, 'destroyPreset'])
                ->name('filter-presets.destroy');
            Route::get('articles/{article}', [AppInventoryController::class, 'show'])->name('articles.show');
            Route::patch('articles/{article}', [AppInventoryController::class, 'update'])->name('articles.update');
            Route::get('articles/{article}/edit', [AppInventoryController::class, 'edit'])->name('articles.edit');
            Route::get('articles/{article}/availability', [AppInventoryController::class, 'availability'])
                ->name('articles.availability');
            Route::post('articles/{article}/images', [AppInventoryController::class, 'storeImage'])
                ->name('articles.images.store');
            Route::delete('articles/{article}/images/{image}', [AppInventoryController::class, 'destroyImage'])
                ->scopeBindings()
                ->name('articles.images.destroy');
        });

    // Das CRM wie im Web: Recht "CRM sehen", Löschen nur die CRM-Verwaltung; Einstellungen bleiben im Web.
    Route::prefix('crm')
        ->middleware([EnsureAppModuleEnabled::class . ':crm', 'can:' . PermissionEnum::CRM_VIEW->value])
        ->name('crm.')
        ->controller(AppCrmController::class)
        ->group(function (): void {
            Route::get('types', 'types')->name('types');
            Route::get('contacts', 'index')->name('contacts');
            Route::post('contacts', 'store')->name('contacts.store');
            Route::get('contacts/{crmContact}', 'show')->name('contacts.show');
            Route::patch('contacts/{crmContact}', 'update')->name('contacts.update');
            Route::post('contacts/{crmContact}/profile-image', 'storeProfileImage')
                ->name('contacts.profile-image.store');
            Route::post('contacts/{crmContact}/files', 'storePropertyFile')->name('contacts.files.store');
            Route::delete('contacts/{crmContact}/files', 'destroyPropertyFile')->name('contacts.files.destroy');
            Route::delete('contacts/{crmContact}', 'destroy')
                ->middleware('can:' . PermissionEnum::CRM_MANAGER->value)
                ->name('contacts.destroy');
        });

    // Options for a new date from the calendar; creating it runs through projects/{project}/events
    Route::get('events/editor-options', [AppCalendarController::class, 'eventEditorOptions'])
        ->middleware(EnsureAppModuleEnabled::class . ':projects')
        ->name('events.editor-options');

    Route::get('projects', [AppProjectController::class, 'index'])
        ->middleware(EnsureAppModuleEnabled::class . ':projects')
        ->name('projects');
    // Before the projects/{project} group, which would read "picker" as a project id
    Route::get('projects/picker', [AppProjectController::class, 'picker'])
        ->middleware(EnsureAppModuleEnabled::class . ':projects')
        ->name('projects.picker');

    Route::prefix('projects/{project}')
        ->middleware(EnsureAppModuleEnabled::class . ':projects')
        ->name('projects.')
        ->group(function (): void {
            Route::get('', [AppProjectController::class, 'show'])->name('show');
            Route::get('tabs/{projectTab}', [AppProjectController::class, 'showTab'])->name('tab');
            Route::patch(
                'tabs/{projectTab}/components/{component}',
                [AppProjectComponentValueController::class, 'update'],
            )->name('component.update');
            Route::post('comments', [AppProjectCommentController::class, 'store'])->name('comments.store');
            Route::post('files', [AppProjectDocumentController::class, 'store'])->name('files.store');
            Route::patch('tasks/{task}/done', [AppProjectTaskController::class, 'toggleDone'])
                ->name('tasks.toggle-done');
            Route::get('team/candidates', [AppProjectTeamController::class, 'candidates'])->name('team.candidates');
            Route::post('team', [AppProjectTeamController::class, 'store'])->name('team.store');

            // Child bindings are resolved through the project's relations — an
            // event, shift, checklist or member of another project is a 404.
            Route::scopeBindings()->group(function (): void {
                Route::post('events', [AppProjectEventController::class, 'store'])->name('events.store');
                Route::get('events/{event}', [AppProjectEventController::class, 'show'])->name('events.show');
                Route::patch('events/{event}', [AppProjectEventController::class, 'update'])->name('events.update');

                Route::post('shifts', [AppProjectShiftController::class, 'store'])->name('shifts.store');
                Route::get('shifts/{shift}', [AppProjectShiftController::class, 'show'])->name('shifts.show');
                Route::patch('shifts/{shift}', [AppProjectShiftController::class, 'update'])->name('shifts.update');
                Route::delete('shifts/{shift}', [AppProjectShiftController::class, 'destroy'])->name('shifts.destroy');
                Route::get('shifts/{shift}/workers', [AppProjectShiftWorkerController::class, 'index'])
                    ->name('shifts.workers');
                Route::post('shifts/{shift}/workers', [AppProjectShiftWorkerController::class, 'store'])
                    ->name('shifts.workers.store');
                Route::delete('shifts/{shift}/workers', [AppProjectShiftWorkerController::class, 'destroy'])
                    ->name('shifts.workers.destroy');

                Route::post('checklists/{checklist}/tasks', [AppProjectTaskController::class, 'store'])
                    ->name('tasks.store');

                // Like the web's /issue-of-material routes, behind the inventory module
                Route::prefix('material-issues')
                    ->middleware(EnsureAppModuleEnabled::class . ':inventory')
                    ->name('material-issues.')
                    ->controller(AppProjectMaterialIssueController::class)
                    ->group(function (): void {
                        Route::get('people', 'people')->name('people');
                        Route::post('internal', 'storeInternal')->name('internal.store');
                        Route::patch('internal/{internalIssue}', 'updateInternal')->name('internal.update');
                        Route::delete('internal/{internalIssue}', 'destroyInternal')->name('internal.destroy');
                        Route::post('internal/{internalIssue}/special-items-done', 'closeInternalSpecialItems')
                            ->name('internal.special-items-done');
                        Route::post('external', 'storeExternal')->name('external.store');
                        Route::patch('external/{externalIssue}', 'updateExternal')->name('external.update');
                        Route::delete('external/{externalIssue}', 'destroyExternal')->name('external.destroy');
                        Route::post('external/{externalIssue}/special-items-done', 'closeExternalSpecialItems')
                            ->name('external.special-items-done');
                        Route::post('external/{externalIssue}/return', 'confirmReturn')->name('external.return');
                        Route::post('external/{externalIssue}/return-decline', 'declineReturn')
                            ->name('external.return-decline');
                    });

                Route::patch('team/{user}', [AppProjectTeamController::class, 'update'])->name('team.update');
                Route::delete('team/{user}', [AppProjectTeamController::class, 'destroy'])->name('team.destroy');
            });
        });
});

// Signed download links generated in the project tab payloads — the signature
// is the gate; the device opens these in a browser without the API token.
Route::get('files/{projectFile}', AppProjectFileController::class)
    ->middleware('signed')
    ->name('files.download');
Route::get('crm-files/{crmContact}/{crmProperty}', AppCrmFileController::class)
    ->middleware('signed')
    ->name('crm-files.download');
