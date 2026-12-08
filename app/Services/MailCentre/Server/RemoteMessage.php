<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

/**
 * MAIL-01: one message fetched from a server: its UID, the raw RFC 822 text and its flags.
 */
final readonly class RemoteMessage
{
    /** The headers kept when a message is too large to bring in whole. */
    private const KEPT_HEADERS = ['from', 'to', 'cc', 'reply-to', 'subject', 'date', 'message-id', 'in-reply-to', 'references'];

    /**
     * @param  list<string>  $flags
     */
    public function __construct(public int $uid, public string $raw, public array $flags = []) {}

    /**
     * OPS-MEM: a message over the size limit is never loaded whole (one large email could fill the server's
     * memory). Staff get a short notice instead, with who sent it, the subject and the date, so nothing goes
     * missing unseen.
     *
     * @param  list<string>  $flags
     */
    public static function tooLarge(int $uid, string $head, int $bytes, array $flags = []): self
    {
        $megabytes = number_format($bytes / 1048576, 1);
        $notice = "This email is too large to show in the Email Centre ({$megabytes} MB).\r\n\r\n"
            ."Open it in the mailbox itself (webmail or the phone's mail app) to read it and its attachments.\r\n";

        return new self($uid, implode("\r\n", [
            ...self::keptHeaders($head),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=utf-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Lodge-Too-Large: '.$bytes,
            '',
            $notice,
        ]), $flags);
    }

    public static function exceeds(?int $bytes): bool
    {
        $limit = max(0, (int) config('mail_centre.max_message_kb')) * 1024;

        return $limit > 0 && $bytes !== null && $bytes > $limit;
    }

    public function isSeen(): bool
    {
        return in_array('\seen', array_map('strtolower', $this->flags), true);
    }

    public function isFlagged(): bool
    {
        return in_array('\flagged', array_map('strtolower', $this->flags), true);
    }

    /**
     * @return list<string> the kept header fields, each with its folded continuation lines
     */
    private static function keptHeaders(string $head): array
    {
        $kept = [];
        $keeping = false;

        foreach (preg_split('/\r\n|\n|\r/', $head) ?: [] as $line) {
            if ($line === '') {
                break;
            }

            if ($line[0] === ' ' || $line[0] === "\t") {
                if ($keeping) {
                    $kept[] = $line;
                }

                continue;
            }

            $keeping = in_array(strtolower(trim((string) strstr($line, ':', true))), self::KEPT_HEADERS, true);

            if ($keeping) {
                $kept[] = $line;
            }
        }

        return $kept;
    }
}
