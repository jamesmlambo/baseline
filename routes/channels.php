<?php

declare(strict_types=1);

use App\Models\Mailbox;
use App\Models\User;
use App\Services\MailCentre\MailboxAccess;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int|string $id): bool {
    return (string) $user->id === (string) $id;
});

// MAIL-05: new mail in a mailbox, for those who may open it (checked on the server).
Broadcast::channel('mail-centre.mailbox.{mailbox}', function (User $user, Mailbox $mailbox): bool {
    return MailboxAccess::canOpen($user, $mailbox);
});
