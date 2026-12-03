<?php

declare(strict_types=1);

namespace App\Listeners\MailCentre;

use App\Events\MailCentre\NewMailSaved;
use App\Services\MailCentre\MailAssistant;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * MAIL-06: after a mailbox check saved new mail, the AI sorts new conversations, only when the Administrator has
 * turned on "sort new emails" (paid calls). Never stops the mail being saved.
 */
final class SortNewMail
{
    public function __construct(private readonly MailAssistant $assistant) {}

    public function handle(NewMailSaved $event): void
    {
        try {
            $this->assistant->sortNewMail($event->mailboxId);
        } catch (Throwable $exception) {
            Log::warning('Email Centre: sorting new mail failed', ['mailbox_id' => $event->mailboxId, 'reason' => $exception->getMessage()]);
        }
    }
}
