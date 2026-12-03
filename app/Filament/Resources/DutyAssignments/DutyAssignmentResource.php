<?php

declare(strict_types=1);

namespace App\Filament\Resources\DutyAssignments;

use App\Enums\TaskPriority;
use App\Filament\Actions\PaymentActions;
use App\Filament\Resources\DutyAssignments\Pages\ManageDutyAssignments;
use App\Models\DutyAssignment;
use App\Models\Employee;
use App\Models\Room;
use App\Models\RosterPattern;
use App\Models\TaskDefinition;
use App\Services\Staff\Roster;
use App\Services\Workforce\DutyHandovers;
use App\Services\Workforce\DutyScheduler;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * WFM-11..13: recurring duties and room responsibilities — who does what, where and how often, and what
 * happens when they are off. Hand a duty over for a day, a period or for good; swap two duties (e.g.
 * Sunday/Monday laundry ↔ housekeeping). Only management can do this; staff never allocate work.
 */
class DutyAssignmentResource extends Resource
{
    public const DELETE_NOTE = 'No more tasks will be made for these duties, and their hand-overs are removed. Tasks they already made stay under Tasks (cancel any you no longer need). This cannot be undone; to stop a duty for a while, switch it off instead.';

    protected static ?string $model = DutyAssignment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Duties';

    protected static ?string $modelLabel = 'duty';

    protected static ?int $navigationSort = 55;

