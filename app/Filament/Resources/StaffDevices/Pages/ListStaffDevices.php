<?php

declare(strict_types=1);

namespace App\Filament\Resources\StaffDevices\Pages;

use App\Filament\Resources\StaffDevices\StaffDeviceResource;
use Filament\Resources\Pages\ListRecords;

class ListStaffDevices extends ListRecords
{
    protected static string $resource = StaffDeviceResource::class;
}
