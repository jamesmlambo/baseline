<?php

declare(strict_types=1);

namespace App\Filament\Resources\Mailboxes;

use App\Enums\MailSecurity;
use App\Enums\StaffRole;
use App\Filament\Resources\Mailboxes\Pages\CreateMailbox;
use App\Filament\Resources\Mailboxes\Pages\EditMailbox;
use App\Filament\Resources\Mailboxes\Pages\ListMailboxes;
use App\Filament\Resources\Mailboxes\RelationManagers\SyncRunsRelationManager;
use App\Models\Mailbox;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * MAIL-01: Mailbox settings, for the Administrator only. The password is encrypted, never shown again and never
 * logged; leaving it empty keeps the saved one. A mailbox starts switched off until "Test connection" works.
 */
class MailboxResource extends Resource
{
    protected static ?string $model = Mailbox::class;

    protected static string|BackedEnum|null $navigationIcon = 'phosphor-tray-duotone';

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Mailbox settings';

    protected static ?string $modelLabel = 'mailbox';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        $security = MailSecurity::options();

        return $schema->components([
            Section::make('Mailbox')->columns(2)->schema([
                TextInput::make('address')->label('Email address')->email()->required()->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('name')->label('Display name')->required()->maxLength(255)
                    ->helperText('Shown to guests as the sender, e.g. Lodge@Nyala Reservations.'),
                Toggle::make('is_active')->label('Switched on')
                    ->helperText('Only switched-on mailboxes are checked for new email.'),
                TextInput::make('import_days')->label('Import the last … days on the first check')
                    ->integer()->minValue(1)->maxValue(365)->default(30)->required(),
            ]),
            Section::make('Incoming mail (IMAP)')->columns(3)->schema([
                TextInput::make('imap_host')->label('Server')->required()->maxLength(255)->placeholder('imap.gmail.com'),
                TextInput::make('imap_port')->label('Port')->integer()->minValue(1)->maxValue(65535)->default(993)->required(),
                Select::make('imap_security')->label('Security')->options($security)->default(MailSecurity::Ssl->value)->required()->native(false),
            ]),
            Section::make('Outgoing mail (SMTP)')->columns(3)->schema([
                TextInput::make('smtp_host')->label('Server')->required()->maxLength(255)->placeholder('smtp.gmail.com'),
                TextInput::make('smtp_port')->label('Port')->integer()->minValue(1)->maxValue(65535)->default(465)->required(),
                Select::make('smtp_security')->label('Security')->options($security)->default(MailSecurity::Ssl->value)->required()->native(false),
                Toggle::make('save_sent_copy')->label('Save a copy of sent email in the Sent folder')->columnSpanFull()
                    ->helperText('Leave off for Gmail (it keeps a copy itself). Switch on for Afrihost and most other servers.'),
            ]),
            Section::make('Sign-in')->columns(2)->schema([
                TextInput::make('username')->label('Username')->required()->maxLength(255)
                    ->afterStateHydrated(fn (TextInput $component, ?Mailbox $record) => $component->state($record?->username))
                    ->helperText('Usually the full email address.'),
                TextInput::make('password')->label('Password')->password()->revealable(false)->maxLength(255)
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->afterStateHydrated(fn (TextInput $component) => $component->state(null))
                    ->helperText(fn (string $operation): string => $operation === 'create'
                        ? 'For Gmail use an app password. It is stored encrypted and never shown again.'
                        : 'Leave empty to keep the saved password. It is stored encrypted and never shown.'),
            ]),
            Section::make('Signature')->schema([
                Textarea::make('signature')->label('Signature added to new emails and replies')->rows(4)->maxLength(1000)
                    ->helperText('Plain text, e.g. the lodge name and phone number. Leave empty for none.'),
            ]),
            Section::make('Who may open it')->schema([
                Select::make('users')->label('Receptionists and administrators')->multiple()->preload()
                    ->relationship('users', 'name', fn (Builder $query) => $query->where('is_active', true)
                        ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', [StaffRole::Receptionist->value, StaffRole::Administrator->value])))
                    ->helperText('Owners and managers open every mailbox. Housekeeping, maintenance, inspectors and content editors never do.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('address')->searchable(),
                IconColumn::make('is_active')->label('On')->boolean(),
                TextColumn::make('last_synced_at')->label('Last checked')->since('Africa/Johannesburg')->placeholder('Never'),
                TextColumn::make('held_messages_count')->label('Not brought in')->counts(['heldMessages' => fn ($query) => $query->waiting()])
                    ->badge()->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->tooltip('Emails that were too large, or that the mail server listed but did not hand over. Read them in the mailbox itself (webmail).'),
                TextColumn::make('last_sync_error')->label('Last error')->limit(60)->color('danger')->placeholder('—'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [SyncRunsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMailboxes::route('/'),
            'create' => CreateMailbox::route('/create'),
            'edit' => EditMailbox::route('/{record}/edit'),
        ];
    }
}
