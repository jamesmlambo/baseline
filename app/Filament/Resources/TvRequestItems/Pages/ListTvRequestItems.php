<?php

declare(strict_types=1);

namespace App\Filament\Resources\TvRequestItems\Pages;

use App\Filament\Resources\TvRequestItems\TvRequestItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTvRequestItems extends ListRecords
{
    protected static string $resource = TvRequestItemResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add an item')];
    }
}
