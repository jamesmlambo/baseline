<?php

declare(strict_types=1);

namespace App\Filament\Resources\WorkSchedules;

use App\Enums\ScheduleRecurrence;
use App\Filament\Actions\BulkDelete;
use App\Filament\Actions\PaymentActions;
use App\Filament\Resources\WorkSchedules\Pages\CreateWorkSchedule;
use App\Filament\Resources\WorkSchedules\Pages\EditWorkSchedule;
use App\Filament\Resources\WorkSchedules\Pages\ListWorkSchedules;
use App\Models\Employee;
use App\Models\RosterPattern;
use App\Models\WorkSchedule;
use App\Services\Staff\WorkSchedules;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * WFM-04: employee timetables — tick working days, set each day's times and lunch, choose a start date and
 * how long it repeats, preview, then publish. WFM-22: published timetables can be edited too, with the
 * changes applying from a chosen date (earlier days keep what they had); Copy reuses one for someone else.
 */
class WorkScheduleResource extends Resource
{
    protected static ?string $model = WorkSchedule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Timetables';

    protected static ?string $modelLabel = 'timetable';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Who and what')->columns(2)->schema([
                Select::make('employee_id')->label('Employee')
                    ->options(fn (): array => Employee::query()->orderBy('full_name')->pluck('full_name', 'id')->all())
                    ->searchable()->required()
                    ->disabled(fn (?WorkSchedule $record): bool => $record?->isPublished() ?? false),
                TextInput::make('name')->label('Timetable name')->required()->maxLength(255)->placeholder('e.g. Summer timetable'),
                Radio::make('kind')->label('Type')->options([
                    WorkSchedule::PERMANENT => 'Permanent — replaces their timetable from the start date',
                    WorkSchedule::TEMPORARY => 'Temporary — for a period only; the permanent timetable carries on afterwards',
                ])->default(WorkSchedule::PERMANENT)->required()->columnSpanFull()
                    ->disabled(fn (?WorkSchedule $record): bool => $record?->isPublished() ?? false),
            ]),
            Section::make('Working days')
                ->description('Tick the days they work. Each day can have its own times. Lunch is optional: leave it empty when it is not known — nothing is assumed or deducted.')
                ->schema(collect(RosterPattern::WEEKDAYS)->map(fn (string $day, int $number): Grid => Grid::make(5)->schema([
                    Toggle::make("day_{$number}_works")->label($day)->live()->inline(false),
                    TimePicker::make("day_{$number}_starts_at")->label('Starts')->seconds(false)->visible(fn (Get $get): bool => (bool) $get("day_{$number}_works"))->required(fn (Get $get): bool => (bool) $get("day_{$number}_works")),
                    TimePicker::make("day_{$number}_ends_at")->label('Finishes')->seconds(false)->visible(fn (Get $get): bool => (bool) $get("day_{$number}_works"))->required(fn (Get $get): bool => (bool) $get("day_{$number}_works")),
                    TimePicker::make("day_{$number}_break_starts_at")->label('Lunch starts')->seconds(false)->visible(fn (Get $get): bool => (bool) $get("day_{$number}_works")),
                    TextInput::make("day_{$number}_break_minutes")->label('Lunch (minutes)')->integer()->minValue(5)->maxValue(240)->visible(fn (Get $get): bool => (bool) $get("day_{$number}_works")),
                ]))->values()->all()),
            Section::make('When and for how long')->columns(2)->schema([
                DatePicker::make('effective_from')->label('Starts on')->native(false)
                    ->minDate(fn (?WorkSchedule $record): mixed => $record?->isPublished() ? null : today())
                    ->maxDate(fn (?WorkSchedule $record): mixed => $record?->isPublished() ? $record->effective_from : null)
                    ->required(fn (?WorkSchedule $record): bool => $record?->isPublished() ?? false)
                    ->live()
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        if (filled($state) && filled($get('changes_from')) && $state < $get('changes_from')) {
                            $set('changes_from', $state);
                        }
                    })
                    ->helperText(fn (?WorkSchedule $record): string => $record?->isPublished()
                        ? 'Can be moved earlier (e.g. it really started last week), not later.'
                        : 'Needed before publishing. Past days always keep the timetable they had.'),
                DatePicker::make('changes_from')->label('Changes apply from')->native(false)
                    ->visible(fn (?WorkSchedule $record): bool => $record?->isPublished() ?? false)
                    ->required(fn (?WorkSchedule $record): bool => $record?->isPublished() ?? false)
                    ->dehydrated(false)
                    ->helperText('Days before this date keep what they had. A past date is allowed: attendance for those days is worked out again (days you corrected are kept).'),
                Radio::make('recurrence')->label('Repeat')->options(ScheduleRecurrence::options())->default(ScheduleRecurrence::Indefinite->value)->required()->live()->columnSpanFull(),
                TextInput::make('recurrence_count')->label(fn (Get $get): string => $get('recurrence') === ScheduleRecurrence::CustomWeeks->value ? 'Number of weeks' : 'Number of months')
                    ->integer()->minValue(1)->maxValue(104)
                    ->visible(fn (Get $get): bool => in_array($get('recurrence'), [ScheduleRecurrence::CustomWeeks->value, ScheduleRecurrence::CustomMonths->value], true))
                    ->required(fn (Get $get): bool => in_array($get('recurrence'), [ScheduleRecurrence::CustomWeeks->value, ScheduleRecurrence::CustomMonths->value], true)),
                DatePicker::make('effective_until')->label('Last day')->native(false)->afterOrEqual('effective_from')
                    ->visible(fn (Get $get): bool => $get('recurrence') === ScheduleRecurrence::UntilDate->value)
                    ->required(fn (Get $get): bool => $get('recurrence') === ScheduleRecurrence::UntilDate->value),
                Textarea::make('notes')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    /**
     * Form fields → the schedule's days list.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function daysFromForm(array $data): array
    {
        $days = [];

        foreach (array_keys(RosterPattern::WEEKDAYS) as $number) {
            if ($data["day_{$number}_works"] ?? false) {
                $days[$number] = [
                    'starts_at' => $data["day_{$number}_starts_at"] ?? null,
                    'ends_at' => $data["day_{$number}_ends_at"] ?? null,
                    'break_starts_at' => $data["day_{$number}_break_starts_at"] ?? null,
                    'break_minutes' => $data["day_{$number}_break_minutes"] ?? null,
                ];
            }

            unset($data["day_{$number}_works"], $data["day_{$number}_starts_at"], $data["day_{$number}_ends_at"], $data["day_{$number}_break_starts_at"], $data["day_{$number}_break_minutes"]);
        }

        $data['days'] = app(WorkSchedules::class)->normaliseDays($days);

        if (($data['recurrence'] ?? null) !== ScheduleRecurrence::UntilDate->value) {
            $data['effective_until'] = null;
        }

        return $data;
    }

    /**
     * The schedule's days list → form fields.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function daysToForm(array $data, WorkSchedule $schedule): array
    {
        foreach ($schedule->workingDays() as $number => $day) {
            $data["day_{$number}_works"] = true;
            $data["day_{$number}_starts_at"] = $day['starts_at'];
            $data["day_{$number}_ends_at"] = $day['ends_at'];
            $data["day_{$number}_break_starts_at"] = $day['break_starts_at'];
            $data["day_{$number}_break_minutes"] = $day['break_minutes'];
        }

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('employee'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('employee.full_name')->label('Employee')->searchable(),
                TextColumn::make('name')->description(fn (WorkSchedule $record): string => ucfirst($record->kind)),
                TextColumn::make('days')->label('Days')->state(fn (WorkSchedule $record): string => collect($record->workingDays())
                    ->map(fn (array $day, int $weekday): string => substr(RosterPattern::WEEKDAYS[$weekday], 0, 3).' '.$day['starts_at'].'–'.$day['ends_at'])
                    ->implode(', '))->wrap(),
                TextColumn::make('hours')->label('Hours / week')->state(fn (WorkSchedule $record): string => rtrim(rtrim(number_format($record->weeklyMinutes() / 60, 2), '0'), '.')),
                TextColumn::make('effective_from')->label('From')->date('j M Y')->placeholder('Not set'),
                TextColumn::make('effective_until')->label('Until')->date('j M Y')->placeholder(fn (WorkSchedule $record): string => $record->isPublished() ? 'Until changed' : '—'),
                TextColumn::make('status')->badge()->color(fn (string $state): string => $state === WorkSchedule::PUBLISHED ? 'success' : 'gray')
                    ->formatStateUsing(fn (string $state): string => ucfirst($state)),
            ])
            ->filters([
                SelectFilter::make('status')->options([WorkSchedule::DRAFT => 'Draft', WorkSchedule::PUBLISHED => 'Published']),
                SelectFilter::make('employee_id')->label('Employee')->relationship('employee', 'full_name'),
            ])
            ->recordActions([
                Action::make('preview')
                    ->label('Preview')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (WorkSchedule $record): string => "{$record->name}: first two weeks")
                    ->modalSubmitAction(false)
                    ->schema(fn (WorkSchedule $record): array => array_map(
                        fn (array $row): Text => Text::make($row['date']->format('D j M').' — '.$row['label']),
                        app(WorkSchedules::class)->preview($record),
                    )),
                Action::make('publish')
                    ->label('Publish')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn (WorkSchedule $record): bool => ! $record->isPublished())
                    ->authorize(fn (WorkSchedule $record): bool => auth()->user()->can('update', $record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (WorkSchedule $record): string => $record->kind === WorkSchedule::PERMANENT
                        ? 'This replaces the employee\'s permanent timetable from the start date. Earlier days are not changed.'
                        : 'This applies for its period only. Afterwards the permanent timetable carries on.')
                    ->action(fn (WorkSchedule $record) => PaymentActions::run(fn () => app(WorkSchedules::class)->publish($record, auth()->user()), 'Timetable published')),
                Action::make('copy')
                    ->label('Copy')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->authorize(fn (WorkSchedule $record): bool => auth()->user()->can('update', $record))
                    ->schema([
                        Select::make('employee_id')->label('For')
                            ->options(fn (): array => Employee::query()->orderBy('full_name')->pluck('full_name', 'id')->all())
                            ->default(fn (WorkSchedule $record): int => $record->employee_id)->required(),
                    ])
                    ->modalDescription('Makes a draft with the same days, to change a timetable from a date or reuse it for someone else.')
                    ->action(fn (WorkSchedule $record, array $data) => PaymentActions::run(
                        fn () => app(WorkSchedules::class)->copy($record, auth()->user(), Employee::query()->findOrFail($data['employee_id'])),
                        'Draft copy made',
                    )),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([BulkDelete::group()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkSchedules::route('/'),
            'create' => CreateWorkSchedule::route('/create'),
            'edit' => EditWorkSchedule::route('/{record}/edit'),
        ];
    }
}
