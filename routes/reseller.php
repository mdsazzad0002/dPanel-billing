<?php

use App\Http\Controllers\Reseller\CustomerController;
use App\Http\Controllers\Reseller\OrderController;
use App\Http\Controllers\Reseller\OverviewController;
use App\Http\Controllers\Reseller\ServiceController;
use App\Http\Middleware\LogActivity;
use Illuminate\Support\Facades\Route;

// A reseller sees only their own customers, and only the hosting they pay for.
Route::middleware(['auth', 'verified', 'reseller', LogActivity::class])->prefix('reseller')->name('reseller.')->group(function () {
    Route::get('/', [OverviewController::class, 'index'])->name('index');
    Route::get('prices', [OverviewController::class, 'prices'])->name('prices');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    // Every new customer gets an email.
    Route::post('customers', [CustomerController::class, 'store'])->middleware('throttle:10,1')->name('customers.store');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
    Route::post('customers/{customer}/invite', [CustomerController::class, 'invite'])->whereNumber('customer')->middleware('throttle:5,1')->name('customers.invite');

    Route::get('customers/{customer}/order', [OrderController::class, 'create'])->whereNumber('customer')->name('orders.create');
    Route::post('customers/{customer}/order', [OrderController::class, 'store'])->whereNumber('customer')->middleware('throttle:20,1')->name('orders.store');

    Route::get('services', [ServiceController::class, 'index'])->name('services.index');
    Route::prefix('services/{service}')->whereNumber('service')->name('services.')->group(function () {
        Route::get('/', [ServiceController::class, 'show'])->name('show');
        Route::middleware('throttle:20,1')->group(function () {
            Route::post('login', [ServiceController::class, 'login'])->name('login');
            Route::put('price', [ServiceController::class, 'price'])->name('price');
            Route::post('upgrade', [ServiceController::class, 'upgrade'])->name('upgrade');
            Route::post('suspend', [ServiceController::class, 'suspend'])->name('suspend');
            Route::post('restore', [ServiceController::class, 'restore'])->name('restore');
            Route::post('terminate', [ServiceController::class, 'terminate'])->name('terminate');
        });
    });
});
