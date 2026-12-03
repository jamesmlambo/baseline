<?php

declare(strict_types=1);

namespace App\Filament\Resources\Mailboxes\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * MAIL-01: every mailbox check, newest first (read only).
 */
class SyncRunsRelationManager extends RelationManager
{
    protected static string $relationship = 'syncRuns';

    protected static ?string $title = 'Recent checks';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->paginated([10, 25])
            ->columns([
                TextColumn::make('started_at')->label('Started')->dateTime('D j M H:i:s', 'Africa/Johannesburg'),
                TextColumn::make('trigger'),
                TextColumn::make('status')->badge()->color(fn (string $state): string => $state === 'ok' ? 'success' : ($state === 'failed' ? 'danger' : 'gray')),
                TextColumn::make('new_messages')->label('New'),
                TextColumn::make('error')->limit(80)->placeholder('—')->wrap(),
            ]);
    }
}
