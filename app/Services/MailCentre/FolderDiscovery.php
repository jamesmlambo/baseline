<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Enums\MailFolderRole;
use App\Models\Mailbox;
use App\Models\MailFolder;
use App\Services\MailCentre\Server\MailServer;
use App\Services\MailCentre\Server\RemoteFolder;

/**
 * MAIL-01: finds a mailbox's Inbox, Sent, Drafts, Spam, Trash (and where archived mail goes) on the server by
 * their special-use flags, then by the usual names (cPanel/Dovecot servers such as Afrihost often use
 * INBOX.Sent and so on). A folder the Administrator chose by hand is never changed.
 */
final class FolderDiscovery
{
    /** @var array<string, list<string>> */
    private const USUAL_NAMES = [
        'sent' => ['sent', 'sent items', 'sent messages', 'sent mail', 'inbox.sent', 'inbox/sent', 'inbox.sent items'],
        'drafts' => ['drafts', 'draft', 'inbox.drafts', 'inbox/drafts'],
        'spam' => ['spam', 'junk', 'junk e-mail', 'junk email', 'bulk mail', 'inbox.junk', 'inbox.spam', 'inbox/junk', 'inbox/spam'],
        'trash' => ['trash', 'deleted items', 'deleted messages', 'bin', 'inbox.trash', 'inbox/trash', 'inbox.deleted items'],
        'archive' => ['archive', 'archives', 'inbox.archive', 'inbox/archive'],
    ];

    /**
     * @return array<string, string> role => path of every folder found
     */
    public function discover(Mailbox $mailbox, MailServer $server): array
    {
        $remote = $server->folders();
        $found = [];

        foreach (MailFolderRole::cases() as $role) {
            $current = $mailbox->folders()->where('role', $role)->first();

            if ($current?->chosen_by_hand) {
                $found[$role->value] = $current->path;

                continue;
            }

            $path = $this->find($role, $remote, $mailbox->isGmail());

            if ($path === null) {
                continue;
            }

            $found[$role->value] = $path;

            if ($current === null) {
                $mailbox->folders()->create(['role' => $role, 'path' => $path]);
            } elseif ($current->path !== $path) {
                // A different folder: start reading it from the beginning.
                $current->forceFill(['path' => $path, 'uid_validity' => null, 'last_uid' => 0])->save();
            }
        }

        $mailbox->unsetRelation('folders');

        return $found;
    }

    /**
     * @param  list<RemoteFolder>  $remote
     */
    private function find(MailFolderRole $role, array $remote, bool $gmail): ?string
    {
        if ($role === MailFolderRole::Inbox) {
            return collect($remote)->first(fn (RemoteFolder $folder): bool => strtoupper($folder->path) === 'INBOX')?->path;
        }

        // Gmail has no Archive folder: archiving takes the Inbox label off, which is what moving to All Mail does.
        $flag = $role === MailFolderRole::Archive && $gmail ? '\\All' : $role->specialUseFlag();

        $byFlag = collect($remote)->first(fn (RemoteFolder $folder): bool => $flag !== null && $folder->hasFlag($flag));

        if ($byFlag !== null) {
            return $byFlag->path;
        }

        $names = self::USUAL_NAMES[$role->value] ?? [];

        return collect($remote)->first(fn (RemoteFolder $folder): bool => in_array(strtolower($folder->path), $names, true))?->path;
    }

    /**
     * @return list<MailFolder>
     */
    public static function syncedFolders(Mailbox $mailbox, ?MailFolderRole $only = null): array
    {
        return $mailbox->folders()
            ->whereIn('role', array_map(fn (MailFolderRole $role): string => $role->value, $only !== null ? [$only] : MailFolderRole::synced()))
            ->get()->all();
    }
}
