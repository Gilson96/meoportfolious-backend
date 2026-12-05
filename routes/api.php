<?php

use App\Http\Controllers\AboutMeController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\GameSessionController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShopifyController;
use App\Http\Controllers\ShopInfoController;
use App\Http\Controllers\ShopSessionController;
use App\Http\Middleware\ResolveGameSession;
use App\Http\Middleware\ResolveShopSession;
use Illuminate\Support\Facades\Route;

Route::get('/about-me', [AboutMeController::class, 'show']);
Route::get('/shop-info', [ShopInfoController::class, 'index']);

Route::prefix('shop')->group(function () {
    Route::get('/', [ShopController::class, 'index']);
    Route::get('/{shop}', [ShopController::class, 'show']);

    Route::post('/{shop}/session', [ShopSessionController::class, 'create'])->middleware(ResolveGameSession::class);
});

Route::prefix('shop-session')->controller(ShopSessionController::class)->group(function () {
    Route::middleware(ResolveShopSession::class)->group(function () {
        Route::get('/', 'show');
        Route::delete('/', 'destroy');
    });
});

Route::prefix('shopify')->name('shopify.')->controller(ShopifyController::class)->group(function () {
    Route::post('/order_create', 'shopifyOrder')->name('order_create');
    Route::post('/app_uninstalled', 'appUninstall')->name('app_uninstalled');
    Route::post('/cart/buy', 'cartBuy')->name('cart-buy');
});

Route::prefix('game-session')->controller(GameSessionController::class)->group(function () {
    Route::post('/', 'create');

    Route::middleware(ResolveGameSession::class)->group(function () {
        Route::get('/', 'show');
        Route::patch('/', 'update');
    });
});

Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1');
