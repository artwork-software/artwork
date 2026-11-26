<?php

use Artwork\Modules\Inventory\Http\Controllers\InventoryShopController;
use Illuminate\Support\Facades\Route;

/*
 * Öffentlicher Shop des Inventars (ohne Anmeldung). Eigene Middleware-Gruppe `shop`:
 * Schalter in den Einstellungen, Sicherheits-Header, Sitzung nur für den CSRF-Schutz der Anfrage.
 */
Route::middleware('shop')->prefix('shop')->name('shop.')->group(function (): void {
    Route::middleware('throttle:180,1,shop-read')->group(function (): void {
        Route::get('/', [InventoryShopController::class, 'index'])->name('index');
        Route::get('/articles/{article}', [InventoryShopController::class, 'show'])
            ->whereNumber('article')
            ->name('articles.show');
        // Verfügbarkeit eines Artikels je Tag eines Monats (Kalender auf der Artikelseite)
        Route::get('/articles/{article}/availability', [InventoryShopController::class, 'availability'])
            ->whereNumber('article')
            ->name('articles.availability');
        Route::post('/locale', [InventoryShopController::class, 'locale'])->name('locale');
        // Code am Stück scannen (Kamera des Telefons)
        Route::post('/scan', [InventoryShopController::class, 'scan'])->name('scan');
        Route::get('/cart', [InventoryShopController::class, 'cart'])->name('cart');
        Route::post('/cart/items', [InventoryShopController::class, 'cartItems'])->name('cart.items');
        Route::get('/requests/sent', [InventoryShopController::class, 'requestSent'])->name('requests.sent');
        // Stand der eigenen Anfrage über den Link aus der Bestätigung
        Route::get('/requests/status/{token}', [InventoryShopController::class, 'requestStatus'])
            ->where('token', '[A-Za-z0-9]{20,64}')
            ->name('requests.status');
    });

    // Anfragen: wenige je Minute und je Stunde und Adresse, damit das Formular kein Spam-Kanal wird
    Route::post('/requests', [InventoryShopController::class, 'storeRequest'])
        ->middleware(['throttle:5,1,shop-request-minute', 'throttle:30,60,shop-request-hour'])
        ->name('requests.store');
});
