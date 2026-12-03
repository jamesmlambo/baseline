<?php

declare(strict_types=1);

namespace App\Filament\Resources\TvDevices\Pages;

use App\Filament\Resources\TvDevices\TvDeviceResource;
use Filament\Resources\Pages\EditRecord;

class EditTvDevice extends EditRecord
{
    protected static string $resource = TvDeviceResource::class;
}
