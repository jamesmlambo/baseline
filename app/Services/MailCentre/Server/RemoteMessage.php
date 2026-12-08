<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

/**
 * MAIL-01: one message fetched from a server: its UID, the raw RFC 822 text and its flags.
 */
final readonly class RemoteMessage
{
    /** The headers kept when a message is too large to bring in whole. */
    /** Headers are cut here before they are read: a header block is never trusted to be small. */
    private const LARGEST_HEAD_BYTES = 65536;

    private const KEPT_HEADERS = ['from', 'to', 'cc', 'reply-to', 'subject', 'date', 'message-id', 'in-reply-to', 'references'];

    /**
     * @param  list<string>  $flags
     */
    public function __construct(
        public int $uid,
        public string $raw,
        public array $flags = [],
        /** True when this is only a notice standing in for an email that was too large to bring in. */
        public bool $tooLarge = false,
        /** The real size the mail server reported for an email that was too large, when it gave one. */
        public ?int $bytes = null,
    ) {}

    /**
     * OPS-MEM: a message over the size limit is never loaded whole (one large email could fill the server's
     * memory). Staff get a short notice instead, with who sent it, the subject and the date, so nothing goes
     * missing unseen.
     *
     * @param  list<string>  $flags
     */
    public static function tooLarge(int $uid, string $head, ?int $bytes, array $flags = []): self
    {
        $size = $bytes === null ? 'the mail server did not say how large it is' : number_format($bytes / 1048576, 1).' MB';
        $notice = "This email is too large to show in the Email Centre ({$size}).\r\n\r\n"
            ."Open it in the mailbox itself (webmail or the phone's mail app) to read it and its attachments.\r\n";

        return new self($uid, implode("\r\n", [
            ...self::keptHeaders(substr($head, 0, self::LARGEST_HEAD_BYTES)),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=utf-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Lodge-Too-Large: '.($bytes ?? 'unknown'),
            // Keeps two different oversized emails apart when neither carries a Message-ID.
            'X-Lodge-Server-Uid: '.$uid,
            '',
            $notice,
        ]), $flags, tooLarge: true, bytes: $bytes);
    }

    /**
     * A message whose size the server did not give counts as over the limit: it is never fetched whole on trust.
     */
    public static function exceeds(?int $bytes): bool
    {
        $limit = max(0, (int) config('mail_centre.max_message_kb')) * 1024;

        return $limit > 0 && ($bytes === null || $bytes > $limit);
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
