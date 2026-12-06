<?php

declare(strict_types=1);

require_once __DIR__.'/StaffTestHelpers.php';

use App\Enums\StaffRole;
use App\Filament\Pages\Messages as AdminMessages;
use App\Filament\Staff\Pages\Messages;
use App\Filament\Staff\Widgets\MyDay;
use App\Models\StaffMessage;
use App\Models\User;
use App\Notifications\StaffAlert;
use App\Services\Messaging\StaffMessages;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function pdfFile(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, '%PDF-1.4
1 0 obj << /Type /Catalog >> endobj
trailer << /Root 1 0 R >>
%%EOF
');
}

beforeEach(function (): void {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('staff'));
});

it('MSG-07 lets a worker message another worker, who reads it and replies', function (): void {
    $thato = staffUser(StaffRole::HousekeepingWorker);
    $valencia = staffUser(StaffRole::HousekeepingWorker);

    $this->actingAs($thato);
    Livewire::test(Messages::class)
        ->set('newPerson', $valencia->id)
        ->assertSet('with', $valencia->id)
        ->set('body', 'Can you bring towels to Room 3?')
        ->call('send')
        ->assertSet('body', '')
        ->assertSee('Can you bring towels to Room 3?');

    expect(app(StaffMessages::class)->unreadCount($valencia))->toBe(1)
        ->and(Messages::getNavigationBadge())->toBeNull();

    $this->actingAs($valencia);
    expect(Messages::getNavigationBadge())->toBe('1');

    Livewire::test(Messages::class, ['with' => $thato->id])
        ->assertSee('Can you bring towels to Room 3?')
        ->set('body', 'On my way')
        ->call('send');

    expect(app(StaffMessages::class)->unreadCount($valencia))->toBe(0)
        ->and(StaffMessage::query()->count())->toBe(2);
});

it('MSG-07 lets workers, managers and reception message each other from either panel', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $manager = staffUser(StaffRole::Manager);
    $receptionist = staffUser(StaffRole::Receptionist);

    app(StaffMessages::class)->send($worker, $manager, 'Geyser in Room 5 is leaking');
    app(StaffMessages::class)->send($receptionist, $worker, 'Guest in Room 2 wants extra pillows');

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs($manager);
    Livewire::test(AdminMessages::class, ['with' => $worker->id])->assertOk()->assertSee('Geyser in Room 5 is leaking');
});

it('MSG-07 keeps messages private: the text is encrypted and nobody else can read the conversation, managers included', function (): void {
    $one = staffUser(StaffRole::HousekeepingWorker);
    $two = staffUser(StaffRole::HousekeepingWorker);
    $message = app(StaffMessages::class)->send($one, $two, 'Private note');

    expect(DB::table('staff_messages')->value('body'))->not->toContain('Private note')
        ->and(staffUser(StaffRole::Owner, StaffRole::Administrator)->can('view', $message))->toBeFalse()
        ->and($two->can('view', $message))->toBeTrue();

    $this->actingAs(staffUser(StaffRole::Manager));
    Livewire::test(Messages::class, ['with' => $one->id])->assertDontSee('Private note');
});

it('MSG-07 emails "you have a message" without the text, once until it is read', function (): void {
    $one = staffUser(StaffRole::HousekeepingWorker);
    $two = staffUser(StaffRole::HousekeepingWorker);
    $messages = app(StaffMessages::class);

    $messages->send($one, $two, 'First');
    $messages->send($one, $two, 'Second');

    Notification::assertSentToTimes($two, StaffAlert::class, 1);
    Notification::assertSentTo($two, StaffAlert::class, fn (StaffAlert $alert): bool => ! str_contains(serialize($alert), 'First'));
});

it('MSG-07 refuses empty or very long messages, messages to yourself, and inactive logins', function (): void {
    $one = staffUser(StaffRole::HousekeepingWorker);
    $two = staffUser(StaffRole::HousekeepingWorker);
    $messages = app(StaffMessages::class);
    $left = staffUser(StaffRole::HousekeepingWorker);
    $left->forceFill(['is_active' => false])->save();

    expect(fn () => $messages->send($one, $two, '   '))->toThrow(InvalidArgumentException::class, 'Write a message')
        ->and(fn () => $messages->send($one, $two, str_repeat('a', StaffMessages::MAX_LENGTH + 1)))->toThrow(InvalidArgumentException::class, 'under')
        ->and(fn () => $messages->send($one, $one, 'Hi'))->toThrow(InvalidArgumentException::class, 'someone else')
        ->and(fn () => $messages->send($one, $left, 'Hi'))->toThrow(InvalidArgumentException::class, 'cannot receive')
        ->and(fn () => $messages->send($left, $one, 'Hi'))->toThrow(AuthorizationException::class)
        ->and(fn () => $messages->send(User::factory()->create(), $one, 'Hi'))->toThrow(AuthorizationException::class);
});

it('DASH-01 shows workers their day and links instead of the sign-out card', function (): void {
    $employee = activeEmployee(staffUser(StaffRole::HousekeepingWorker), 'Thato');
    rosterOn($employee, dayShift());
    app(StaffMessages::class)->send(staffUser(StaffRole::Manager), $employee->user, 'Welcome');
    $this->actingAs($employee->user);

    Livewire::test(MyDay::class)
        ->assertSeeText('Hello, Thato')
        ->assertSee('shift')
        ->assertSee('1 unread')
        ->assertSee('What I Am Doing')
        ->assertSee('My tasks')
        ->assertSee('Messages');

    expect(collect(Filament::getPanel('staff')->getWidgets()))->not->toContain(Filament\Widgets\AccountWidget::class)
        ->and(Dashboard::class)->toBeIn(Filament::getPanel('staff')->getPages());
});

