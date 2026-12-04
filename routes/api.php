<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Tv\GuestServicesController;
use App\Http\Controllers\Api\Tv\HomeController;
use App\Http\Controllers\Api\Tv\InfoController;
use App\Http\Controllers\Api\Tv\MaintenanceController;
use App\Http\Controllers\Api\Tv\NewsController;
use App\Http\Controllers\Api\Tv\PairingController;
use App\Http\Controllers\Api\Tv\StayController;
use App\Http\Middleware\AuthenticateTvDevice;
use Illuminate\Support\Facades\Route;

/*
| Smart TV device API (FINAL_SPECIFICATION §19B), under /api/tv/v1. Pairing is public but rate limited; everything
| else needs the device's own token and works only from the device's room.
*/
Route::prefix('tv/v1')->name('api.tv.')->group(function (): void {
    Route::post('/pairing', [PairingController::class, 'start'])->middleware('throttle:tv-pairing')->name('pairing.start');
    Route::post('/pairing/status', [PairingController::class, 'status'])->middleware('throttle:tv-pairing-status')->name('pairing.status');

    Route::middleware([AuthenticateTvDevice::class, 'throttle:tv-device'])->group(function (): void {
        Route::get('/home', [HomeController::class, 'show'])->name('home');
        Route::post('/heartbeat', [HomeController::class, 'heartbeat'])->name('heartbeat');
        Route::post('/maintenance', [MaintenanceController::class, 'unlock'])->name('maintenance');
        Route::get('/info', InfoController::class)->name('info');
        Route::get('/news', NewsController::class)->name('news');
        Route::get('/stay', [StayController::class, 'show'])->name('stay');
        Route::post('/stay', [StayController::class, 'act'])->middleware('throttle:tv-guest-action')->name('stay.act');
        Route::get('/requests', [GuestServicesController::class, 'requests'])->name('requests');
        Route::post('/requests', [GuestServicesController::class, 'storeRequest'])->middleware('throttle:tv-guest-action')->name('requests.store');
        Route::get('/messages', [GuestServicesController::class, 'messages'])->name('messages');
        Route::post('/messages', [GuestServicesController::class, 'storeMessage'])->middleware('throttle:tv-guest-action')->name('messages.store');
    });
});
