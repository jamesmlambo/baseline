<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * MAIL-01: where a message sits. Inbox, Sent, Drafts, Spam and Trash are real server folders, found by their
 * special-use flags (or chosen by hand). Archive is a message taken out of the Inbox: on Gmail that only
 * removes the Inbox label, so the app keeps it under Archive without a server folder.
 */
enum MailFolderRole: string
{
    case Inbox = 'inbox';
    case Sent = 'sent';
    case Drafts = 'drafts';
    case Spam = 'spam';
    case Trash = 'trash';
    case Archive = 'archive';

    public function label(): string
    {
        return match ($this) {
            self::Inbox => 'Inbox',
            self::Sent => 'Sent',
            self::Drafts => 'Drafts',
            self::Spam => 'Spam',
            self::Trash => 'Trash',
            self::Archive => 'Archive',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Inbox => 'heroicon-o-inbox',
            self::Sent => 'heroicon-o-paper-airplane',
            self::Drafts => 'heroicon-o-pencil-square',
            self::Spam => 'heroicon-o-shield-exclamation',
            self::Trash => 'heroicon-o-trash',
            self::Archive => 'heroicon-o-archive-box',
        };
    }

    /**
     * The IMAP special-use flag (RFC 6154) that marks this folder on the server.
     */
    public function specialUseFlag(): ?string
    {
        return match ($this) {
            self::Inbox => null,
            self::Sent => '\Sent',
            self::Drafts => '\Drafts',
            self::Spam => '\Junk',
            self::Trash => '\Trash',
            self::Archive => '\Archive',
        };
    }

    /**
     * Folders the sync reads from the server.
     *
     * @return list<self>
     */
    public static function synced(): array
    {
        return [self::Inbox, self::Sent, self::Drafts, self::Spam, self::Trash];
    }
}
