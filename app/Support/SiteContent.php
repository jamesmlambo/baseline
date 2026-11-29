<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Page;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Read-only helpers for the public layout: contact details, navigation and page links.
 * Contact details come only from settings; nothing is hard-coded or invented (WEB-08).
 */
class SiteContent
{
    /** @var Collection<string, Page>|null */
    private ?Collection $pages = null;

    /**
     * @return array{phone: ?string, email: ?string, whatsapp: ?string, address: ?string}
     */
    public function contact(): array
    {
        return [
            'phone' => Setting::get('contact.phone'),
            'email' => Setting::get('contact.email'),
            'whatsapp' => Setting::get('contact.whatsapp'),
            'address' => Setting::get('contact.address'),
        ];
    }

    public function whatsAppUrl(?string $message = null): ?string
    {
        $number = preg_replace('/\D+/', '', (string) Setting::get('contact.whatsapp'));

        if ($number === '' || $number === null) {
            return null;
        }

        if (str_starts_with($number, '0')) {
            $number = '27'.substr($number, 1);
        }

        return 'https://wa.me/'.$number.($message !== null ? '?text='.rawurlencode($message) : '');
    }

    /**
     * A tap-to-call link for the public phone number, in international form (0… becomes +27…).
     */
    public function phoneUrl(): ?string
    {
        $number = preg_replace('/[^\d+]+/', '', (string) Setting::get('contact.phone'));

        if ($number === '' || $number === null) {
            return null;
        }

        return 'tel:'.(str_starts_with($number, '0') ? '+27'.substr($number, 1) : $number);
    }

    /**
     * An email link to the public address, with the subject and message filled in.
     */
    public function emailUrl(?string $subject = null, ?string $body = null): ?string
    {
        $email = trim((string) Setting::get('contact.email'));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $query = http_build_query(array_filter(['subject' => $subject, 'body' => $body]), '', '&', PHP_QUERY_RFC3986);

        return 'mailto:'.$email.($query !== '' ? '?'.$query : '');
    }

    public function page(string $key): ?Page
    {
        return $this->pages()->get($key);
    }

    public function pageUrl(string $key): ?string
    {
        $page = $this->page($key);

        return $page !== null ? route('page', $page->slug) : null;
    }

    public function pageLabel(string $key): ?string
    {
        $page = $this->page($key);

        return $page?->nav_label ?? $page?->title;
    }

    /**
     * Grading stars are only shown once evidence has been verified (WEB-07).
     */
    public function gradingStars(): ?int
    {
        $stars = Setting::get('website.grading_stars');

        return Setting::get('website.grading_verified') === 'yes' && is_numeric($stars) ? (int) $stars : null;
    }

    /**
     * @return Collection<string, Page>
     */
    private function pages(): Collection
    {
        return $this->pages ??= Page::query()->published()->whereNotNull('key')->get()->keyBy('key');
    }
}
