<?php

declare(strict_types=1);

namespace App\Filament\Resources\ActivityTypes;

use App\Enums\TaskType;
use App\Filament\Actions\BulkDelete;
use App\Filament\Resources\ActivityTypes\Pages\ManageActivityTypes;
use App\Models\ActivityType;
use App\Models\TaskDefinition;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * WFM-15: the buttons on staff's "What I Am Doing" screen — names, what they ask for, order, on/off.
 */
class ActivityTypeResource extends Resource
{
    protected static ?string $model = ActivityType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Activity buttons';

    protected static ?string $modelLabel = 'activity button';

    protected static ?int $navigationSort = 60;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(80)->unique(ignoreRecord: true),
            Radio::make('kind')->options(['work' => 'Work', 'break' => 'Break (lunch or rest)'])->default('work')->required()->inline(),
            Radio::make('needs')->label('Before starting, ask for')->options(ActivityType::NEEDS)->default('none')->required(),
            Select::make('task_definition_id')->label('Catalogue task (optional)')->options(fn (): array => TaskDefinition::query()->active()->orderBy('name')->pluck('name', 'id')->all())->searchable(),
            CheckboxList::make('task_types')->label('Link to assigned tasks of these kinds')->options(TaskType::options())->columns(3),
            TextInput::make('icon')->label('Icon (Heroicon name)')->placeholder('heroicon-o-sparkles')->maxLength(64),
            TextInput::make('sort_order')->label('Order')->integer()->default(0),
            Toggle::make('is_active')->label('Shown to staff')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('kind')->badge(),
                TextColumn::make('needs')->formatStateUsing(fn (string $state): string => ActivityType::NEEDS[$state] ?? $state),
                IconColumn::make('is_active')->label('Shown')->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkDelete::group()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageActivityTypes::route('/')];
    }
}
