<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

use App\Models\Mailbox;

/**
 * MAIL-01: picks the server driver for a mailbox. Automated tests set mail_centre.fake_servers, so even a
 * mailbox saved with the IMAP driver never connects to a real server from a test.
 */
class MailServerFactory
{
    public function for(Mailbox $mailbox): MailServer
    {
        if ($mailbox->driver === Mailbox::DRIVER_FAKE || config('mail_centre.fake_servers') === true) {
            return FakeMailServer::for($mailbox);
        }

        return new ImapMailServer($mailbox);
    }
}
