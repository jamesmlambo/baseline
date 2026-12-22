<?php

declare(strict_types=1);

namespace App\Filament\Resources\BreakfastOrders\Pages;

use App\Filament\Actions\BreakfastLinkActions;
use App\Filament\Resources\BreakfastOrders\BreakfastOrderResource;
use Filament\Resources\Pages\ListRecords;

class ListBreakfastOrders extends ListRecords
{
    protected static string $resource = BreakfastOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [BreakfastLinkActions::chooseStay()];
    }
}
