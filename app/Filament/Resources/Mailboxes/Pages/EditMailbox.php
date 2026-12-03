<?php

declare(strict_types=1);

namespace App\Filament\Resources\Mailboxes\Pages;

use App\Enums\MailFolderRole;
use App\Filament\Resources\Mailboxes\MailboxResource;
use App\Models\Mailbox;
use App\Services\MailCentre\ConnectionCheck;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/**
 * MAIL-01: Test connection (IMAP and SMTP, nothing is sent) and Choose folders (when a server's folders are not
 * found automatically). Both use the saved settings, so save changes first.
 */
class EditMailbox extends EditRecord
{
    protected static string $resource = MailboxResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['address'] = mb_strtolower(trim((string) $data['address']));

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testConnection')
                ->label('Test connection')
                ->icon('heroicon-o-signal')
                ->color('gray')
                ->action(fn () => $this->testConnection()),
            Action::make('chooseFolders')
                ->label('Choose folders')
                ->icon('heroicon-o-folder')
                ->color('gray')
                ->modalDescription('Pick a folder only if it was not found automatically. "Find automatically" lets the app look again.')
                ->fillForm(fn (): array => $this->mailbox()->folders()->where('chosen_by_hand', true)->pluck('path', 'role')->all())
                ->schema(fn (): array => $this->folderFields())
                ->action(fn (array $data) => $this->saveFolders($data)),
        ];
    }

    private function testConnection(): void
    {
        $result = app(ConnectionCheck::class)->check($this->mailbox()->fresh());

        if ($result['imap'] === null && $result['smtp'] === null) {
            Notification::make()->success()->title('Connection works')
                ->body('Incoming and outgoing mail signed in. '.count($result['folders']).' folders found. Nothing was sent.')
                ->send();

            return;
        }

        Notification::make()->danger()->title('Connection failed')
            ->body(collect(['Incoming (IMAP)' => $result['imap'], 'Outgoing (SMTP)' => $result['smtp']])
                ->filter()->map(fn (string $error, string $side): string => $side.': '.$error)->implode("\n"))
            ->persistent()
            ->send();
    }

    /**
     * @return list<Select>
     */
    private function folderFields(): array
    {
        $result = app(ConnectionCheck::class)->imap($this->mailbox()->fresh());
        $options = array_combine($result['folders'], $result['folders']);

        return collect(MailFolderRole::cases())
            ->map(fn (MailFolderRole $role): Select => Select::make($role->value)->label($role->label())
                ->options($options)->placeholder('Find automatically')
                ->helperText($result['imap'] !== null ? 'Could not list the folders: '.$result['imap'] : null))
            ->all();
    }

    /**
     * @param  array<string, ?string>  $data
     */
    private function saveFolders(array $data): void
    {
        $mailbox = $this->mailbox();

        foreach (MailFolderRole::cases() as $role) {
            $path = $data[$role->value] ?? null;
            $folder = $mailbox->folders()->where('role', $role)->first();

            if (blank($path)) {
                $folder?->forceFill(['chosen_by_hand' => false])->save();

                continue;
            }

            if ($folder === null) {
                $mailbox->folders()->create(['role' => $role, 'path' => $path, 'chosen_by_hand' => true]);
            } elseif ($folder->path !== $path) {
                $folder->forceFill(['path' => $path, 'chosen_by_hand' => true, 'uid_validity' => null, 'last_uid' => 0])->save();
            } else {
                $folder->forceFill(['chosen_by_hand' => true])->save();
            }
        }

        Notification::make()->success()->title('Folders saved')->send();
    }

    private function mailbox(): Mailbox
    {
        /** @var Mailbox $mailbox */
        $mailbox = $this->getRecord();

        return $mailbox;
    }
}
