<?php

declare(strict_types=1);

namespace App\Filament\Resources\RoomProblems\Pages;

use App\Filament\Resources\RoomProblems\RoomProblemResource;
use Filament\Resources\Pages\ListRecords;

class ListRoomProblems extends ListRecords
{
    protected static string $resource = RoomProblemResource::class;
}
