<?php

declare(strict_types=1);

namespace App\Events\MailCentre;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * MAIL-01: a sync saved new messages in a mailbox. Carries IDs and counts only, never subjects or bodies.
 */
final class NewMailSaved
{
    use Dispatchable;

    public function __construct(public readonly int $mailboxId, public readonly int $newMessages) {}
}
