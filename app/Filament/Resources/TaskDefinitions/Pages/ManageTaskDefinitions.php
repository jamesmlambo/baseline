<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaskDefinitions\Pages;

use App\Filament\Resources\TaskDefinitions\TaskDefinitionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTaskDefinitions extends ManageRecords
{
    protected static string $resource = TaskDefinitionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New task')];
    }
}
