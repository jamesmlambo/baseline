<?php

declare(strict_types=1);

namespace App\Filament\Resources\TvRequestItems;

use App\Enums\GuestRequestType;
use App\Enums\TaskType;
use App\Filament\Resources\TvRequestItems\Pages\CreateTvRequestItem;
use App\Filament\Resources\TvRequestItems\Pages\EditTvRequestItem;
use App\Filament\Resources\TvRequestItems\Pages\ListTvRequestItems;
use App\Models\TvRequestItem;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * TV-10: Smart TV → Request menu. What guests can ask for on the room TV, in which group, how many at most, which
 * kind of guest request it becomes, and whether it also makes a task. Items are switched off, never deleted.
 */
class TvRequestItemResource extends Resource
{
    protected static ?string $model = TvRequestItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = 'Smart TV';

    protected static ?string $navigationLabel = 'Request menu';

    protected static ?string $modelLabel = 'request menu item';

    protected static ?string $pluralModelLabel = 'Request menu';

    protected static ?int $navigationSort = 15;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label('Name on the TV')->required()->maxLength(80),
                TextInput::make('category')->label('Group')->required()->maxLength(40)
                    ->helperText('Items with the same group are shown together, e.g. Housekeeping or Help.'),
                Select::make('request_type')->label('Becomes a guest request of type')->options(GuestRequestType::simpleOptions())->required()->native(false),
                Select::make('task_type')->label('Also make a task')->options(collect(TaskType::cases())->mapWithKeys(fn (TaskType $type): array => [$type->value => $type->label()])->all())->placeholder('No task')->native(false)
                    ->helperText('Room cleaning and maintenance also go to the task list, assigned by the usual rules.'),
                TextInput::make('max_quantity')->label('Most a guest can ask for at once')->integer()->required()->minValue(1)->maxValue(TvRequestItem::MAX_QUANTITY)->default(1),
                TextInput::make('sort_order')->label('Order')->integer()->required()->default(100),
                Toggle::make('is_enabled')->label('Shown on the TVs')->default(true),
                Toggle::make('is_demo')->label('DEMO item (not yet confirmed by the lodge)')->default(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->searchable()
                    ->description(fn (TvRequestItem $record): ?string => $record->is_demo ? 'DEMO' : null),
                TextColumn::make('category')->label('Group'),
                TextColumn::make('request_type')->label('Request type')->formatStateUsing(fn (GuestRequestType $state): string => $state->label()),
                TextColumn::make('task_type')->label('Task')->formatStateUsing(fn (?TaskType $state): string => $state?->label() ?? '—')->placeholder('—'),
                TextColumn::make('max_quantity')->label('Up to'),
                IconColumn::make('is_enabled')->label('On TVs')->boolean(),
                TextColumn::make('sort_order')->label('Order')->sortable(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTvRequestItems::route('/'),
            'create' => CreateTvRequestItem::route('/create'),
            'edit' => EditTvRequestItem::route('/{record}/edit'),
        ];
    }
}
