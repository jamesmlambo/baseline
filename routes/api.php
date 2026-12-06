<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Staff\AuthController as StaffAuthController;
use App\Http\Controllers\Api\Staff\DeviceController as StaffDeviceController;
use App\Http\Controllers\Api\Staff\FeatureController as StaffFeatureController;
use App\Http\Controllers\Api\Staff\MessageController as StaffMessageController;
use App\Http\Controllers\Api\Staff\MyDayController;
use App\Http\Controllers\Api\Staff\TaskController as StaffTaskController;
use App\Http\Controllers\Api\Tv\CheckoutController as TvCheckoutController;
use App\Http\Controllers\Api\Tv\FoodController as TvFoodController;
use App\Http\Controllers\Api\Tv\GuestServicesController;
use App\Http\Controllers\Api\Tv\HomeController;
use App\Http\Controllers\Api\Tv\InfoController;
use App\Http\Controllers\Api\Tv\MaintenanceController;
use App\Http\Controllers\Api\Tv\NewsController;
use App\Http\Controllers\Api\Tv\PairingController;
use App\Http\Controllers\Api\Tv\StayController;
use App\Http\Middleware\AuthenticateStaffDevice;
use App\Http\Middleware\AuthenticateTvDevice;
use App\Http\Middleware\IdempotentRequests;
use Illuminate\Broadcasting\BroadcastController;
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
        // TV-12: room-service menu and orders; TV-14/15: checkout and feedback.
        Route::get('/food', [TvFoodController::class, 'show'])->name('food');
        Route::post('/food', [TvFoodController::class, 'store'])->middleware('throttle:tv-guest-action')->name('food.store');
        Route::get('/checkout', [TvCheckoutController::class, 'show'])->name('checkout');
        Route::post('/checkout', [TvCheckoutController::class, 'store'])->middleware('throttle:tv-guest-action')->name('checkout.store');
        Route::get('/requests', [GuestServicesController::class, 'requests'])->name('requests');
        Route::post('/requests', [GuestServicesController::class, 'storeRequest'])->middleware('throttle:tv-guest-action')->name('requests.store');
        Route::get('/messages', [GuestServicesController::class, 'messages'])->name('messages');
        Route::post('/messages', [GuestServicesController::class, 'storeMessage'])->middleware('throttle:tv-guest-action')->name('messages.store');
    });
});

/*
| Staff API (MP-01), under /api/staff/v1, for the future Android/iOS staff app and Windows app. Each signed-in device
| has its own Sanctum token; every action is still checked against the same policies as the web panels.
*/
Route::prefix('staff/v1')->name('api.staff.')->group(function (): void {
    Route::post('/sign-in', [StaffAuthController::class, 'signIn'])->middleware('throttle:staff-sign-in')->name('sign-in');

    // MP-05: an Idempotency-Key header makes any write safe to retry.
    Route::middleware(['auth:sanctum', AuthenticateStaffDevice::class, 'throttle:staff-api', IdempotentRequests::class])->group(function (): void {
        Route::get('/me', [StaffAuthController::class, 'me'])->name('me');
        Route::get('/me/photo', [StaffAuthController::class, 'photo'])->name('me.photo');
        // MP-03: signs the app in to its private Reverb channel (App.Models.User.{id}), same rules as routes/channels.php.
        Route::match(['get', 'post'], '/broadcasting/auth', [BroadcastController::class, 'authenticate'])->name('broadcasting.auth');
        Route::post('/sign-out', [StaffAuthController::class, 'signOut'])->name('sign-out');
        Route::get('/devices', [StaffDeviceController::class, 'index'])->name('devices.index');
        Route::patch('/devices/current', [StaffDeviceController::class, 'updateCurrent'])->name('devices.current');
        Route::delete('/devices/{device}', [StaffDeviceController::class, 'destroy'])->whereNumber('device')->name('devices.destroy');

        // MP-02: what a staff phone needs first.
        Route::get('/my-day', [MyDayController::class, 'show'])->name('my-day');
        Route::get('/alerts', [MyDayController::class, 'alerts'])->name('alerts');

        // MP-08: staff screens the app draws from a description, so new features need no app update.
        Route::get('/features/{feature}', [StaffFeatureController::class, 'show'])->where('feature', '[a-z0-9-]+')->name('features.show');
        Route::post('/features/{feature}/actions/{action}', [StaffFeatureController::class, 'run'])->where(['feature' => '[a-z0-9-]+', 'action' => '[a-z0-9-]+'])->name('features.run');

        Route::whereNumber('task')->group(function (): void {
            Route::get('/tasks', [StaffTaskController::class, 'index'])->name('tasks.index');
            Route::get('/tasks/{task}', [StaffTaskController::class, 'show'])->name('tasks.show');
            Route::post('/tasks/{task}/start', [StaffTaskController::class, 'start'])->name('tasks.start');
            Route::post('/tasks/{task}/progress', [StaffTaskController::class, 'progress'])->name('tasks.progress');
            Route::post('/tasks/{task}/already-done', [StaffTaskController::class, 'alreadyDone'])->name('tasks.already-done');
            Route::post('/tasks/{task}/complete', [StaffTaskController::class, 'complete'])->name('tasks.complete');
        });

        Route::get('/messages', [StaffMessageController::class, 'conversations'])->name('messages.index');
        Route::get('/messages/people', [StaffMessageController::class, 'people'])->name('messages.people');
        Route::get('/messages/{person}', [StaffMessageController::class, 'thread'])->whereNumber('person')->name('messages.thread');
        Route::post('/messages/{person}', [StaffMessageController::class, 'send'])->whereNumber('person')->middleware('throttle:staff-send')->name('messages.send');
        Route::delete('/messages/{message}', [StaffMessageController::class, 'destroy'])->whereNumber('message')->name('messages.destroy');
        // MSG-07: a picture or PDF sent in a message, for its sender and recipient only.
        Route::get('/messages/{message}/attachments/{media}', [StaffMessageController::class, 'attachment'])->whereNumber(['message', 'media'])->name('messages.attachment');
    });
});