it('MSG-07 sends PDF and picture attachments, with or without text, and shows them in the conversation', function (): void {
    Storage::fake(config('filesystems.default'));
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $manager = staffUser(StaffRole::Manager);
    $this->actingAs($worker);

    Livewire::test(Messages::class, ['with' => $manager->id])
        ->set('attachments', [pdfFile('leave form.pdf'), UploadedFile::fake()->image('broken tap.jpg')])
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('attachments', [])
        ->assertSee('leave form.pdf')
        ->assertSee('broken tap');

    $message = StaffMessage::query()->sole();

    expect($message->body)->toBe('')
        ->and($message->getMedia('attachments')->pluck('mime_type')->sort()->values()->all())->toBe(['application/pdf', 'image/jpeg']);
});

it('MSG-07 refuses attachments that are not a PDF or a picture, too big, or too many', function (): void {
    Storage::fake(config('filesystems.default'));
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $manager = staffUser(StaffRole::Manager);
    $this->actingAs($worker);

    Livewire::test(Messages::class, ['with' => $manager->id])
        ->set('attachments', [UploadedFile::fake()->create('report.docx', 20, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')])
        ->call('send')
        ->assertHasErrors('attachments.0');

    Livewire::test(Messages::class, ['with' => $manager->id])
        ->set('attachments', [UploadedFile::fake()->create('huge.pdf', StaffMessage::MAX_ATTACHMENT_KB + 1, 'application/pdf')])
        ->call('send')
        ->assertHasErrors('attachments.0');

    expect(fn () => app(StaffMessages::class)->send($worker, $manager, 'x', [UploadedFile::fake()->create('run.exe', 5, 'application/x-msdownload')]))
        ->toThrow(InvalidArgumentException::class, 'only PDF files and pictures')
        ->and(fn () => app(StaffMessages::class)->send($worker, $manager, 'x', array_map(fn (int $n) => UploadedFile::fake()->image("p{$n}.png"), range(1, 6))))
        ->toThrow(InvalidArgumentException::class, 'at most')
        ->and(StaffMessage::query()->count())->toBe(0);
});

it('MSG-07 lets only the sender and the recipient open an attachment', function (): void {
    Storage::fake(config('filesystems.default'));
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $manager = staffUser(StaffRole::Manager);
    $message = app(StaffMessages::class)->send($worker, $manager, 'Payslip query', [pdfFile('payslip.pdf')]);
    $other = app(StaffMessages::class)->send($manager, $worker, 'Noted', [UploadedFile::fake()->image('note.png')]);
    $file = $message->getFirstMedia('attachments');
    $url = route('staff-messages.attachment', ['message' => $message, 'media' => $file]);

    $this->actingAs($worker)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Security-Policy', 'sandbox');
    $this->actingAs($manager)->get($url)->assertOk();
    $this->actingAs(staffUser(StaffRole::Owner, StaffRole::Administrator))->get($url)->assertForbidden();
    $this->actingAs(staffUser(StaffRole::HousekeepingWorker))->get($url)->assertForbidden();
    $this->actingAs($worker)->get(route('staff-messages.attachment', ['message' => $message, 'media' => $other->getFirstMedia('attachments')]))->assertNotFound();

    auth()->logout();
    $this->get($url)->assertForbidden();
});

it('MSG-07 lets the sender delete a message for both people: the text and files are gone and the chat says so', function (): void {
    Storage::fake(config('filesystems.default'));
    $thato = staffUser(StaffRole::HousekeepingWorker);
    $valencia = staffUser(StaffRole::HousekeepingWorker);
    $message = app(StaffMessages::class)->send($thato, $valencia, 'Wrong room, sorry', [pdfFile('roster.pdf')]);

    $this->actingAs($thato);
    Livewire::test(Messages::class, ['with' => $valencia->id])
        ->assertSee('Delete')
        ->call('deleteMessage', $message->id)
        ->assertSee('Message deleted')
        ->assertDontSee('Wrong room, sorry')
        ->assertDontSee('roster.pdf');

    $message->refresh();
    expect($message->isRemoved())->toBeTrue()
        ->and($message->body)->toBe('')
        ->and($message->getMedia('attachments'))->toBeEmpty()
        ->and(app(StaffMessages::class)->unreadCount($valencia))->toBe(0)
        ->and(DB::table('activity_log')->where('event', 'staff_message_deleted')->value('description'))->toBe('Message deleted')
        ->and(DB::table('activity_log')->where('event', 'staff_message_deleted')->value('properties'))->not->toContain('Wrong room');

    $this->actingAs($valencia);
    Livewire::test(Messages::class, ['with' => $thato->id])->assertSee('Message deleted')->assertDontSee('Wrong room, sorry');
});

it('MSG-07 does not let the recipient or anyone else delete a message', function (): void {
    $thato = staffUser(StaffRole::HousekeepingWorker);
    $valencia = staffUser(StaffRole::HousekeepingWorker);
    $manager = staffUser(StaffRole::Manager);
    $message = app(StaffMessages::class)->send($thato, $valencia, 'Towels please');

    $this->actingAs($valencia);
    Livewire::test(Messages::class, ['with' => $thato->id])->assertDontSee('wire:click="deleteMessage', false)->call('deleteMessage', $message->id);

    expect(fn () => app(StaffMessages::class)->delete($manager, $message))->toThrow(AuthorizationException::class)
        ->and($message->fresh()->isRemoved())->toBeFalse()
        ->and($message->fresh()->body)->toBe('Towels please');
});
