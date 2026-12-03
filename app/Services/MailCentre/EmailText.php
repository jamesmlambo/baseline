<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Models\Mailbox;
use App\Models\MailMessage;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * MAIL-02: the text of emails written in the Email Centre: cleaning what the editor produced, a plain-text
 * version, the signature, and the quoted original for replies and forwards.
 */
final class EmailText
{
    /**
     * Only simple formatting from the editor (no scripts, styles, pictures from the internet or forms).
     */
    public static function cleanComposed(?string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('p')->allowElement('br')->allowElement('strong')->allowElement('b')->allowElement('em')
            ->allowElement('i')->allowElement('u')->allowElement('s')->allowElement('ul')->allowElement('ol')
            ->allowElement('li')->allowElement('blockquote')->allowElement('h2')->allowElement('h3')
            ->allowElement('a', ['href'])->allowElement('div')->allowElement('span')
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer');

        return trim((new HtmlSanitizer($config))->sanitize((string) $html));
    }

    public static function page(string $cleanHtml): string
    {
        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1f2937">'.$cleanHtml.'</body></html>';
    }

    public static function toPlain(string $html): string
    {
        $text = preg_replace(['#<br\s*/?>#i', '#</(p|div|h2|h3|li|blockquote)>#i', '#<li[^>]*>#i'], ["\n", "\n\n", '- '], $html) ?? $html;
        $text = preg_replace('#<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * The mailbox signature as editor HTML (empty when none is set).
     */
    public static function signature(Mailbox $mailbox): string
    {
        $signature = trim((string) $mailbox->signature);

        return $signature === '' ? '' : '<p>--<br>'.nl2br(e($signature), false).'</p>';
    }

    /**
     * The start of a reply or forward: room to write, the signature, then the original quoted.
     */
    public static function quoted(Mailbox $mailbox, MailMessage $original, bool $forward): string
    {
        $when = $original->sent_at?->setTimezone('Africa/Johannesburg')->format('D j M Y \a\t H:i') ?? '';
        $sender = e($original->senderLabel()).($original->from_address ? ' &lt;'.e((string) $original->from_address).'&gt;' : '');
        $body = filled($original->text_body)
            ? nl2br(e((string) $original->text_body), false)
            : nl2br(e(self::toPlain(self::cleanComposed($original->html_body))), false);

        $header = $forward
            ? '<p>---------- Forwarded message ----------<br>From: '.$sender.'<br>Date: '.e($when).'<br>Subject: '.e((string) $original->subject).'<br>To: '.e(collect($original->to_addresses ?? [])->pluck('email')->implode(', ')).'</p>'
            : '<p>On '.e($when).', '.$sender.' wrote:</p>';

        return '<p></p>'.self::signature($mailbox).$header.'<blockquote>'.$body.'</blockquote>';
    }
}
