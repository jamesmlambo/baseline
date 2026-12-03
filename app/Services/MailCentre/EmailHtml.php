<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * MAIL-01: shows an email's HTML safely. It is cleaned on the server (no scripts, frames, forms, styles or event
 * handlers; links open in a new tab), then shown in a sandboxed frame. Pictures from the internet (often
 * trackers) stay blocked until staff press "Show images"; pictures inside the email (cid:) are embedded.
 */
final class EmailHtml
{
    /** Embedded pictures larger than this are left out rather than inflating the page. */
    private const MAX_EMBEDDED_BYTES = 1_048_576;

    /**
     * Whether the email loads pictures from the internet.
     */
    public static function hasRemoteImages(?string $html): bool
    {
        return $html !== null && preg_match('/<img\b[^>]*\bsrc\s*=\s*["\']?\s*(https?:)?\/\//i', $html) === 1;
    }

    /**
     * @param  array<string, array{mime_type: string, content: string}>  $embedded  inline pictures by Content-ID
     */
    public function clean(?string $html, bool $showRemoteImages = false, array $embedded = []): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $html = $this->embedInlinePictures($html, $embedded);

        $schemes = $showRemoteImages ? ['https', 'http', 'data'] : ['data'];

        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowMediaSchemes($schemes)
            ->forceAttribute('a', 'target', '_blank')
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->dropElement('script')
            ->dropElement('style')
            ->dropElement('iframe')
            ->dropElement('frame')
            ->dropElement('object')
            ->dropElement('embed')
            ->dropElement('form')
            ->dropElement('input')
            ->dropElement('button')
            ->dropElement('textarea')
            ->dropElement('select')
            ->dropElement('link')
            ->dropElement('meta')
            ->dropElement('base')
            ->withMaxInputLength(2_000_000);

        return (new HtmlSanitizer($config))->sanitize($html);
    }

    /**
     * A complete page for the sandboxed frame.
     */
    public function page(string $cleanHtml): string
    {
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            .'body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px;line-height:1.5;color:#1f2937;margin:0;padding:4px;word-wrap:break-word;overflow-wrap:anywhere}'
            .'img{max-width:100%;height:auto}table{max-width:100%}a{color:#7c5a2a}blockquote{margin:0 0 0 .5rem;padding-left:.75rem;border-left:3px solid #e5e7eb;color:#6b7280}'
            .'</style></head><body>'.$cleanHtml.'</body></html>';
    }

    /**
     * @param  array<string, array{mime_type: string, content: string}>  $embedded
     */
    private function embedInlinePictures(string $html, array $embedded): string
    {
        return preg_replace_callback('/(["\'])cid:([^"\']+)\1/i', function (array $match) use ($embedded): string {
            $picture = $embedded[strtolower(trim($match[2], '<> '))] ?? null;

            if ($picture === null || ! str_starts_with($picture['mime_type'], 'image/') || strlen($picture['content']) > self::MAX_EMBEDDED_BYTES || $picture['mime_type'] === 'image/svg+xml') {
                return $match[1].$match[1];
            }

            return $match[1].'data:'.$picture['mime_type'].';base64,'.base64_encode($picture['content']).$match[1];
        }, $html) ?? $html;
    }
}
