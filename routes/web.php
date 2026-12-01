<?php

use App\Http\Controllers\BigCommerceController;
use App\Http\Controllers\ShopifyController;
use App\Http\Controllers\WooCommerceController;
use Illuminate\Support\Facades\Route;

Route::get('shopify/auth', [ShopifyController::class, 'getAuth'])->name('shopify.auth');
Route::get('shopify/auth-redirect', [ShopifyController::class, 'authRedirect'])->name('shopify.auth-redirect');
Route::get('bigcommerce/auth', [BigCommerceController::class, 'getAuth'])->name('bigcommerce.auth');
Route::get('bigcommerce/load', [BigCommerceController::class, 'authRedirect'])->name('bigcommerce.auth-redirect');
Route::get('bigcommerce/uninstall', [BigCommerceController::class, 'uninstall'])->name('bigcommerce.uninstall');
Route::get('woocommerce/connect', [WooCommerceController::class, 'connect'])->name('woocommerce.connect');
Route::get('woocommerce/auth', [WooCommerceController::class, 'authReturn'])->name('woocommerce.return');
