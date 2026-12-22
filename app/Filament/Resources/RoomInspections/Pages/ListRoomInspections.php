<?php

declare(strict_types=1);

namespace App\Filament\Resources\RoomInspections\Pages;

use App\Filament\Pages\RoomInspectionChecklist;
use App\Filament\Resources\RoomInspections\RoomInspectionResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListRoomInspections extends ListRecords
{
    protected static string $resource = RoomInspectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('inspect')
                ->label('Inspect a room')
                ->icon('phosphor-clipboard-text-duotone')
                ->visible(fn (): bool => RoomInspectionChecklist::canAccess())
                ->url(fn (): string => RoomInspectionChecklist::getUrl()),
        ];
    }
}
