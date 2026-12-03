<?php

declare(strict_types=1);

namespace App\Filament\Resources\SentEmails;

use App\Filament\Actions\BulkDelete;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Quotations\QuotationResource;
use App\Filament\Resources\SentEmails\Pages\ListSentEmails;
use App\Filament\Resources\SentEmails\Pages\ViewSentEmail;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\SentEmail;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every email the system has sent: invoices, quotations, booking emails, daily reports and staff alerts.
 * Read-only; nothing can be changed or deleted here.
 */
class SentEmailResource extends Resource
{
    protected static ?string $model = SentEmail::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $navigationLabel = 'Emails';

    protected static ?string $modelLabel = 'email';

    protected static ?string $pluralModelLabel = 'emails';

    protected static ?int $navigationSort = 5;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['sender', 'related']))
            ->defaultSort('sent_at', 'desc')
            ->emptyStateHeading('No emails sent yet')
            ->columns([
                TextColumn::make('sent_at')->label('Sent')->dateTime('j M Y H:i', 'Africa/Johannesburg')->sortable(),
                TextColumn::make('kind')->label('Type')->badge()
                    ->formatStateUsing(fn (SentEmail $record): string => $record->kindLabel())
                    ->color(fn (string $state): string => match ($state) {
                        'invoice' => 'success',
                        'quotation' => 'info',
                        'booking_received', 'booking_confirmed' => 'primary',
                        'staff_alert', 'enquiry' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('recipients')->label('To')->wrap(),
                TextColumn::make('subject')->searchable()->wrap()->placeholder('—'),
                TextColumn::make('related')->label('About')
                    ->state(fn (SentEmail $record): ?string => self::relatedLabel($record))
                    ->url(fn (SentEmail $record): ?string => self::relatedUrl($record))
                    ->placeholder('—'),
                TextColumn::make('sender.name')->label('Sent by')->placeholder('Automatic')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Type')->options(SentEmail::KINDS),
                Filter::make('sent_at')
                    ->schema([
                        DatePicker::make('from')->label('Sent from'),
                        DatePicker::make('until')->label('Sent until'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date): Builder => $q->where('sent_at', '>=', $date.' 00:00'))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date): Builder => $q->where('sent_at', '<=', $date.' 23:59:59'))),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([BulkDelete::group()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('subject')->columnSpanFull()->weight('bold')->placeholder('—'),
                        TextEntry::make('kind')->label('Type')->formatStateUsing(fn (SentEmail $record): string => $record->kindLabel()),
                        TextEntry::make('sent_at')->label('Sent')->dateTime('j M Y H:i', 'Africa/Johannesburg'),
                        TextEntry::make('sender.name')->label('Sent by')->placeholder('Automatic'),
                        TextEntry::make('recipients')->label('To'),
                        TextEntry::make('cc')->label('Copy to')->placeholder('—'),
                        TextEntry::make('related')->label('About')
                            ->state(fn (SentEmail $record): ?string => self::relatedLabel($record))
                            ->url(fn (SentEmail $record): ?string => self::relatedUrl($record))
                            ->placeholder('—'),
                        TextEntry::make('attachments')->label('Attachments')->listWithLineBreaks()->placeholder('None')->columnSpanFull(),
                    ]),
                Section::make('Email')
                    ->schema([
                        ViewEntry::make('content')->hiddenLabel()->view('filament.sent-email-content'),
                    ]),
            ]);
    }

    public static function relatedLabel(SentEmail $record): ?string
    {
        return match (true) {
            $record->related instanceof Invoice => 'Invoice '.$record->related->number,
            $record->related instanceof Quotation => 'Quotation '.$record->related->number,
            $record->related !== null && isset($record->related->reference) => 'Booking '.$record->related->reference,
            default => null,
        };
    }

    public static function relatedUrl(SentEmail $record): ?string
    {
        return match (true) {
            $record->related instanceof Invoice => InvoiceResource::getUrl('view', ['record' => $record->related]),
            $record->related instanceof Quotation => QuotationResource::getUrl('view', ['record' => $record->related]),
            default => null,
        };
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSentEmails::route('/'),
            'view' => ViewSentEmail::route('/{record}'),
        ];
    }
}
