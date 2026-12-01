<?php

use App\Http\Controllers\BigCommerceController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\GameSessionController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShopifyController;
use App\Http\Controllers\ShopSessionController;
use App\Http\Controllers\WooCommerceController;
use App\Http\Middleware\ResolveGameSession;
use App\Http\Middleware\ResolveShopSession;
use Illuminate\Support\Facades\Route;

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

Route::prefix('bigcommerce')->name('bigcommerce.')->controller(BigCommerceController::class)->group(function () {
    Route::post('/order', 'orderWebhook')->name('order');
    Route::post('/cart', 'linkCart')->name('cart');
});

Route::prefix('woocommerce')->name('woocommerce.')->controller(WooCommerceController::class)->group(function () {
    Route::post('/auth-callback', 'authCallback')->name('auth-callback');
    Route::post('/order', 'orderWebhook')->name('order');
});

Route::prefix('game-session')->controller(GameSessionController::class)->group(function () {
    Route::post('/', 'create');

    Route::middleware(ResolveGameSession::class)->group(function () {
        Route::get('/', 'show');
        Route::patch('/', 'update');
    });
});

Route::get('/item/{item}', [ItemController::class, 'show']);

Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1');
