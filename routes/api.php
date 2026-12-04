<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Tv\HomeController;
use App\Http\Controllers\Api\Tv\MaintenanceController;
use App\Http\Controllers\Api\Tv\PairingController;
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
    });
});
