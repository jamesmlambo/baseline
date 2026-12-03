<?php

declare(strict_types=1);

require_once __DIR__.'/FinanceTestHelpers.php';

use App\Enums\StaffRole;
use App\Filament\Resources\SentEmails\Pages\ListSentEmails;
use App\Filament\Resources\SentEmails\Pages\ViewSentEmail;
use App\Mail\PortalCodeMail;
use App\Models\SentEmail;
use App\Services\Finance\InvoiceDelivery;
use Database\Seeders\MessageTemplateSeeder;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    seedFinanceSettings();
    $this->seed(MessageTemplateSeeder::class);
    $this->travelTo(now('Africa/Johannesburg')->setDate(2027, 6, 1)->setTime(9, 0));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('PAY-02 keeps a copy of every invoice email, with who sent it and which invoice it was', function (): void {
    $invoice = reserve()->currentInvoice();
    SentEmail::query()->delete();
    $owner = staffUser(StaffRole::Owner);
    $this->actingAs($owner);

    app(InvoiceDelivery::class)->email($invoice, 'accounts@example.test', $owner, 'Thanks for staying.');

    $email = SentEmail::query()->sole();

    expect($email->kind)->toBe('invoice')
        ->and($email->recipients)->toBe('accounts@example.test')
        ->and($email->subject)->toContain($invoice->number)
        ->and($email->html_body)->toContain('Thanks for staying.')
        ->and($email->related->is($invoice))->toBeTrue()
        ->and($email->sent_by)->toBe($owner->id)
        ->and($email->getRawOriginal('recipients'))->not->toContain('accounts@example.test');

    Livewire::test(ListSentEmails::class)
        ->assertCanSeeTableRecords([$email])
        ->filterTable('kind', 'invoice')
        ->assertCanSeeTableRecords([$email]);

    Livewire::test(ViewSentEmail::class, ['record' => $email->getRouteKey()])
        ->assertOk()
        ->assertSee('accounts@example.test')
        ->assertSee('Invoice '.$invoice->number)
        ->assertSeeHtml('sandbox=""');
});

it('lists sign-in and password emails without keeping their one-time links', function (): void {
    $owner = staffUser(StaffRole::Owner);
    SentEmail::query()->delete();

    $notification = new ResetPassword('secret-token-123');
    $notification->url = 'https://example.test/reset/secret-token-123';
    $owner->notify($notification);

    $email = SentEmail::query()->sole();

    expect($email->kind)->toBe('account')
        ->and($email->html_body)->toBeNull()
        ->and($email->text_body)->toBeNull();
});

it('GST-03 lists guest-portal emails without keeping the sign-in code or link', function (): void {
    SentEmail::query()->delete();

    Mail::to('guest@example.test')->send(new PortalCodeMail('482913', 5));

    $email = SentEmail::query()->sole();

    expect($email->kind)->toBe('portal')
        ->and($email->recipients)->toBe('guest@example.test')
        ->and($email->html_body)->toBeNull()
        ->and($email->text_body)->toBeNull();
});

it('keeps the Emails section to the owner, managers and administrators', function (): void {
    $this->actingAs(staffUser(StaffRole::Receptionist));
    Livewire::test(ListSentEmails::class)->assertForbidden();

    $this->actingAs(staffUser(StaffRole::Manager));
    Livewire::test(ListSentEmails::class)->assertOk();
});
