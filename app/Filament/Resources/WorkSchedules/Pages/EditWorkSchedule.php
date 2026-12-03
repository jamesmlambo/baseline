<?php

declare(strict_types=1);

namespace App\Filament\Resources\WorkSchedules\Pages;

use App\Filament\Resources\WorkSchedules\WorkScheduleResource;
use App\Models\WorkSchedule;
use App\Services\Staff\WorkSchedules;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Drafts are edited freely. A published timetable (WFM-22) is changed from a chosen date through
 * WorkSchedules::revise, so earlier days keep what they had and the roster follows the change at once.
 */
class EditWorkSchedule extends EditRecord
{
    protected static string $resource = WorkScheduleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var WorkSchedule $schedule */
        $schedule = $this->getRecord();
        $data = WorkScheduleResource::daysToForm($data, $schedule);

        if ($schedule->isPublished()) {
            $today = CarbonImmutable::today('Africa/Johannesburg');
            $data['changes_from'] = ($schedule->effective_from?->greaterThan($today) ? $schedule->effective_from : $today)->toDateString();
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return WorkScheduleResource::daysFromForm($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var WorkSchedule $record */
        if (! $record->isPublished()) {
            return parent::handleRecordUpdate($record, $data);
        }

        unset($data['employee_id'], $data['kind'], $data['status']);
        $from = $this->form->getRawState()['changes_from'] ?? null;

        try {
            return app(WorkSchedules::class)->revise(
                $record,
                $data,
                CarbonImmutable::parse((string) $from, 'Africa/Johannesburg'),
                auth()->user(),
            );
        } catch (InvalidArgumentException $exception) {
            $record->refresh();
            Notification::make()->danger()->title('Timetable not changed')->body($exception->getMessage())->send();

            throw new Halt;
        }
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return $this->getRecord() instanceof WorkSchedule && $this->getRecord()->isPublished()
            ? 'Timetable changed. The roster follows it from the date chosen.'
            : parent::getSavedNotificationTitle();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
