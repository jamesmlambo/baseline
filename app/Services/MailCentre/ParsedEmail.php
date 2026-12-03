<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use Carbon\CarbonImmutable;

/**
 * MAIL-01: the parts of an email the Email Centre keeps. Message-IDs are stored with their angle brackets.
 */
final readonly class ParsedEmail
{
    /**
     * @param  list<string>  $references
     * @param  array{email: string, name: ?string}|null  $from
     * @param  list<array{email: string, name: ?string}>  $to
     * @param  list<array{email: string, name: ?string}>  $cc
     * @param  list<array{email: string, name: ?string}>  $bcc
     * @param  list<array{email: string, name: ?string}>  $replyTo
     * @param  list<array{index: int, filename: string, mime_type: string, size: int, content_id: ?string, inline: bool}>  $attachments
     */
    public function __construct(
        public string $messageId,
        public ?string $inReplyTo,
        public array $references,
        public ?array $from,
        public array $to,
        public array $cc,
        public array $bcc,
        public array $replyTo,
        public ?string $subject,
        public ?CarbonImmutable $date,
        public ?string $text,
        public ?string $html,
        public array $attachments,
    ) {}

    /**
     * The Message-IDs this email answers, nearest first.
     *
     * @return list<string>
     */
    public function parentIds(): array
    {
        return array_values(array_unique(array_filter([$this->inReplyTo, ...array_reverse($this->references)])));
    }

    /**
     * A one-line preview of the text.
     */
    public function snippet(): string
    {
        $text = $this->text ?? strip_tags((string) $this->html);
        $text = preg_replace('/^>.*$/m', '', $text) ?? $text;

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, 160);
    }
}
