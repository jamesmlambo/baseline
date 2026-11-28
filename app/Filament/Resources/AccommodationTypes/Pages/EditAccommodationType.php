<?php

declare(strict_types=1);

namespace App\Filament\Resources\AccommodationTypes\Pages;

use App\Actions\Inventory\DeleteRoomTypes;
use App\Filament\Resources\AccommodationTypes\AccommodationTypeResource;
use App\Filament\Resources\AccommodationTypes\Pages\Concerns\SavesRoomCount;
use App\Filament\Resources\AccommodationTypes\Tables\AccommodationTypesTable;
use App\Models\AccommodationType;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAccommodationType extends EditRecord
{
    use SavesRoomCount;

    protected static string $resource = AccommodationTypeResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var AccommodationType $type */
        $type = $this->getRecord();
        $data['room_count'] = $type->rooms()->active()->count();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->saveWithRoomCount($data, fn (array $data): Model => parent::handleRecordUpdate($record, $data));
    }

    protected function afterSave(): void
    {
        $this->dispatch('room-count-changed');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delete')
                ->label('Delete room type')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->authorize(fn (): bool => auth()->user()->can('deleteAny', AccommodationType::class))
                ->disabled(fn (AccommodationType $record): bool => DeleteRoomTypes::wasEverBooked($record))
                ->tooltip(fn (AccommodationType $record): ?string => DeleteRoomTypes::wasEverBooked($record)
                    ? 'This room type has bookings, so it is kept for the booking history. Switch off "Bookable" to hide it from guests.'
                    : null)
                ->requiresConfirmation()
                ->modalHeading(fn (AccommodationType $record): string => "Delete {$record->name}?")
                ->modalDescription('The room type is deleted with its rooms, photos, seasonal rates and room blocks. This cannot be undone.')
                ->modalSubmitActionLabel('Delete')
                ->action(function (AccommodationType $record): void {
                    $result = app(DeleteRoomTypes::class)->handle([$record], auth()->user());
                    AccommodationTypesTable::notify($result);

                    if ($result['deleted'] !== []) {
                        $this->redirect(AccommodationTypeResource::getUrl('index'));
                    }
                }),
        ];
    }
}
