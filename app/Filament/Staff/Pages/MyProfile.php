<?php

declare(strict_types=1);

namespace App\Filament\Staff\Pages;

use App\Filament\Forms\PhoneInput;
use App\Models\Employee;
use App\Services\Staff\EmployeeProfiles;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * EMP-01: staff complete their own details; changes wait for a manager's approval.
 *
 * @property-read Schema $form
 */
class MyProfile extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static ?string $navigationLabel = 'My details';

    protected static ?string $title = 'My details';

    protected static ?string $slug = 'my-profile';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.staff.pages.my-profile';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->employee()->exists() ?? false;
    }

    public function mount(): void
    {
        $employee = $this->employee();
        $this->form->fill(array_merge(
            $employee->only(Employee::SELF_SERVICE_FIELDS),
            array_intersect_key($employee->pending_changes ?? [], array_flip(Employee::SELF_SERVICE_FIELDS)),
        ));
    }

    public function employee(): Employee
    {
        return auth()->user()->employee()->firstOrFail();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Text::make(fn (): string => $this->employee()->changes_submitted_at !== null
                    ? 'Your last changes are waiting for a manager to approve them.'
                    : 'Changes are checked by a manager before they take effect.'),
                Text::make(function (): string {
                    $missing = $this->employee()->missingProfileDetails();

                    return $missing === [] ? 'Your profile is complete.' : 'Still needed: '.implode(', ', $missing).'.';
                }),
                TextInput::make('first_name')->label('First name')->maxLength(80),
                TextInput::make('middle_names')->label('Middle names (if any)')->maxLength(120),
                TextInput::make('surname')->label('Surname')->maxLength(80),
                TextInput::make('preferred_name')->label('Name you go by')->maxLength(255),
                DatePicker::make('date_of_birth')->label('Date of birth')->native(false)->maxDate(today()->subYears(15))->displayFormat('j F Y'),
                TextInput::make('id_number')->label('ID or passport number')->maxLength(32),
                Textarea::make('residential_address')->label('Physical address')->rows(2)->maxLength(500),
                TextInput::make('email')->label('Email address')->email()->maxLength(190),
                PhoneInput::make('phone', whatsApp: false)->columnSpanFull(),
                Section::make('Next of kin')->columns(3)->schema([
                    TextInput::make('emergency_contact_name')->label('Name')->maxLength(255),
                    TextInput::make('next_of_kin_relationship')->label('Relationship')->placeholder('e.g. Mother, Husband')->maxLength(60),
                    PhoneInput::make('emergency_contact_phone', whatsApp: false)->columnSpanFull(),
                ]),
                // Taken with the phone's camera or chosen from its gallery; kept private and seen only by managers.
                FileUpload::make('photo')->label('Profile photo')->image()->imageEditor(false)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)
                    ->disk('local')->directory('profile-uploads')->visibility('private'),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $photo = filled($data['photo'] ?? null) ? Storage::disk('local')->path($data['photo']) : null;

        try {
            app(EmployeeProfiles::class)->submit($this->employee(), $data, $photo, auth()->user());
        } catch (Throwable $exception) {
            Notification::make()->title('Not sent')->body($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title('Sent for approval')->success()->send();
    }
}
