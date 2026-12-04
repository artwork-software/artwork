<?php

use App\Http\Controllers\RoomController;
use Artwork\Core\Api\Middleware\RejectTransientTokens;
use Artwork\Modules\AppApi\Http\Middleware\EnsureAppModuleEnabled;
use Artwork\Modules\Chat\Http\Controllers\ChatController;
use Artwork\Modules\Inventory\Http\Controllers\Api\InventoryArticleApiController;
use Artwork\Modules\User\Services\UserStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Middleware\CheckToken;
use Artwork\Modules\Inventory\Http\Controllers\Api\InventoryCategoryApiController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// get all timeline presets with times count
// Die Liste dient dem Import in den Ablaufplan eines Termins: gleiche Schranke wie der Import selbst.
Route::middleware('auth:sanctum')->get('/timeline-presets', function (Request $request) {
    $event = \Artwork\Modules\Event\Models\Event::findOrFail($request->integer('event'));
    Gate::authorize('editTimeline', $event);

    return \Artwork\Modules\Shift\Models\ShiftPresetTimeline::withCount('times')->get();
})->name('timeline-presets.all');


Route::middleware('auth:sanctum')->post('/chat/store', [ChatController::class, 'storeChat'])->name('chat.store');
Route::middleware('auth:sanctum')->post('/chat/message/{message}/read', [
    ChatController::class,
    'markAsRead',
])->name('chat-system.mark-as-read');
Route::middleware('auth:sanctum')->post('/chat/messages/read', [
    ChatController::class,
    'markMultipleAsRead',
])->name('chat-system.mark-multiple-as-read');

// Präsenzstatus (Chat): nur eigener Status, gemeinsamer Chat oder Dienstplan-Sichtrecht.
Route::middleware('auth:sanctum')->get('/user-status/{id}', function (
    int $id,
    Request $request,
    UserStatusService $service
) {
    $user = $request->user();
    abort_unless(
        $user->id === $id
        || $user->can(\Artwork\Modules\Permission\Enums\PermissionEnum::VIEW_SHIFT_PLAN->value)
        || $user->chats()->whereHas('users', static fn ($query) => $query->whereKey($id))->exists(),
        403
    );

    return response()->json(['status' => $service->getStatus($id)]);
})->whereNumber('id')->name('user-status.show');

Route::get('/inventory/categories', [
    \Artwork\Modules\Inventory\Http\Controllers\InventoryCategoryController::class,
    'getAllCategories',
])
    // Die /api-Routen laufen nicht durch ModuleSettingsMiddleware: Modul-Schalter hier ausdrücklich.
    ->middleware(['auth:sanctum', EnsureAppModuleEnabled::class . ':inventory'])
    ->name('inventory.categories.get-all');

Route::post('/room/search', [RoomController::class, 'search'])
    ->middleware('auth:sanctum')
    ->name('room.search');


Route::post('/inventory/article/search', [
    \Artwork\Modules\Inventory\Http\Controllers\InventoryArticleController::class,
    'search',
])
    ->middleware(['auth:sanctum', EnsureAppModuleEnabled::class . ':inventory'])
    ->name('inventory.articles.search');


// Inventory API routes
//
// DEPRECATED: unversioniert. Nachfolger ist /api/v1/inventory* in routes/api_v1.php; diese Pfade
// verschwinden, sobald alle Verbraucher umgestellt sind.
//
// Ab hier scope-pflichtig: Tokens, die vor Einführung der Scopes ausgegeben wurden, tragen eine
// leere Scope-Menge im signierten JWT und lassen sich nicht nachrüsten — sie müssen neu erstellt
// werden. Bewusst ein eigener Deploy, damit dafür ein Zeitfenster bleibt.
Route::middleware([
    RejectTransientTokens::class,
    'auth:api',
    CheckToken::using('inventory:read'),
])->group(function (): void {
    Route::get('/inventory', [InventoryCategoryApiController::class, 'index']);
    Route::get('/inventory/articles', [InventoryArticleApiController::class, 'index']);
    Route::get('/inventory/articles/{article}', [InventoryArticleApiController::class, 'show']);
});
