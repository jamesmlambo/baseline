<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Enums\MailFolderRole;
use App\Models\Guest;
use App\Models\Mailbox;
use App\Models\MailConversation;
use App\Models\MailFolder;
use App\Models\MailMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * MAIL-01: saves one message from the server. A message already saved (same Message-ID in the mailbox) is not
 * saved again; only its place is updated when it was moved to Trash or Spam on the server, or its UID changed.
 * Messages join a conversation through In-Reply-To and References (also when a reply arrives before the message
 * it answers). A conversation is linked to a guest only when exactly one guest has the other person's address.
 */
final class MessageStore
{
    public function __construct(private readonly EmailParser $parser) {}

    /**
     * @param  list<string>  $flags
     */
    public function save(Mailbox $mailbox, ?MailFolder $folder, MailFolderRole $location, ?int $uid, string $raw, array $flags = []): ?MailMessage
    {
        $email = $this->parser->parse($raw);

        $existing = MailMessage::query()->where('mailbox_id', $mailbox->id)->where('message_id', $email->messageId)->first();

        if ($existing !== null) {
            $this->updatePlace($existing, $folder, $location, $uid);

            return null;
        }

        $outgoing = $location === MailFolderRole::Sent || $location === MailFolderRole::Drafts
            || strtolower((string) ($email->from['email'] ?? '')) === strtolower($mailbox->address);
        $seen = in_array('\\seen', array_map('strtolower', $flags), true);

        try {
            return DB::transaction(function () use ($mailbox, $folder, $location, $uid, $raw, $email, $outgoing, $seen, $flags): MailMessage {
                $conversation = $this->conversationFor($mailbox, $email);

                $message = MailMessage::query()->create([
                    'mailbox_id' => $mailbox->id,
                    'mail_conversation_id' => $conversation->id,
                    'mail_folder_id' => $folder?->id,
                    'location' => $location,
                    'uid' => $uid,
                    'message_id' => $email->messageId,
                    'in_reply_to' => $email->inReplyTo,
                    'references' => $email->references === [] ? null : implode(' ', $email->references),
                    'from_address' => $email->from['email'] ?? null,
                    'from_name' => $email->from['name'] ?? null,
                    'from_hash' => MailMessage::addressHash($email->from['email'] ?? null),
                    'to_addresses' => $email->to,
                    'cc_addresses' => $email->cc,
                    'bcc_addresses' => $email->bcc,
                    'reply_to' => $email->replyTo,
                    'subject' => $email->subject !== null ? mb_substr($email->subject, 0, 998) : null,
                    'snippet' => $email->snippet(),
                    'text_body' => $email->text,
                    'html_body' => $email->html,
                    'has_remote_images' => EmailHtml::hasRemoteImages($email->html),
                    'is_outgoing' => $outgoing,
                    'is_read' => $outgoing || $seen,
                    'is_starred' => in_array('\\flagged', array_map('strtolower', $flags), true),
                    'size' => strlen($raw),
                    'eml_path' => $this->storeOriginal($mailbox, $raw),
                    'sent_at' => $email->date ?? CarbonImmutable::now(),
                ]);

                foreach ($email->attachments as $attachment) {
                    $message->attachments()->create([
                        'part_index' => $attachment['index'],
                        'filename' => $attachment['filename'],
                        'mime_type' => mb_substr($attachment['mime_type'], 0, 190),
                        'size' => $attachment['size'],
                        'content_id' => $attachment['content_id'] !== null ? mb_substr($attachment['content_id'], 0, 250) : null,
                        'is_inline' => $attachment['inline'] && $attachment['content_id'] !== null,
                    ]);
                }

                $this->touchConversation($conversation, $message, $email, $outgoing);

                return $message;
            });
        } catch (UniqueConstraintViolationException) {
            // Saved a moment ago by another run (e.g. instant delivery and the scheduled sync together).
            return null;
        }
    }

    /**
     * The decrypted original message.
     */
    public function original(MailMessage $message): ?string
    {
        if ($message->eml_path === null || ! Storage::disk((string) config('mail_centre.disk'))->exists($message->eml_path)) {
            return null;
        }

        return Crypt::decryptString((string) Storage::disk((string) config('mail_centre.disk'))->get($message->eml_path));
    }

    private function conversationFor(Mailbox $mailbox, ParsedEmail $email): MailConversation
    {
        $parents = $email->parentIds();

        if ($parents !== []) {
            $parent = MailMessage::query()->where('mailbox_id', $mailbox->id)->whereIn('message_id', $parents)
                ->with('conversation')->orderByDesc('sent_at')->first();

            if ($parent !== null) {
                return $parent->conversation;
            }
        }

        // A reply that arrived before this message (out of order) already started the conversation.
        $child = MailMessage::query()->where('mailbox_id', $mailbox->id)
            ->where(fn ($query) => $query->where('in_reply_to', $email->messageId)->orWhere('references', 'like', '%'.$email->messageId.'%'))
            ->with('conversation')->first();

        if ($child !== null) {
            return $child->conversation;
        }

        return MailConversation::query()->create([
            'mailbox_id' => $mailbox->id,
            'subject' => $email->subject !== null ? mb_substr($email->subject, 0, 998) : null,
            'last_message_at' => $email->date ?? CarbonImmutable::now(),
        ]);
    }

    private function touchConversation(MailConversation $conversation, MailMessage $message, ParsedEmail $email, bool $outgoing): void
    {
        if ($conversation->last_message_at === null || $message->sent_at?->greaterThan($conversation->last_message_at)) {
            $conversation->last_message_at = $message->sent_at;
        }

        $conversation->subject ??= $message->subject;

        if (! $outgoing && $conversation->status !== null) {
            // MAIL-04: the guest wrote again, so it needs an answer.
            $conversation->status = null;
            $conversation->status_changed_at = now();
        }

        if ($conversation->guest_id === null) {
            $other = $outgoing ? ($email->to[0]['email'] ?? null) : ($email->replyTo[0]['email'] ?? $email->from['email'] ?? null);
            $conversation->guest_id = $this->onlyGuestWith($other);
        }

        $conversation->save();
    }

    /**
     * The guest whose email address this is, only when exactly one guest has it.
     */
    private function onlyGuestWith(?string $address): ?int
    {
        $hash = Guest::lookupHash('email', $address);

        if ($hash === null) {
            return null;
        }

        $ids = Guest::query()->where('email_hash', $hash)->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    private function updatePlace(MailMessage $message, ?MailFolder $folder, MailFolderRole $location, ?int $uid): void
    {
        if ($folder !== null && $message->mail_folder_id === $folder->id && $uid !== null && $message->uid !== $uid) {
            // Same folder, new UIDVALIDITY: keep the message, update its number.
            $message->forceFill(['uid' => $uid])->save();

            return;
        }

        if (in_array($location, [MailFolderRole::Trash, MailFolderRole::Spam], true) && $message->location !== $location) {
            // Moved to Trash or Spam in another mail program.
            $message->forceFill(['mail_folder_id' => $folder?->id, 'location' => $location, 'uid' => $uid])->save();
        }
    }

    private function storeOriginal(Mailbox $mailbox, string $raw): string
    {
        $path = 'mail-centre/'.$mailbox->id.'/'.now()->format('Y/m').'/'.Str::uuid()->toString().'.eml';
        Storage::disk((string) config('mail_centre.disk'))->put($path, Crypt::encryptString($raw));

        return $path;
    }
}
