<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use Carbon\CarbonImmutable;
use Psr\Http\Message\StreamInterface;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\HeaderConsts;
use ZBateson\MailMimeParser\Header\IdHeader;
use ZBateson\MailMimeParser\Header\Part\AddressPart;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;
use ZBateson\MailMimeParser\Message\IMessagePart;

/**
 * MAIL-01: reads a raw email (RFC 822 / .eml) with zbateson/mail-mime-parser. A message without a Message-ID
 * gets a stable one made from its contents, so the same message is never saved twice.
 */
final class EmailParser
{
    public function parse(string $raw): ParsedEmail
    {
        $message = (new MailMimeParser)->parse($raw, false);

        $messageId = $this->id($message->getHeader(HeaderConsts::MESSAGE_ID))
            ?? '<'.hash('sha256', $raw).'@no-message-id.lodge>';

        $date = $message->getHeader(HeaderConsts::DATE)?->getDateTime();

        return new ParsedEmail(
            messageId: $messageId,
            inReplyTo: $this->id($message->getHeader(HeaderConsts::IN_REPLY_TO)),
            references: $this->ids($message->getHeader(HeaderConsts::REFERENCES)),
            from: $this->addresses($message, HeaderConsts::FROM)[0] ?? null,
            to: $this->addresses($message, HeaderConsts::TO),
            cc: $this->addresses($message, HeaderConsts::CC),
            bcc: $this->addresses($message, HeaderConsts::BCC),
            replyTo: $this->addresses($message, HeaderConsts::REPLY_TO),
            subject: $this->clean($message->getSubject()),
            date: $date !== null ? CarbonImmutable::instance($date) : null,
            text: $message->getTextContent(),
            html: $message->getHtmlContent(),
            attachments: $this->attachments($message),
        );
    }

    /**
     * The decoded bytes of one attachment, taken from the stored original.
     *
     * @return array{content: string, filename: string, mime_type: string}|null
     */
    public function attachment(string $raw, int $index): ?array
    {
        $part = (new MailMimeParser)->parse($raw, false)->getAttachmentPart($index);

        if ($part === null) {
            return null;
        }

        return [
            'content' => (string) $part->getBinaryContentStream()?->getContents(),
            'filename' => $this->filename($part, $index),
            'mime_type' => strtolower($part->getContentType('application/octet-stream') ?? 'application/octet-stream'),
        ];
    }

    /**
     * @return list<array{index: int, filename: string, mime_type: string, size: int, content_id: ?string, inline: bool}>
     */
    private function attachments(IMessage $message): array
    {
        $found = [];

        foreach ($message->getAllAttachmentParts() as $index => $part) {
            $found[] = [
                'index' => (int) $index,
                'filename' => $this->filename($part, (int) $index),
                'mime_type' => strtolower($part->getContentType('application/octet-stream') ?? 'application/octet-stream'),
                'size' => $this->streamLength($part->getBinaryContentStream()),
                'content_id' => $this->clean($part->getContentId()),
                'inline' => strtolower((string) $part->getContentDisposition()) === 'inline',
            ];
        }

        return $found;
    }

    /**
     * OPS-MEM: counts an attachment's bytes a small piece at a time, instead of holding the whole file in
     * memory just to measure it.
     */
    private function streamLength(?StreamInterface $stream): int
    {
        $length = 0;

        while ($stream !== null && ! $stream->eof()) {
            $length += strlen($stream->read(65536));
        }

        return $length;
    }

    private function filename(IMessagePart $part, int $index): string
    {
        $name = trim(str_replace(['/', '\\', "\0"], '-', (string) $part->getFilename()));

        return $name !== '' ? mb_substr($name, 0, 180) : 'attachment-'.($index + 1);
    }

    /**
     * @return list<array{email: string, name: ?string}>
     */
    private function addresses(IMessage $message, string $header): array
    {
        $found = $message->getHeader($header);

        if (! $found instanceof AddressHeader) {
            return [];
        }

        return collect($found->getAddresses())
            ->map(fn (AddressPart $address): array => ['email' => strtolower(trim($address->getEmail())), 'name' => $this->clean($address->getName())])
            ->filter(fn (array $address): bool => filter_var($address['email'], FILTER_VALIDATE_EMAIL) !== false)
            ->values()->all();
    }

    private function id(mixed $header): ?string
    {
        return $this->ids($header)[0] ?? null;
    }

    /**
     * @return list<string>
     */
    private function ids(mixed $header): array
    {
        if ($header instanceof IdHeader) {
            $ids = $header->getIds();
        } elseif ($header !== null && method_exists($header, 'getRawValue')) {
            preg_match_all('/<([^<>\s]+)>/', (string) $header->getRawValue(), $matches);
            $ids = $matches[1];
        } else {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (mixed $id): ?string => ($id = trim((string) $id, " \t<>")) !== '' ? '<'.mb_substr($id, 0, 990).'>' : null,
            $ids,
        )));
    }

    private function clean(?string $value): ?string
    {
        $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $value) ?? '');

        return $value === '' ? null : $value;
    }
}
