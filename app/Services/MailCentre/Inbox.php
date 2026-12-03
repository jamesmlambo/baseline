<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Enums\MailFolderRole;
use App\Models\Mailbox;
use App\Models\MailConversation;
use App\Models\MailMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * MAIL-01: what the Email Centre lists. A folder shows the conversations with a message in it (Starred: with a
 * starred message), newest first. Search: sender address (exact, because addresses are encrypted), subject,
 * date range, unread, guest name and booking reference.
 */
final class Inbox
{
    public const STARRED = 'starred';

    /**
     * @return list<string>
     */
    public static function folders(): array
    {
        return [...array_map(fn (MailFolderRole $role): string => $role->value, [MailFolderRole::Inbox, MailFolderRole::Sent, MailFolderRole::Drafts, MailFolderRole::Spam, MailFolderRole::Trash, MailFolderRole::Archive]), self::STARRED];
    }

    public static function folderLabel(string $folder): string
    {
        return $folder === self::STARRED ? 'Starred' : (MailFolderRole::tryFrom($folder)?->label() ?? 'Inbox');
    }

    /**
     * @param  array{sender?: ?string, subject?: ?string, from?: ?string, until?: ?string, unread?: bool, guest?: ?string, reference?: ?string, assigned?: ?string, status?: ?string}  $filters
     * @return Builder<MailConversation>
     */
    public function conversations(Mailbox $mailbox, string $folder, array $filters = [], ?User $viewer = null): Builder
    {
        $inFolder = fn (Builder $messages) => $folder === self::STARRED
            ? $messages->where('is_starred', true)
            : $messages->where('location', MailFolderRole::tryFrom($folder) ?? MailFolderRole::Inbox);

        $query = MailConversation::query()
            ->where('mailbox_id', $mailbox->id)
            ->whereHas('messages', $inFolder)
            ->withCount(['messages as unread_count' => fn (Builder $messages) => $messages->where('is_read', false)])
            ->with(['latestMessage', 'guest:id,first_name,last_name', 'booking:id,reference', 'assignee:id,name'])
            ->orderByDesc('last_message_at')->orderByDesc('id');

        $sender = MailMessage::addressHash($filters['sender'] ?? null);

        if ($sender !== null) {
            $query->whereHas('messages', fn (Builder $messages) => $messages->where('from_hash', $sender));
        }

        if (filled($filters['subject'] ?? null)) {
            $like = '%'.$this->escapeLike((string) $filters['subject']).'%';
            $query->where(fn (Builder $where) => $where->where('subject', 'ilike', $like)
                ->orWhereHas('messages', fn (Builder $messages) => $messages->where('subject', 'ilike', $like)));
        }

        if (($from = $this->date($filters['from'] ?? null)) !== null) {
            $query->where('last_message_at', '>=', $from->startOfDay()->utc());
        }

        if (($until = $this->date($filters['until'] ?? null)) !== null) {
            $query->whereHas('messages', fn (Builder $messages) => $messages->where('sent_at', '<=', $until->endOfDay()->utc()));
        }

        if (($filters['unread'] ?? false) === true) {
            $query->whereHas('messages', fn (Builder $messages) => $messages->where('is_read', false));
        }

        if (filled($filters['guest'] ?? null)) {
            $words = preg_split('/\s+/', trim((string) $filters['guest'])) ?: [];
            $query->whereHas('guest', function (Builder $guests) use ($words): void {
                foreach ($words as $word) {
                    $like = '%'.$this->escapeLike($word).'%';
                    $guests->where(fn (Builder $where) => $where->where('first_name', 'ilike', $like)->orWhere('last_name', 'ilike', $like)->orWhere('company_name', 'ilike', $like));
                }
            });
        }

        if (filled($filters['reference'] ?? null)) {
            $like = '%'.$this->escapeLike(trim((string) $filters['reference'])).'%';
            $query->where(fn (Builder $where) => $where->whereHas('booking', fn (Builder $bookings) => $bookings->where('reference', 'ilike', $like))
                ->orWhere('subject', 'ilike', $like));
        }

        // MAIL-04: who handles it and where it stands.
        match ($filters['assigned'] ?? '') {
            'me' => $query->where('assigned_to', $viewer?->id ?? 0),
            'nobody' => $query->whereNull('assigned_to'),
            default => null,
        };

        match ($filters['status'] ?? '') {
            'open' => $query->whereNull('status'),
            'waiting', 'done' => $query->where('status', $filters['status']),
            default => null,
        };

        return $query;
    }

    /**
     * Conversations with unread mail per folder, for the folder list.
     *
     * @return array<string, int>
     */
    public function unreadCounts(Mailbox $mailbox): array
    {
        return MailMessage::query()->where('mailbox_id', $mailbox->id)->where('is_read', false)
            ->selectRaw('location, count(distinct mail_conversation_id) as total')->groupBy('location')
            ->pluck('total', 'location')->map(fn (mixed $total): int => (int) $total)->all();
    }

    /**
     * Conversations with unread mail in the Inbox of every mailbox the user may open (the menu badge).
     */
    public function unreadInboxTotal(User $user): int
    {
        return MailMessage::query()
            ->whereIn('mailbox_id', MailboxAccess::mailboxesFor($user)->select('id'))
            ->where('location', MailFolderRole::Inbox)->where('is_read', false)
            ->distinct()->count('mail_conversation_id');
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'Africa/Johannesburg');
        } catch (Throwable) {
            return null;
        }
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
