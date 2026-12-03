<?php

declare(strict_types=1);

namespace App\Filament\Resources\SentEmails\Pages;

use App\Filament\Resources\SentEmails\SentEmailResource;
use Filament\Resources\Pages\ListRecords;

class ListSentEmails extends ListRecords
{
    protected static string $resource = SentEmailResource::class;

    public function getSubheading(): ?string
    {
        return config('mail.default') === 'log'
            ? 'Every email the system sends. Email is not connected yet, so these are written to the log instead of being delivered.'
            : 'Every email the system sends: invoices, quotations, booking emails, daily reports and staff alerts.';
    }
}
