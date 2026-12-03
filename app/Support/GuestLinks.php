<?php

declare(strict_types=1);

namespace App\Support;

/**
 * PHONE-02: links sent to guests (price lists, quotations, invoices) must open from the guest's phone and be
 * clickable in WhatsApp. WhatsApp only turns real internet addresses into links, so a copy of the site running
 * on a laptop (e.g. baseline-lodge.test) or without https produces links guests can neither tap nor open.
 */
final class GuestLinks
{
    /** @var list<string> */
    private const LOCAL_ENDINGS = ['.test', '.localhost', '.local', '.invalid', '.example', '.internal', '.lan'];

    /**
     * Whether links made by this copy of the site can be tapped and opened by a guest.
     */
    public static function canGuestsOpen(?string $baseUrl = null): bool
    {
        $baseUrl ??= (string) config('app.url');
        $scheme = strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));

        if ($scheme !== 'https' || $host === '' || $host === 'localhost' || ! str_contains($host, '.')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        foreach (self::LOCAL_ENDINGS as $ending) {
            if (str_ends_with($host, $ending)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The warning to show staff when links from this copy will not work for guests, otherwise null.
     */
    public static function warning(?string $baseUrl = null): ?string
    {
        if (self::canGuestsOpen($baseUrl)) {
            return null;
        }

        $host = parse_url($baseUrl ?? (string) config('app.url'), PHP_URL_HOST) ?: 'this computer';

        return "Links made here ({$host}) only work on this computer: WhatsApp will not make them clickable and guests cannot open them. Send guest links from the online site.";
    }

    /**
     * Puts a link on its own line so WhatsApp always recognises the whole address as one tappable link.
     */
    public static function onOwnLine(string $url): string
    {
        return "\n".trim($url)."\n";
    }
}
