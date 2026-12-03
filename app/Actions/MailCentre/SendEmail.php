<?php

declare(strict_types=1);

namespace App\Actions\MailCentre;

use App\Actions\MailCentre\Data\OutgoingEmail;
use App\Enums\ComposeMode;
use App\Enums\MailFolderRole;
use App\Models\Invoice;
use App\Models\MailAttachment;
use App\Models\MailMessage;
use App\Models\Quotation;
use App\Models\SentEmail;
use App\Services\Finance\DocumentPdf;
use App\Services\MailCentre\EmailParser;
use App\Services\MailCentre\EmailText;
use App\Services\MailCentre\MessageStore;
use App\Services\MailCentre\Server\MailServerFactory;
use App\Services\MailCentre\Server\MailTransports;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * MAIL-02: sends an email from a shared mailbox through its own SMTP server, then keeps it in the conversation
 * straight away (Sent), logs it in Emails (SentEmail) and the activity log, and removes the draft. Gmail keeps
 * its own copy in Sent; other servers get a copy saved with IMAP APPEND when "save a copy" is on.
 * While testing, only addresses on the allow-list (MAIL_CENTRE_ALLOWED_RECIPIENTS) can receive mail.
 */
final class SendEmail
{
    public function __construct(
        private readonly MailTransports $transports,
        private readonly MailServerFactory $servers,
        private readonly MessageStore $store,
        private readonly EmailParser $parser,
        private readonly DocumentPdf $pdfs,
    ) {}

    public function handle(OutgoingEmail $outgoing): MailMessage
    {
        $mailbox = $outgoing->mailbox;

        if (! $outgoing->sender->can('open', $mailbox)) {
            throw new AuthorizationException('You may not send from this mailbox.');
        }

        if (! $mailbox->is_active) {
            throw new EmailNotSent('This mailbox is switched off. An administrator can switch it on in Mailbox settings.');
        }

        $to = $this->addresses($outgoing->to);
        $cc = $this->addresses($outgoing->cc);
        $bcc = $this->addresses($outgoing->bcc);
        $this->checkRecipients($to, $cc, $bcc);

        $subject = trim($outgoing->subject) !== '' ? mb_substr(trim($outgoing->subject), 0, 900) : '(no subject)';
        $html = EmailText::cleanComposed($outgoing->html);

        $email = (new Email)
            ->from(new Address($mailbox->address, (string) $mailbox->name))
            ->to(...$to)->cc(...$cc)->bcc(...$bcc)
            ->subject($subject)
            ->html(EmailText::page($html))
            ->text(EmailText::toPlain($html));

        $messageId = Str::uuid()->toString().'@'.(Str::after($mailbox->address, '@') ?: 'lodge.local');
        $email->getHeaders()->addIdHeader('Message-ID', $messageId);

        if ($outgoing->replyTo !== null && $outgoing->mode !== ComposeMode::New) {
            $this->thread($email, $outgoing->replyTo, $outgoing->mode);
        }

        $this->attach($email, $outgoing);

        try {
            $sent = $this->transports->for($mailbox)->send($email);
        } catch (Throwable $exception) {
            $reason = str_replace((string) $mailbox->password, '********', $exception->getMessage());
            Log::warning('Email Centre: an email could not be sent', ['mailbox_id' => $mailbox->id, 'reason' => $reason]);

            throw new EmailNotSent('The email was not sent: '.mb_substr(trim($reason), 0, 300), previous: $exception);
        }

        $raw = $sent?->toString() ?? $email->toString();
        $message = $this->keep($outgoing, $raw, '<'.$messageId.'>', $bcc);

        $this->log($outgoing, $message, $subject, $to, $cc, $html);
        $this->cleanUp($outgoing);

        return $message;
    }

    /**
     * @param  list<string>  $typed
     * @return list<string>
     */
    private function addresses(array $typed): array
    {
        $clean = [];

        foreach ($typed as $address) {
            $address = strtolower(trim((string) $address));

            if ($address === '') {
                continue;
            }

            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                throw new EmailNotSent("“{$address}” is not a valid email address.");
            }

            $clean[] = $address;
        }

        return array_values(array_unique($clean));
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     */
    private function checkRecipients(array $to, array $cc, array $bcc): void
    {
        if ($to === []) {
            throw new EmailNotSent('Add at least one address in To.');
        }

        $all = [...$to, ...$cc, ...$bcc];

        if (count($all) > (int) config('mail_centre.max_recipients', 50)) {
            throw new EmailNotSent('Too many recipients. Send to at most '.config('mail_centre.max_recipients', 50).' addresses at once.');
        }

        $allowed = (array) config('mail_centre.allowed_recipients', []);

        if ($allowed !== []) {
            $refused = array_values(array_diff($all, $allowed));

            if ($refused !== []) {
                throw new EmailNotSent('While testing, email can only go to '.implode(', ', $allowed).'. Not sent to: '.implode(', ', $refused).'.');
            }
        }
    }

    private function thread(Email $email, MailMessage $parent, ComposeMode $mode): void
    {
        if ($mode === ComposeMode::Forward) {
            return;
        }

        $parentId = trim((string) $parent->message_id, '<>');
        $references = [...array_map(fn (string $id): string => trim($id, '<>'), $parent->referenceIds()), $parentId];

        $email->getHeaders()->addIdHeader('In-Reply-To', $parentId);
        $email->getHeaders()->addIdHeader('References', array_values(array_unique(array_slice($references, -20))));
    }

