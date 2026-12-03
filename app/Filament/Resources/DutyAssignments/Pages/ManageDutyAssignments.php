<?php

declare(strict_types=1);

namespace App\Filament\Resources\DutyAssignments\Pages;

use App\Filament\Resources\DutyAssignments\DutyAssignmentResource;
use App\Models\DutyAssignment;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDutyAssignments extends ManageRecords
{
    protected static string $resource = DutyAssignmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DutyAssignmentResource::swapAction(),
            CreateAction::make()->label('New duty')->mutateDataUsing(fn (array $data): array => [...$data, 'created_by' => auth()->id()])
                ->after(fn (DutyAssignment $record) => DutyAssignmentResource::makeTasksNow($record)),
        ];
    }
}
