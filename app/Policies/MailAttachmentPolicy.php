<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MailAttachment;
use App\Models\User;
use App\Services\MailCentre\MailboxAccess;

/**
 * MAIL-01: an attachment is opened only by someone who may open its mailbox.
 */
class MailAttachmentPolicy
{
    public function view(User $user, MailAttachment $attachment): bool
    {
        return MailboxAccess::canOpen($user, $attachment->message->mailbox);
    }
}
