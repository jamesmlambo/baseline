<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Enums\ComposeMode;
use App\Enums\MessageChannel;
use App\Models\Mailbox;
use App\Models\MailConversation;
use App\Models\MailDraft;
use App\Models\MailMessage;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\Messaging\TemplateRenderer;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * MAIL-02: what the write window starts with (new, reply, reply all, forward or a saved draft), email templates
 * filled in for the conversation, and saving drafts.
 */
final class Composer
{
    public function __construct(private readonly TemplateRenderer $renderer) {}

    /**
     * @return array{mode: string, to: list<string>, cc: list<string>, bcc: list<string>, subject: string, body: string, attachments: list<string>, attachment_names: array<string, string>, forwarded: list<int>}
     */
    public function start(Mailbox $mailbox, ComposeMode $mode, ?MailMessage $original = null, ?MailDraft $draft = null): array
    {
        if ($draft !== null) {
            $files = collect($draft->attachments ?? []);

            return [
                'mode' => $draft->mode->value,
                'to' => $draft->to_addresses ?? [],
                'cc' => $draft->cc_addresses ?? [],
                'bcc' => $draft->bcc_addresses ?? [],
                'subject' => (string) $draft->subject,
                'body' => (string) $draft->body,
                'attachments' => $files->pluck('path')->all(),
                'attachment_names' => $files->pluck('name', 'path')->all(),
                'forwarded' => $draft->forwarded_attachment_ids ?? [],
            ];
        }

        $empty = ['mode' => $mode->value, 'to' => [], 'cc' => [], 'bcc' => [], 'subject' => '', 'body' => '<p></p>'.EmailText::signature($mailbox), 'attachments' => [], 'attachment_names' => [], 'forwarded' => []];

        if ($original === null || $mode === ComposeMode::New) {
            return $empty;
        }

        $subject = (string) ($original->subject ?? '');
        $own = strtolower($mailbox->address);
        $replyTarget = $original->is_outgoing
            ? collect($original->to_addresses ?? [])->pluck('email')->all()
            : [($original->reply_to[0]['email'] ?? null) ?: (string) $original->from_address];

        return match ($mode) {
            ComposeMode::Reply => [...$empty, 'to' => $this->without($replyTarget, $own), 'subject' => $this->prefixed('Re:', $subject), 'body' => EmailText::quoted($mailbox, $original, false)],
            ComposeMode::ReplyAll => [
                ...$empty,
                'to' => $this->without($replyTarget, $own),
                'cc' => $this->without([...collect($original->to_addresses ?? [])->pluck('email')->all(), ...collect($original->cc_addresses ?? [])->pluck('email')->all()], $own, ...$replyTarget),
                'subject' => $this->prefixed('Re:', $subject),
                'body' => EmailText::quoted($mailbox, $original, false),
            ],
            ComposeMode::Forward => [
                ...$empty,
                'subject' => $this->prefixed('Fwd:', $subject),
                'body' => EmailText::quoted($mailbox, $original, true),
                'forwarded' => $original->attachments->where('is_inline', false)->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all(),
            ],
            default => $empty,
        };
    }

    /**
     * @return array<int, string> template id => name
     */
    public function templates(): array
    {
        return MessageTemplate::query()->where('channel', MessageChannel::Email)->where('is_active', true)
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * The template's text as editor HTML, filled in for this conversation.
     *
     * @throws InvalidArgumentException when the conversation lacks a value the template needs (e.g. no guest)
     */
    public function renderTemplate(int $templateId, ?MailConversation $conversation, User $staff): string
    {
        $template = MessageTemplate::query()->where('channel', MessageChannel::Email)->findOrFail($templateId);
        $guest = $conversation?->guest;

        $text = $this->renderer->render($template, [
            'guest_first_name' => $guest?->first_name,
            'guest_name' => $guest?->fullName(),
            'staff_name' => $staff->name,
            'booking_reference' => $conversation?->booking?->reference,
        ]);

        return collect(preg_split("/\n{2,}/", trim($text)) ?: [])
            ->map(fn (string $paragraph): string => '<p>'.nl2br(e($paragraph), false).'</p>')->implode('');
    }

    /**
     * @param  array<string, mixed>  $data  the write window's state
     */
    public function saveDraft(Mailbox $mailbox, User $user, array $data, ?MailConversation $conversation, ?MailMessage $original, ?MailDraft $draft): MailDraft
    {
        $draft ??= new MailDraft(['mailbox_id' => $mailbox->id, 'user_id' => $user->id]);

        $draft->fill([
            'mail_conversation_id' => $conversation?->id,
            'reply_to_message_id' => $original?->id,
            'mode' => ComposeMode::tryFrom((string) ($data['mode'] ?? 'new')) ?? ComposeMode::New,
            'to_addresses' => array_values((array) ($data['to'] ?? [])),
            'cc_addresses' => array_values((array) ($data['cc'] ?? [])),
            'bcc_addresses' => array_values((array) ($data['bcc'] ?? [])),
            'subject' => Str::limit((string) ($data['subject'] ?? ''), 900, ''),
            'body' => EmailText::cleanComposed((string) ($data['body'] ?? '')),
            'attachments' => self::uploads($data),
            'forwarded_attachment_ids' => array_values(array_map('intval', (array) ($data['forwarded'] ?? []))),
        ])->save();

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{path: string, name: string}>
     */
    public static function uploads(array $data): array
    {
        $names = (array) ($data['attachment_names'] ?? []);

        return collect((array) ($data['attachments'] ?? []))->filter()->map(fn (string $path): array => [
            'path' => $path,
            'name' => (string) ($names[$path] ?? basename($path)),
        ])->values()->all();
    }

    private function prefixed(string $prefix, string $subject): string
    {
        return preg_match('/^\s*'.preg_quote($prefix, '/').'/i', $subject) === 1 ? $subject : trim($prefix.' '.$subject);
    }

    /**
     * @param  list<?string>  $addresses
     * @return list<string>
     */
    private function without(array $addresses, string ...$exclude): array
    {
        $exclude = array_map('strtolower', $exclude);

        return collect($addresses)->filter()->map(fn (string $address): string => strtolower(trim($address)))
            ->reject(fn (string $address): bool => in_array($address, $exclude, true))->unique()->values()->all();
    }
}
