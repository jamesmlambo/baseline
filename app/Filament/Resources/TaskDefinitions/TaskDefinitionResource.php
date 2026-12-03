<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaskDefinitions;

use App\Enums\RoomFeature;
use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Filament\Actions\BulkDelete;
use App\Filament\Resources\TaskDefinitions\Pages\ManageTaskDefinitions;
use App\Models\Department;
use App\Models\TaskCategory;
use App\Models\TaskDefinition;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * WFM-08: the task catalogue. Tasks belong to nobody: duties and task allocation pick from here.
 * Switch a task off instead of deleting it, so history keeps its name.
 */
class TaskDefinitionResource extends Resource
{
    protected static ?string $model = TaskDefinition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Task catalogue';

    protected static ?string $modelLabel = 'task';

    protected static ?int $navigationSort = 50;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(150)->unique(ignoreRecord: true),
                Select::make('task_category_id')->label('Category')
                    ->options(fn (): array => TaskCategory::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                    ->createOptionForm([TextInput::make('name')->label('New category')->required()->maxLength(80)->unique('task_categories', 'name')])
                    ->createOptionUsing(fn (array $data): int => TaskCategory::query()->create(['name' => $data['name']])->id)
                    ->required(),
                Select::make('task_type')->label('Kind of work')->options(TaskType::options())->required()
                    ->helperText('Keeps the built-in behaviour, e.g. room cleans update the room status.'),
                Select::make('department_id')->label('Recommended department')->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('applies_to')->label('Done in')->options([
                    TaskDefinition::APPLIES_TO_ROOM => 'A room',
                    TaskDefinition::APPLIES_TO_LOCATION => 'A place (e.g. pool deck)',
                    TaskDefinition::APPLIES_TO_NONE => 'Nowhere in particular',
                ])->default(TaskDefinition::APPLIES_TO_NONE)->required(),
                Select::make('room_feature')->label('Only for rooms with')->options(RoomFeature::options())->placeholder('Any room'),
                Select::make('default_priority')->options(TaskPriority::options())->default(TaskPriority::Normal->value)->required(),
                TextInput::make('estimated_minutes')->label('Usual time (minutes)')->integer()->minValue(1)->maxValue(1440),
                Textarea::make('description')->rows(2)->columnSpanFull(),
                Textarea::make('instructions')->rows(3)->columnSpanFull(),
                Repeater::make('checklist')->label('Checklist')->columnSpanFull()->defaultItems(0)->columns(2)
                    ->schema([
                        TextInput::make('label')->label('Check')->required()->maxLength(255),
                        Select::make('feature')->label('Only for rooms with')->options(RoomFeature::options())->placeholder('Every room'),
                    ])
                    ->formatStateUsing(fn (?array $state): array => array_map(fn (mixed $item): array => is_array($item) ? $item : ['label' => (string) $item, 'feature' => null], $state ?? [])),
                Toggle::make('requires_photo')->label('Needs a photo when finished'),
                Toggle::make('requires_verification')->label('Needs a manager to check it'),
                Toggle::make('is_active')->label('In use')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['category', 'department']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->description(fn (TaskDefinition $record): ?string => $record->room_feature?->label()),
                TextColumn::make('category.name')->label('Category')->sortable(),
                TextColumn::make('department.name')->label('Department')->placeholder('—'),
                TextColumn::make('checklist')->label('Checks')->state(fn (TaskDefinition $record): int => count($record->checklistItems())),
                IconColumn::make('requires_photo')->label('Photo')->boolean(),
                IconColumn::make('is_active')->label('In use')->boolean(),
            ])
            ->filters([
                SelectFilter::make('task_category_id')->label('Category')->relationship('category', 'name'),
                TernaryFilter::make('is_active')->label('In use')->default(true),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkDelete::group()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTaskDefinitions::route('/')];
    }
}
