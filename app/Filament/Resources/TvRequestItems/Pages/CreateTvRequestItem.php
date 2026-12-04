<?php

declare(strict_types=1);

namespace App\Filament\Resources\TvRequestItems\Pages;

use App\Filament\Resources\TvRequestItems\TvRequestItemResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTvRequestItem extends CreateRecord
{
    protected static string $resource = TvRequestItemResource::class;
}
