<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Table;

/**
 * Tick-box delete for list screens (client request, 3 Dec 2026). The button only shows to people the
 * record's policy allows to delete (`deleteAny`), and each ticked record is checked again (`delete`):
 * records that must be kept (in use, approved, finished or financial) are skipped and the person is told.
 */
final class BulkDelete
{
    public const NOTE = 'Only ticked records that may be deleted are removed; anything still in use or that must be kept is left, and you will be told how many. This cannot be undone.';

    public static function group(?string $note = null): BulkActionGroup
    {
        return BulkActionGroup::make([
            DeleteBulkAction::make()
                ->label('Delete ticked')
                ->authorize(fn (Table $table): bool => auth()->user()?->can('deleteAny', $table->getModel()) ?? false)
                ->authorizeIndividualRecords('delete')
                ->modalDescription($note ?? self::NOTE),
        ]);
    }
}
