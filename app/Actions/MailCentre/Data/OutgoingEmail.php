<?php

declare(strict_types=1);

namespace App\Actions\MailCentre\Data;

use App\Enums\ComposeMode;
use App\Models\Mailbox;
use App\Models\MailConversation;
use App\Models\MailDraft;
use App\Models\MailMessage;
use App\Models\User;

/**
 * MAIL-02: an email written in the Email Centre, ready to send.
 */
final readonly class OutgoingEmail
{
    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     * @param  list<array{path: string, name: string}>  $uploads  files on the Email Centre disk
     * @param  list<int>  $forwardedAttachmentIds  attachments of the message being forwarded
     * @param  list<string>  $documents  invoices and quotations to attach as PDF, e.g. "invoice:12" (MAIL-03)
     */
    public function __construct(
        public Mailbox $mailbox,
        public User $sender,
        public ComposeMode $mode,
        public array $to,
        public array $cc,
        public array $bcc,
        public string $subject,
        public string $html,
        public array $uploads = [],
        public array $forwardedAttachmentIds = [],
        public ?MailMessage $replyTo = null,
        public ?MailConversation $conversation = null,
        public ?MailDraft $draft = null,
        public array $documents = [],
    ) {}
}
