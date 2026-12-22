<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Actions\PaymentActions;
use App\Filament\Resources\RoomInspections\RoomInspectionResource;
use App\Filament\Resources\RoomProblems\RoomProblemResource;
use App\Models\Room;
use App\Models\RoomInspection;
use App\Models\RoomProblem;
use App\Services\Housekeeping\RoomInspections;
use App\Support\RoomInspectionChecklist as Checklist;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Room Inspection Checklist (client, 22 Dec 2026), in place of the paper form: choose a room, answer every item, save.
 * In both panels, because an inspector only has the staff site.
 *
 * @property-read Schema $form
 */
class RoomInspectionChecklist extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'phosphor-clipboard-text-duotone';

    protected static ?string $navigationLabel = 'Room Inspection Checklist';

    protected static ?string $title = 'Room Inspection Checklist';

    protected static ?string $slug = 'room-inspection-checklist';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.room-inspection-checklist';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return Filament::getCurrentPanel()?->getId() === 'staff' ? null : 'Operations';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create', RoomInspection::class) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('history')->label('Past inspections')->icon('phosphor-clock-counter-clockwise-duotone')->color('gray')->url(RoomInspectionResource::getUrl()),
            Action::make('problems')->label('Rooms needing attention')->icon('phosphor-warning-duotone')->color('gray')->url(RoomProblemResource::getUrl()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $roomChosen = fn (Get $get): bool => filled($get('room_id'));

        return $schema
            ->components([
                Form::make([
                    Section::make()->schema([
                        Select::make('room_id')
                            ->label('Room')
                            ->placeholder('Choose the room')
                            ->options(fn (): array => Room::query()->active()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->native(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (?string $state) => $this->form->fill(['room_id' => $state])),
                        Text::make(fn (Get $get): string => $this->openProblems((int) $get('room_id')))
                            ->color('danger')
                            ->visible(fn (Get $get): bool => $this->openProblems((int) $get('room_id')) !== ''),
                    ]),
                    ...array_map(
                        fn (string $section): Section => $this->section($section)->visible($roomChosen),
                        array_keys(Checklist::SECTIONS),
                    ),
                    Section::make()
                        ->schema([Textarea::make('notes')->label('Other notes (optional)')->rows(2)->maxLength(2000)])
                        ->visible($roomChosen),
                ])
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')->label('Save inspection')->icon('phosphor-check-circle-duotone')->submit('save'),
                        ])->visible($roomChosen),
                    ]),
            ])
            ->statePath('data');
    }

    /**
     * Answers every item in the section that has no answer yet as OK, so only the exceptions need a tap.
     */
    public function markRestOk(string $section): void
    {
        foreach (array_keys(Checklist::SECTIONS[$section] ?? []) as $key) {
            if (blank($this->data['answers'][$key]['result'] ?? null)) {
                $this->data['answers'][$key]['result'] = Checklist::OK;
            }
        }
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $room = Room::query()->active()->findOrFail((int) $data['room_id']);
        $inspection = null;

        PaymentActions::run(function () use ($room, $data, &$inspection): void {
            $inspection = app(RoomInspections::class)->record($room, auth()->user(), $data['answers'] ?? [], $data['notes'] ?? null);
        }, "Inspection of {$room->name} saved");

        if ($inspection !== null) {
            $this->form->fill();
        }
    }

    private function section(string $section): Section
    {
        return Section::make($section)
            ->headerActions([
                Action::make('restOk'.md5($section))
                    ->label('Mark the rest OK')
                    ->link()
                    ->action(fn () => $this->markRestOk($section)),
            ])
            ->schema(array_map(
                fn (string $key, string $label): Component => $this->item($key, $label),
                array_keys(Checklist::SECTIONS[$section]),
                Checklist::SECTIONS[$section],
            ));
    }

    private function item(string $key, string $label): Component
    {
        $needsAttention = "\$get('result') === '".Checklist::ATTENTION."'";

        return Group::make([
            ToggleButtons::make('result')
                ->label($label)
                ->options(Checklist::RESULTS)
                ->colors([Checklist::OK => 'success', Checklist::ATTENTION => 'danger', Checklist::NOT_APPLICABLE => 'gray'])
                ->inline()
                ->required()
                ->validationMessages(['required' => 'Mark this item.']),
            TextInput::make('note')->label('What is wrong?')->maxLength(500)->visibleJs($needsAttention),
            Toggle::make('urgent')->label('Urgent: warn management now')->visibleJs($needsAttention),
        ])->statePath("answers.{$key}");
    }

    private function openProblems(int $roomId): string
    {
        if ($roomId === 0) {
            return '';
        }

        $open = RoomProblem::query()->open()->where('room_id', $roomId)->orderBy('found_at')->pluck('label');

        return $open->isEmpty() ? '' : 'Not fixed since an earlier inspection: '.$open->implode(', ').'.';
    }
}
