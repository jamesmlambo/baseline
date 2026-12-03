<?php

declare(strict_types=1);

namespace App\Filament\Resources\WorkActivities\Pages;

use App\Filament\Resources\WorkActivities\WorkActivityResource;
use Filament\Resources\Pages\ListRecords;

class ListWorkActivities extends ListRecords
{
    protected static string $resource = WorkActivityResource::class;
}
