<?php

declare(strict_types=1);

namespace App\Filament\Resources\Mailboxes\Pages;

use App\Filament\Resources\Mailboxes\MailboxResource;
use App\Models\Mailbox;
use Filament\Resources\Pages\CreateRecord;

class CreateMailbox extends CreateRecord
{
    protected static string $resource = MailboxResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['driver'] = Mailbox::DRIVER_IMAP;
        $data['address'] = mb_strtolower(trim((string) $data['address']));

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return MailboxResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
