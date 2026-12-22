<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employees;

use App\Enums\EmployeeStatus;
use App\Enums\StaffRole;
use App\Filament\Actions\PaymentActions;
use App\Filament\Forms\PhoneInput;
use App\Filament\Resources\Employees\Pages\EmployeeWork;
use App\Filament\Resources\Employees\Pages\ManageEmployees;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\Staff\Attendance\PunchRecorder;
use App\Services\Staff\EmployeeProfiles;
use App\Services\Staff\StaffAccounts;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Employee profiles (EMP-01). The owner and managers only (EMP-03).
 */
class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = 'phosphor-identification-card-duotone';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?int $navigationSort = 10;

    public static function getNavigationBadge(): ?string
    {
        $waiting = Employee::query()->where(fn (Builder $query) => $query->where('status', EmployeeStatus::Pending)->orWhereNotNull('changes_submitted_at'))->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Profiles waiting for approval';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Employee')->columns(2)->schema([
                TextInput::make('full_name')->required()->maxLength(255)
                    ->helperText('Filled in from first name, middle names and surname once those are known.'),
                TextInput::make('preferred_name')->maxLength(255),
                TextInput::make('first_name')->maxLength(80),
                TextInput::make('middle_names')->maxLength(120),
                TextInput::make('surname')->maxLength(80),
                TextInput::make('employee_number')->maxLength(32)->unique(ignoreRecord: true),
                TextInput::make('job_title')->maxLength(255),
                Select::make('department_id')->label('Department')->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all())->searchable(),
                Select::make('user_id')->label('Login account')
                    ->options(fn (?Employee $record): array => User::query()
                        ->where(fn (Builder $query) => $query->whereDoesntHave('employee')->when($record?->user_id, fn (Builder $inner) => $inner->orWhere('id', $record->user_id)))
                        ->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->helperText('Lets them see their own shifts, leave and attendance in /staff.'),
                DatePicker::make('starts_on'),
                DatePicker::make('ends_on')->afterOrEqual('starts_on'),
                Select::make('status')->options(EmployeeStatus::options())->default(EmployeeStatus::Pending->value)->required(),
                SpatieMediaLibraryFileUpload::make('photo')->collection('photo')->disk(config('filesystems.default'))->image()->maxSize(4096),
            ]),
            Section::make('Personal and contact details (encrypted)')->columns(2)->schema([
                DatePicker::make('date_of_birth')->native(false)->displayFormat('j F Y'),
                TextInput::make('id_number')->label('ID or passport number')->maxLength(32),
                Textarea::make('residential_address')->label('Physical address')->rows(2)->maxLength(500),
                TextInput::make('email')->label('Email address')->email()->maxLength(190),
                PhoneInput::make('phone')->columnSpanFull(),
                TextInput::make('emergency_contact_name')->label('Next of kin')->maxLength(255),
                TextInput::make('next_of_kin_relationship')->label('Next of kin relationship')->maxLength(60),
                PhoneInput::make('emergency_contact_phone', 'Next of kin phone number')->columnSpanFull(),
            ]),
            Section::make('Clocking')->schema([
                TextInput::make('device_person_id')->label('ID on the clock terminal')
                    ->helperText('The person / employee number used on the Hikvision terminal or in CSV exports. Earlier unmatched punches are linked when you save.')
                    ->maxLength(64)
                    ->unique(ignoreRecord: true),
                Select::make('flexible_shift_id')->label('Works changing days on this shift (no rota)')
                    ->relationship('flexibleShift', 'name', fn (Builder $query) => $query->where('is_active', true))
                    ->helperText('For staff whose days change. On a day they are not on the rota, their clock-in and clock-out are recorded against this shift\'s times; a day they do not come is off duty, never absent.'),
                Textarea::make('notes')->rows(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['department', 'user']))
            ->defaultSort('full_name')
            ->columns([
                TextColumn::make('full_name')->label('Name')->searchable()->description(fn (Employee $record): ?string => $record->job_title),
                TextColumn::make('department.name')->label('Department')->placeholder('—'),
                TextColumn::make('user.email')->label('Login')->placeholder('No login'),
                TextColumn::make('device_person_id')->label('Clock ID')->placeholder('—'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (EmployeeStatus $state): string => $state->label())
                    ->color(fn (EmployeeStatus $state): string => $state->color()),
                TextColumn::make('changes_submitted_at')->label('Changes to approve')->since()->placeholder('—')->color('warning'),
                TextColumn::make('profile')->label('Profile')
                    ->state(fn (Employee $record): string => $record->isProfileComplete() ? 'Complete' : count($record->missingProfileDetails()).' missing')
                    ->tooltip(fn (Employee $record): ?string => $record->isProfileComplete() ? null : implode(', ', $record->missingProfileDetails()))
                    ->badge()
                    ->color(fn (Employee $record): string => $record->isProfileComplete() ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')->options(EmployeeStatus::options()),
                SelectFilter::make('department_id')->label('Department')->relationship('department', 'name'),
            ])
            ->recordActions([
                Action::make('work')
                    ->label('Work')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->color('gray')
                    ->authorize(fn (Employee $record): bool => auth()->user()->can('view', $record))
                    ->url(fn (Employee $record): string => static::getUrl('work', ['record' => $record])),
                Action::make('review')
                    ->label('Review')
                    ->icon('heroicon-o-check-badge')
                    ->color('warning')
                    ->visible(fn (Employee $record): bool => $record->status === EmployeeStatus::Pending || $record->changes_submitted_at !== null)
                    ->authorize(fn (Employee $record): bool => auth()->user()->can('update', $record))
                    ->modalHeading(fn (Employee $record): string => 'Approve '.$record->displayName())
                    ->modalDescription('Check every change below before approving. Nothing changes until you approve.')
                    ->schema(fn (Employee $record): array => [
                        ViewEntry::make('changes')->label('Changes the employee asked for')
                            ->view('filament.employees.pending-changes')
                            ->state(app(EmployeeProfiles::class)->pendingComparison($record)),
                    ])
                    ->modalSubmitActionLabel('Approve')
                    ->action(fn (Employee $record) => PaymentActions::run(fn () => app(EmployeeProfiles::class)->approve($record, auth()->user()), 'Approved')),
                Action::make('rejectChanges')
                    ->label('Don\'t accept changes')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->visible(fn (Employee $record): bool => $record->changes_submitted_at !== null)
                    ->authorize(fn (Employee $record): bool => auth()->user()->can('update', $record))
                    ->schema([Textarea::make('reason')->label('Tell them why')->required()->rows(2)])
                    ->action(fn (Employee $record, array $data) => PaymentActions::run(fn () => app(EmployeeProfiles::class)->reject($record, $data['reason'], auth()->user()), 'Changes not accepted')),
                Action::make('invite')
                    ->label('Invite to sign in')
                    ->icon('heroicon-o-envelope')
                    ->visible(fn (Employee $record): bool => $record->user_id === null)
                    ->authorize(fn (Employee $record): bool => auth()->user()->can('update', $record))
                    ->modalDescription('Creates their login and emails them a link to choose their own password. Nobody else ever sees or sets it.')
                    ->schema([
                        TextInput::make('email')->label('Their email address')->email()->required()->unique('users', 'email', ignoreRecord: false)->validationMessages(['unique' => 'That email address already belongs to another login.'])->maxLength(190),
                        Select::make('role')->label('What they do in the system')->options(StaffAccounts::roleOptions())->required(),
                    ])
                    ->modalSubmitActionLabel('Send invitation')
                    ->action(fn (Employee $record, array $data) => PaymentActions::run(
                        fn () => app(StaffAccounts::class)->invite($record, $data['email'], StaffRole::from($data['role']), auth()->user()),
                        'Invitation sent',
                    )),
                EditAction::make()
                    ->after(fn (Employee $record) => app(PunchRecorder::class)->linkUnmatched($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageEmployees::route('/'),
            'work' => EmployeeWork::route('/{record}/work'),
        ];
    }
}
