<?php

declare(strict_types=1);

use App\Http\Controllers\AppStartController;
use App\Http\Controllers\Dev\FakeGatewayController;
use App\Http\Controllers\EmployeePhotoController;
use App\Http\Controllers\HikvisionEventController;
use App\Http\Controllers\IcalExportController;
use App\Http\Controllers\MailCentreController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\Site\AvailabilityController;
use App\Http\Controllers\Site\BookingController;
use App\Http\Controllers\Site\BookingPaymentController;
use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\DocumentController;
use App\Http\Controllers\Site\FaqController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\NewsController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\PayfastRedirectController;
use App\Http\Controllers\Site\PriceListController;
use App\Http\Controllers\Site\RedirectController;
use App\Http\Controllers\Site\RoomController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\StaffMessageAttachmentController;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
// APP-01: the installed staff app starts here.
Route::get('/app', AppStartController::class)->name('app.start');
// NOTIF-02: switch alerts on or off for this device.
Route::middleware(['auth', 'throttle:20,1'])->group(function (): void {
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
    Route::get('/push-subscriptions/status', [PushSubscriptionController::class, 'status'])->name('push-subscriptions.status');
    Route::post('/push-subscriptions/test', [PushSubscriptionController::class, 'test'])->name('push-subscriptions.test');
});

Route::get('/rooms', [RoomController::class, 'index'])->name('rooms.index');
Route::get('/rooms/{slug}', [RoomController::class, 'show'])->name('rooms.show');

Route::get('/news', [NewsController::class, 'index'])->name('news.index');
Route::get('/news/{slug}', [NewsController::class, 'show'])->name('news.show');

Route::get('/faqs', FaqController::class)->name('faqs');

Route::get('/check-availability', AvailabilityController::class)->name('availability');

Route::get('/book', [BookingController::class, 'create'])->name('book');
Route::post('/book', [BookingController::class, 'store'])
    ->middleware('throttle:enquiries')
    ->name('book.store');

// Guest booking pages, addressed by an unguessable token (no personal data in the URL).
Route::prefix('/booking/{token}')->where(['token' => '[A-Za-z0-9]{48}'])->group(function (): void {
    Route::get('/', [BookingController::class, 'show'])->name('booking.show');
    Route::post('/pay', [BookingPaymentController::class, 'pay'])->middleware('throttle:enquiries')->name('booking.pay');
    Route::post('/eft', [BookingPaymentController::class, 'eftNotice'])->middleware('throttle:enquiries')->name('booking.eft');
    Route::get('/return', [BookingPaymentController::class, 'return'])->name('booking.return');
});

// WhatsApp price lists (WA-01): short path, unguessable token.
Route::get('/p/{token}', [PriceListController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{48}')
    ->name('price-list.show');

Route::get('/documents/{type}/{token}', DocumentController::class)
    ->where(['type' => 'invoice|receipt|quotation', 'token' => '[A-Za-z0-9]{48}'])
    ->name('documents.show');

// WFM-01: private employee photos (the employee themselves or management only).
Route::get('/people/photo/{employee}', EmployeePhotoController::class)
    ->middleware('web')
    ->whereNumber('employee')
    ->name('staff.photo');

// MSG-07: private message attachments (the sender and the recipient only).
Route::get('/messages/{message}/attachments/{media}', StaffMessageAttachmentController::class)
    ->middleware('web')
    ->whereNumber(['message', 'media'])
    ->name('staff-messages.attachment');

// MAIL-01: Email Centre message HTML (cleaned, sandboxed) and attachments, for those who may open the mailbox.
Route::middleware('web')->prefix('email-centre')->whereNumber(['message', 'attachment'])->group(function (): void {
    Route::get('/messages/{message}/body', [MailCentreController::class, 'body'])->name('email-centre.body');
    Route::get('/attachments/{attachment}', [MailCentreController::class, 'attachment'])->name('email-centre.attachment');
});

// PAY-05: hands the guest to PayFast's hosted page (PayFast takes a signed form POST, not a link).
Route::get('/payments/payfast/{reference}', PayfastRedirectController::class)
    ->middleware('signed')
    ->name('payments.payfast.redirect');

Route::post('/webhooks/payments/{gateway}', PaymentWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.payments');

// ATT-01: clock-ins pushed by the Hikvision terminal (secret link; off until the on-site test passes).
// After an outage the terminal replays its stored events at about two a second, hence the higher limit.
Route::post('/webhooks/attendance/hikvision/{token}', HikvisionEventController::class)
    ->middleware('throttle:600,1')
    ->name('webhooks.hikvision');

if (PaymentGatewayManager::fakeAllowed()) {
    Route::get('/dev/fake-gateway', [FakeGatewayController::class, 'show'])->middleware('signed')->name('dev.fake-gateway.show');
    Route::post('/dev/fake-gateway', [FakeGatewayController::class, 'complete'])->middleware('signed')->name('dev.fake-gateway.complete');
}

require __DIR__.'/portal.php';

// CHN-02: per-room availability calendar for a channel (secret link, dates only).
Route::get('/ical/{token}.ics', IcalExportController::class)
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:60,1')
    ->name('ical.export');

Route::get('/contact-us', [ContactController::class, 'show'])->name('contact');
Route::post('/contact-us', [ContactController::class, 'store'])
    ->middleware('throttle:enquiries')
    ->name('contact.store');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// CMS pages by slug (about-us, house-rules, ...). Must stay last before the fallback.
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '(?!(?:admin|staff|stay|livewire|storage|up|filament|booking|documents|webhooks|dev|ical)$)[a-z0-9-]+')
    ->name('page');

// Unknown URLs: follow an old-site redirect if one exists (WEB-05), otherwise 404.
Route::fallback(RedirectController::class);
