<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Filament\Forms\PhoneInput;
use App\Models\Employee;
use App\Models\User;
use App\Rules\CleanablePicture;
use App\Services\Staff\EmployeeProfiles;
use App\Support\PhoneNumbers;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * MP-08 / EMP-01: the person's own details, as on the staff website's My details. Changes go through EmployeeProfiles
 * and wait for a manager's approval, the photo too (sent as a form upload in values[photo], as on the website).
 */
final class MyDetailsScreen extends StaffAppScreen
{
    /** @var array<string, string> field => label, in the web form's order */
    private const LABELS = [
        'first_name' => 'First name',
        'middle_names' => 'Middle names (if any)',
        'surname' => 'Surname',
        'preferred_name' => 'Name you go by',
        'date_of_birth' => 'Date of birth',
        'id_number' => 'ID or passport number',
        'residential_address' => 'Physical address',
        'email' => 'Email address',
        'phone' => 'Mobile number',
        'emergency_contact_name' => 'Next of kin',
        'next_of_kin_relationship' => 'Next of kin relationship',
        'emergency_contact_phone' => 'Next of kin phone number',
    ];

    private const PHONES = ['phone', 'emergency_contact_phone'];

    public function __construct(private readonly EmployeeProfiles $profiles) {}

    public function key(): string
    {
        return 'my-profile';
    }

    public function build(User $user): StaffScreen
    {
        $employee = $user->employee()->firstOrFail();
        $pending = $employee->pending_changes ?? [];
        $missing = $employee->missingProfileDetails();

        $screen = (new StaffScreen('My details'))
            ->notice($employee->changes_submitted_at !== null
                ? 'Your last changes are waiting for a manager to approve them.'
                : 'Changes are checked by a manager before they take effect.', $employee->changes_submitted_at !== null ? 'warn' : 'info')
            ->notice($missing === [] ? 'Your profile is complete.' : 'Still needed: '.implode(', ', $missing).'.', $missing === [] ? 'good' : 'warn');

        $rows = [];
        foreach (self::LABELS as $field => $label) {
            $waiting = array_key_exists($field, $pending);
            $value = $waiting ? $pending[$field] : $employee->{$field};
            $rows[] = [
                'id' => $field,
                'title' => $label,
                'subtitle' => filled($value) ? $this->shown($field, (string) $value) : 'Not given',
                'muted' => blank($value),
                'badge' => $waiting ? ['label' => 'Waiting for approval', 'tone' => 'warn'] : null,
            ];
        }

        $rows[] = [
            'id' => 'photo',
            'title' => 'Profile photo',
            'subtitle' => match (true) {
                array_key_exists('photo', $pending) => 'New photo sent',
                $employee->hasMedia('photo') => 'Added',
                default => 'Not given',
            },
            'muted' => ! $employee->hasMedia('photo') && ! array_key_exists('photo', $pending),
            'badge' => array_key_exists('photo', $pending) ? ['label' => 'Waiting for approval', 'tone' => 'warn'] : null,
        ];

        return $screen
            ->list($rows)
            ->action('save', 'Change my details', $this->fields($employee))
            ->action('photo', $employee->hasMedia('photo') ? 'Change my photo' : 'Add my photo', [
                StaffScreen::field('photo', 'Profile photo', 'photo', required: true, help: 'A clear photo of your face. Only managers see it.'),
            ], 'secondary');
    }

    public function handle(User $user, string $action, ?string $item, array $values): string
    {
        if ($action === 'photo') {
            return $this->photo($user, $values);
        }

        if ($action !== 'save') {
            $this->refuse();
        }

        $employee = $user->employee()->firstOrFail();
        $data = $this->validate($values, [
            'first_name' => ['nullable', 'string', 'max:80'],
            'middle_names' => ['nullable', 'string', 'max:120'],
            'surname' => ['nullable', 'string', 'max:80'],
            'preferred_name' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.today('Africa/Johannesburg')->subYears(15)->toDateString()],
            'id_number' => ['nullable', 'string', 'max:32'],
            'residential_address' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'next_of_kin_relationship' => ['nullable', 'string', 'max:60'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
        ]);

        foreach (self::PHONES as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->phone($field, $data[$field], $employee->{$field});
            }
        }

        // A field the form did not send is left as it is, not cleared.
        $changes = array_intersect_key($data, array_flip(array_keys($values)));

        return $this->attempt(fn () => $this->profiles->submit($employee, $changes, null, $user), 'Sent for approval');
    }

    /**
     * The same photo rules as the website's My details upload.
     *
     * @param  array<string, mixed>  $values
     */
    private function photo(User $user, array $values): string
    {
        $data = $this->validate($values, [
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096', new CleanablePicture],
        ], ['photo.required' => 'Choose a photo first.']);

        /** @var UploadedFile $photo */
        $photo = $data['photo'];

        return $this->attempt(fn () => $this->profiles->submit($user->employee()->firstOrFail(), [], (string) $photo->getRealPath(), $user), 'Photo sent for approval');
    }

    /**
     * The form starts with what is on file, or what is already waiting for approval, as on the web.
     *
     * @return list<array<string, mixed>>
     */
    private function fields(Employee $employee): array
    {
        $current = array_merge($employee->only(Employee::SELF_SERVICE_FIELDS), array_intersect_key($employee->pending_changes ?? [], array_flip(Employee::SELF_SERVICE_FIELDS)));
        $types = ['date_of_birth' => 'date', 'residential_address' => 'textarea', 'email' => 'email', 'phone' => 'phone', 'emergency_contact_phone' => 'phone'];

        return array_map(fn (string $field): array => StaffScreen::field(
            $field,
            self::LABELS[$field],
            $types[$field] ?? 'text',
            value: $current[$field] ?? null,
            help: in_array($field, self::PHONES, true) ? 'A South African number, or start with + and the country code.' : null,
        ), array_keys(self::LABELS));
    }

    /** Same check and stored form (E.164) as the web's phone box; a number left unchanged is kept as it is. */
    private function phone(string $field, ?string $typed, ?string $onFile): ?string
    {
        if (blank($typed)) {
            return null;
        }

        $region = str_starts_with(trim($typed), '+') ? PhoneNumbers::detectRegion(trim($typed)) : PhoneNumbers::DEFAULT_REGION;

        if (trim($typed) !== $onFile && ! PhoneNumbers::isValid($typed, $region)) {
            throw ValidationException::withMessages([$field => PhoneNumbers::invalidMessage($region)]);
        }

        return PhoneInput::toStore($typed, $region, $onFile);
    }

    private function shown(string $field, string $value): string
    {
        if (in_array($field, self::PHONES, true)) {
            return PhoneNumbers::display($value, PhoneNumbers::detectRegion($value)) ?? $value;
        }

        return $value;
    }
}