    public static function form(Schema $schema): Schema
    {
        $employees = fn (): array => Employee::query()->active()->orderBy('full_name')->pluck('full_name', 'id')->all();

        return $schema->components([
            Section::make('What, who and where')->columns(2)->schema([
                Select::make('task_definition_id')->label('Task')
                    ->options(fn (): array => TaskDefinition::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()->required()->live(),
                Select::make('employee_id')->label('Employee')->options($employees)->searchable()->live()
                    ->helperText(fn (Get $get): string => self::availabilityHint($get) ?? 'Leave empty to keep it unassigned for management.'),
                Select::make('room_id')->label('Room')->options(fn (): array => Room::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())->searchable()
                    ->helperText('For a room-cleaning task this makes the person responsible for the room: they get its cleans when needed, not a clean every day.'),
                TextInput::make('location')->label('Place (if not a room)')->maxLength(255),
                Select::make('priority')->options(TaskPriority::options())->placeholder('Task\'s usual priority'),
                TimePicker::make('time_of_day')->label('Around (time)')->seconds(false),
            ]),
            Section::make('How often')->columns(2)->schema([
                Select::make('frequency')->options(DutyAssignment::FREQUENCIES)->default('working_days')->required()->live()
                    ->helperText(fn (Get $get): ?string => $get('frequency') === 'once' ? 'Given to this person on this day even if they are not scheduled; the task is made when you save.' : null),
                CheckboxList::make('weekdays')->options(RosterPattern::WEEKDAYS)->columns(4)->columnSpanFull()
                    ->visible(fn (Get $get): bool => $get('frequency') === 'weekdays')->required(fn (Get $get): bool => $get('frequency') === 'weekdays'),
                TextInput::make('interval_days')->label('Every … days')->integer()->minValue(2)->maxValue(365)
                    ->visible(fn (Get $get): bool => $get('frequency') === 'interval')->required(fn (Get $get): bool => $get('frequency') === 'interval'),
                TagsInput::make('dates')->label('Dates (YYYY-MM-DD)')->columnSpanFull()
                    ->nestedRecursiveRules(['date_format:Y-m-d'])
                    ->visible(fn (Get $get): bool => $get('frequency') === 'dates')->required(fn (Get $get): bool => $get('frequency') === 'dates'),
                DatePicker::make('starts_on')->label(fn (Get $get): string => $get('frequency') === 'once' ? 'Day' : 'From')->default(today())->required()->live(),
                DatePicker::make('ends_on')->label('Until (leave empty for "until changed")')->afterOrEqual('starts_on')
                    ->hidden(fn (Get $get): bool => $get('frequency') === 'once'),
            ]),
            Section::make('When the person is off, absent or on leave')->schema([
                Radio::make('when_off')->options(DutyAssignment::WHEN_OFF)->default('unassigned')->required()->live(),
                Select::make('replacement_employee_id')->label('Replacement')->options($employees)->searchable()
                    ->visible(fn (Get $get): bool => $get('when_off') === 'replacement')->required(fn (Get $get): bool => $get('when_off') === 'replacement'),
                Textarea::make('notes')->rows(2),
                Toggle::make('is_active')->label('Switched on')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['definition', 'employee', 'room', 'replacement']))
            ->defaultSort('task_definition_id')
            ->columns([
                TextColumn::make('definition.name')->label('Task')->searchable()->description(fn (DutyAssignment $record): ?string => $record->room?->name ?? $record->location),
                TextColumn::make('holder')->label('Who (today)')->state(fn (DutyAssignment $record): string => $record->holderOn(CarbonImmutable::today('Africa/Johannesburg'))?->displayName() ?? 'Unassigned'),
                TextColumn::make('frequency')->formatStateUsing(fn (string $state, DutyAssignment $record): string => DutyAssignment::FREQUENCIES[$state]
                    .($state === 'once' ? ': '.$record->starts_on->format('D j M Y') : '')
                    .($state === 'weekdays' ? ': '.collect($record->weekdays ?? [])->map(fn ($day): string => substr(RosterPattern::WEEKDAYS[(int) $day], 0, 3))->implode(', ') : '')),
                TextColumn::make('time_of_day')->label('Time')->formatStateUsing(fn (?string $state): string => $state ? substr($state, 0, 5) : '')->placeholder('—'),
                IconColumn::make('is_active')->label('On')->boolean(),
            ])
            ->filters([
                SelectFilter::make('employee_id')->label('Employee')->relationship('employee', 'full_name'),
                SelectFilter::make('task_definition_id')->label('Task')->relationship('definition', 'name'),
                TernaryFilter::make('is_active')->label('Switched on'),
            ])
            ->recordActions([
                Action::make('handOver')
                    ->label('Hand over')
                    ->icon('heroicon-o-arrow-right-circle')
                    ->authorize(fn (DutyAssignment $record): bool => auth()->user()->can('update', $record))
                    ->modalDescription('Give this duty to someone else for one day, a period, or from a date onwards. Tasks already made are not changed.')
                    ->schema([
                        Select::make('employee_id')->label('To')->options(fn (): array => Employee::query()->active()->orderBy('full_name')->pluck('full_name', 'id')->all())->searchable()->required(),
                        DatePicker::make('starts_on')->label('From')->default(today())->required(),
                        DatePicker::make('ends_on')->label('Until (empty = for good)')->afterOrEqual('starts_on'),
                        TextInput::make('reason')->required()->maxLength(255),
                    ])
                    ->action(fn (DutyAssignment $record, array $data) => PaymentActions::run(fn () => app(DutyHandovers::class)->transfer(
                        $record,
                        Employee::query()->findOrFail($data['employee_id']),
                        CarbonImmutable::parse($data['starts_on'], 'Africa/Johannesburg'),
                        filled($data['ends_on'] ?? null) ? CarbonImmutable::parse($data['ends_on'], 'Africa/Johannesburg') : null,
                        $data['reason'],
                        auth()->user(),
                    ), 'Duty handed over')),
                EditAction::make()
                    ->after(fn (DutyAssignment $record) => self::makeTasksNow($record)),
                DeleteAction::make()
                    ->modalDescription(self::DELETE_NOTE),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Delete ticked duties')
                        ->modalHeading('Delete the ticked duties?')
                        ->modalDescription(self::DELETE_NOTE),
                ]),
            ]);
    }

    /**
     * WFM-13: swap two duties between the people holding them (e.g. Sunday/Monday laundry ↔ housekeeping).
     */
    public static function swapAction(): Action
    {
        $duties = fn (): array => DutyAssignment::query()->where('is_active', true)->with(['definition', 'room', 'employee'])->get()
            ->mapWithKeys(fn (DutyAssignment $duty): array => [$duty->id => $duty->label().' ('.($duty->employee?->displayName() ?? 'unassigned').')'])->all();

        return Action::make('swap')
            ->label('Swap two duties')
            ->icon('heroicon-o-arrows-right-left')
            ->color('gray')
            ->authorize(fn (): bool => auth()->user()->can('create', DutyAssignment::class))
            ->modalDescription('The two people swap these duties for one day, a period or from a date onwards. Their working hours do not change.')
            ->schema([
                Select::make('first')->label('Duty')->options($duties)->searchable()->required(),
                Select::make('second')->label('Swap with')->options($duties)->searchable()->required()->different('first'),
                DatePicker::make('starts_on')->label('From')->default(today())->required(),
                DatePicker::make('ends_on')->label('Until (empty = for good)')->afterOrEqual('starts_on'),
                TextInput::make('reason')->required()->maxLength(255)->default('Sunday/Monday swap'),
            ])
            ->action(fn (array $data) => PaymentActions::run(fn () => app(DutyHandovers::class)->swap(
                DutyAssignment::query()->findOrFail($data['first']),
                DutyAssignment::query()->findOrFail($data['second']),
                CarbonImmutable::parse($data['starts_on'], 'Africa/Johannesburg'),
                filled($data['ends_on'] ?? null) ? CarbonImmutable::parse($data['ends_on'], 'Africa/Johannesburg') : null,
                $data['reason'],
                auth()->user(),
            ), 'Duties swapped'));
    }

    /**
     * After a duty is added or changed: today's task straight away, and a one-day duty's task for its day
     * (even a future day), so it is in the person's My tasks without waiting for the morning run.
     */
    /**
     * WFM-09: for a one-day duty, whether the chosen person is scheduled that day (a warning only).
     */
    public static function availabilityHint(Get $get): ?string
    {
        $userId = filled($get('employee_id')) ? Employee::query()->whereKey($get('employee_id'))->value('user_id') : null;

        if ($get('frequency') !== 'once' || $userId === null || blank($get('starts_on'))) {
            return null;
        }

        return app(Roster::class)->availabilityNote((int) $userId, CarbonImmutable::parse($get('starts_on'), 'Africa/Johannesburg'));
    }

    public static function makeTasksNow(DutyAssignment $duty): void
    {
        $today = CarbonImmutable::today('Africa/Johannesburg');
        $scheduler = app(DutyScheduler::class);
        $scheduler->generateForDuty($duty, $today);

        if ($duty->frequency === 'once' && $duty->starts_on !== null && $duty->starts_on->isAfter($today)) {
            $scheduler->generateForDuty($duty, CarbonImmutable::parse($duty->starts_on->toDateString(), 'Africa/Johannesburg'));
        }
    }

    public static function getPages(): array
    {
        return ['index' => ManageDutyAssignments::route('/')];
    }
}
