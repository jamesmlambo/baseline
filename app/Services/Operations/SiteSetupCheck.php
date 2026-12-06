<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\EmployeeStatus;
use App\Models\AccommodationType;
use App\Models\Employee;
use App\Models\Mailbox;
use App\Models\Setting;
use App\Services\Ai\AiSettings;
use Illuminate\Support\Str;

/**
 * DASH-02: what this site is missing for its everyday features to show and work. Set-up lives in each site's own
 * database, so a site can run the same code as another and still lack a mailbox, rooms or staff logins (Cloud
 * missed the Email Centre this way, 6 Dec 2026). Shown on the dashboard so a gap is seen at once, not found later.
 * Unlike ProductionReadiness (the go-live checklist for the server), this only looks at what staff set up.
 */
final class SiteSetupCheck
{
    /** Failed mailbox checks in a row before the mailbox is reported (the first few are retried quietly). */
    public const MAILBOX_FAILURES_REPORTED = 3;

    public function __construct(private readonly AiSettings $aiSettings) {}

    /**
     * @return list<array{key: string, title: string, detail: string}>
     */
    public function missing(): array
    {
        $gaps = [];
        $add = function (string $key, string $title, string $detail) use (&$gaps): void {
            $gaps[] = ['key' => $key, 'title' => $title, 'detail' => $detail];
        };

        $mailboxes = Mailbox::query()->where('is_active', true)->get();

        if ($mailboxes->isEmpty()) {
            $add('mailbox', 'No mailbox connected', 'The Email Centre stays hidden until a mailbox is added and switched on.');
        }

        foreach ($mailboxes->where('sync_failures', '>=', self::MAILBOX_FAILURES_REPORTED) as $mailbox) {
            /** @var Mailbox $mailbox */
            $add('mailbox_failing', "{$mailbox->name} cannot be read", "The last {$mailbox->sync_failures} checks failed, so new emails are not coming in."
                .(filled($mailbox->last_sync_error) ? ' Last error: '.Str::limit((string) $mailbox->last_sync_error, 140) : ''));
        }

        if (! $this->aiSettings->enabled()) {
            $add('ai', 'AI assistant is off', 'Email drafts with available rooms, summaries and sorting need it switched on, with an API key and a monthly limit.');
        }

        if (! AccommodationType::query()->active()->exists()) {
            $add('rooms', 'No rooms set up', 'Availability, bookings and email drafts cannot offer any room until room types are added.');
        }

        $missingContacts = collect(['contact.phone' => 'phone', 'contact.email' => 'email'])
            ->filter(fn (string $label, string $key): bool => blank(Setting::get($key)))
            ->values();

        if ($missingContacts->isNotEmpty()) {
            $add('contact', 'Reception contact details missing', 'Emails and the website show "not set" for the '.$missingContacts->implode(' and ').'.');
        }

        $withoutLogin = Employee::query()->where('status', EmployeeStatus::Active)->whereNull('user_id')->orderBy('full_name')->get();

        if ($withoutLogin->isNotEmpty()) {
            $names = $withoutLogin->take(3)->map(fn (Employee $employee): string => $employee->displayName())->implode(', ');
            $add('staff_logins', $withoutLogin->count().' '.Str::plural('staff member', $withoutLogin->count()).' without a login',
                "They cannot use the staff app or staff site: {$names}".($withoutLogin->count() > 3 ? ' and '.($withoutLogin->count() - 3).' more' : '').'.');
        }

        return $gaps;
    }
}