    private function attach(Email $email, OutgoingEmail $outgoing): void
    {
        $disk = Storage::disk((string) config('mail_centre.disk'));
        $maxEach = (int) config('mail_centre.max_attachment_kb') * 1024;
        $maxTotal = (int) config('mail_centre.max_attachments_total_kb') * 1024;
        $total = 0;

        $add = function (string $content, string $name, ?string $mime) use ($email, $maxEach, $maxTotal, &$total): void {
            $size = strlen($content);
            $total += $size;

            if ($size > $maxEach) {
                throw new EmailNotSent("“{$name}” is too large to send (most ".intdiv($maxEach, 1024 * 1024).' MB a file).');
            }

            if ($total > $maxTotal) {
                throw new EmailNotSent('The attachments are too large together (most '.intdiv($maxTotal, 1024 * 1024).' MB).');
            }

            $email->attach($content, $name, $mime);
        };

        foreach ($outgoing->uploads as $upload) {
            if (! $disk->exists($upload['path'])) {
                throw new EmailNotSent("The file “{$upload['name']}” is no longer there. Attach it again.");
            }

            $add((string) $disk->get($upload['path']), $upload['name'], $disk->mimeType($upload['path']) ?: null);
        }

        foreach ($outgoing->documents as $document) {
            $record = $this->document($document);

            if ($record === null || ! $outgoing->sender->can('view', $record)) {
                throw new EmailNotSent('A document to attach could not be found.');
            }

            $add($this->pdfs->render($record), $this->pdfs->filename($record), 'application/pdf');
        }

        if ($outgoing->forwardedAttachmentIds === [] || $outgoing->replyTo === null) {
            return;
        }

        $original = $this->store->original($outgoing->replyTo);
        $attachments = MailAttachment::query()->where('mail_message_id', $outgoing->replyTo->id)->whereIn('id', $outgoing->forwardedAttachmentIds)->get();

        foreach ($attachments as $attachment) {
            $part = $original !== null ? $this->parser->attachment($original, $attachment->part_index) : null;

            if ($part === null) {
                throw new EmailNotSent('An attachment of the original email could not be read, so the email was not sent.');
            }

            $add($part['content'], (string) $attachment->filename, $attachment->mime_type);
        }
    }

    /**
     * MAIL-03: "invoice:12" or "quotation:7".
     */
    private function document(string $key): Invoice|Quotation|null
    {
        [$type, $id] = array_pad(explode(':', $key, 2), 2, null);

        return match ($type) {
            'invoice' => Invoice::query()->find((int) $id),
            'quotation' => Quotation::query()->find((int) $id),
            default => null,
        };
    }

    /**
     * @param  list<string>  $bcc
     */
    private function keep(OutgoingEmail $outgoing, string $raw, string $messageId, array $bcc): MailMessage
    {
        $mailbox = $outgoing->mailbox;
        $sentFolder = $mailbox->folders()->where('role', MailFolderRole::Sent)->first();

        $message = $this->store->save($mailbox, $sentFolder, MailFolderRole::Sent, null, $raw, ['\\Seen'])
            ?? MailMessage::query()->where('mailbox_id', $mailbox->id)->where('message_id', $messageId)->firstOrFail();

        $message->forceFill(['sent_by' => $outgoing->sender->id, 'bcc_addresses' => $bcc === [] ? null : array_map(fn (string $address): array => ['email' => $address, 'name' => null], $bcc)])->save();

        if ($mailbox->save_sent_copy && ! $mailbox->isGmail() && $sentFolder !== null) {
            try {
                $server = $this->servers->for($mailbox);
                $server->connect();
                $uid = $server->append($sentFolder->path, $raw, ['\\Seen']);
                $server->disconnect();

                if ($uid !== null) {
                    $message->forceFill(['uid' => $uid])->save();
                }
            } catch (Throwable $exception) {
                // The email went out; only the server copy is missing.
                Log::warning('Email Centre: sent email not copied to the Sent folder', ['mailbox_id' => $mailbox->id, 'reason' => $exception->getMessage()]);
            }
        }

        return $message;
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     */
    private function log(OutgoingEmail $outgoing, MailMessage $message, string $subject, array $to, array $cc, string $html): void
    {
        SentEmail::query()->create([
            'kind' => 'email_centre',
            'mailable' => null,
            'subject' => $subject,
            'recipients' => implode(', ', $to),
            'cc' => $cc === [] ? null : implode(', ', $cc),
            'html_body' => $html,
            'text_body' => EmailText::toPlain($html),
            'attachments' => $message->attachments()->pluck('filename')->map(fn (mixed $name): string => (string) $name)->all() ?: null,
            'related_type' => $message->conversation->getMorphClass(),
            'related_id' => $message->mail_conversation_id,
            'sent_by' => $outgoing->sender->id,
            'sent_at' => now(),
        ]);

        activity('email_centre')->performedOn($message->conversation)->causedBy($outgoing->sender)
            ->withProperties(['mode' => $outgoing->mode->value, 'mailbox_id' => $outgoing->mailbox->id])
            ->event('email_sent')->log('Email sent');
    }

    private function cleanUp(OutgoingEmail $outgoing): void
    {
        $disk = Storage::disk((string) config('mail_centre.disk'));

        foreach ($outgoing->uploads as $upload) {
            $disk->delete($upload['path']);
        }

        $outgoing->draft?->delete();
    }
}
