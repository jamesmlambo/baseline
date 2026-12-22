<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmployeeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * An employee profile (EMP-01). Linked to a login when the person uses the system. Staff can
 * propose changes to their own details; a manager approves them. No biometric data (DEC-07).
 */
#[Fillable([
    'user_id', 'department_id', 'employee_number', 'first_name', 'middle_names', 'surname', 'full_name', 'preferred_name', 'job_title',
    'date_of_birth', 'id_number', 'residential_address', 'phone', 'email', 'emergency_contact_name', 'emergency_contact_phone', 'next_of_kin_relationship', 'starts_on', 'ends_on',
    'device_person_id', 'flexible_shift_id', 'status', 'notes', 'is_demo',
])]
class Employee extends Model implements HasMedia
{
    use InteractsWithMedia, LogsActivity;

    /**
     * Fields staff may change themselves (subject to approval). Employment details (department, job title,
     * dates, status, device ID) stay with management (WFM-01).
     */
    public const SELF_SERVICE_FIELDS = [
        'first_name', 'middle_names', 'surname', 'preferred_name', 'date_of_birth', 'id_number', 'residential_address',
        'phone', 'email', 'emergency_contact_name', 'emergency_contact_phone', 'next_of_kin_relationship',
    ];

    /**
     * What a complete profile needs (WFM-01). Middle names are optional. The emergency contact is the next of kin.
     *
     * @var array<string, string>
     */
    public const PROFILE_REQUIRED = [
        'first_name' => 'First name',
        'surname' => 'Surname',
        'date_of_birth' => 'Date of birth',
        'id_number' => 'ID or passport number',
        'residential_address' => 'Physical address',
        'email' => 'Email address',
        'phone' => 'Mobile number',
        'emergency_contact_name' => 'Next of kin',
        'next_of_kin_relationship' => 'Next of kin relationship',
        'emergency_contact_phone' => 'Next of kin phone number',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'pending', 'is_demo' => false];

    protected function casts(): array
    {
        return [
            'status' => EmployeeStatus::class,
            'phone' => 'encrypted',
            'emergency_contact_name' => 'encrypted',
            'emergency_contact_phone' => 'encrypted',
            'date_of_birth' => 'encrypted',
            'residential_address' => 'encrypted',
            'id_number' => 'encrypted',
            'email' => 'encrypted',
            'next_of_kin_relationship' => 'encrypted',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'pending_changes' => 'encrypted:array',
            'changes_submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Encrypted contact fields are deliberately left out of the audit log.
        return LogOptions::defaults()
            ->useLogName('people')
            ->logOnly(['user_id', 'department_id', 'employee_number', 'first_name', 'surname', 'full_name', 'job_title', 'starts_on', 'ends_on', 'device_person_id', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photo')->useDisk(config('filesystems.default'))->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
        $this->addMediaCollection('pending_photo')->useDisk(config('filesystems.default'))->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    /**
     * WFM-01 / EMP-01: the private address of this person's photo (or of the new one waiting for approval), or null
     * when there is none. The media id is in the address, so a new photo is never shown from an old cached copy.
     */
    public function photoUrl(bool $waiting = false): ?string
    {
        $photo = $this->getFirstMedia($waiting ? 'pending_photo' : 'photo');

        return $photo === null ? null : route('staff.photo', ['employee' => $this, 'v' => $photo->id] + ($waiting ? ['waiting' => 1] : []));
    }

    public function displayName(): string
    {
        return $this->preferred_name ?: $this->full_name;
    }

    protected static function booted(): void
    {
        // The full name follows the name parts once they are known; until then it stays as entered
        // (e.g. only a first name was supplied, WFM-03).
        static::saving(function (Employee $employee): void {
            $parts = array_filter([$employee->first_name, $employee->middle_names, $employee->surname], fn (?string $part): bool => filled($part));

            if ($parts !== [] && filled($employee->first_name)) {
                $employee->full_name = trim(implode(' ', array_map('trim', $parts)));
            }
        });
    }

    /**
     * WFM-01: the details still missing for a complete profile (labels), photo included.
     *
     * @return list<string>
     */
    public function missingProfileDetails(): array
    {
        $missing = [];

        foreach (self::PROFILE_REQUIRED as $field => $label) {
            if (blank($this->{$field})) {
                $missing[] = $label;
            }
        }

        if (! $this->hasMedia('photo')) {
            $missing[] = 'Photo';
        }

        return $missing;
    }

    public function isProfileComplete(): bool
    {
        return $this->missingProfileDetails() === [];
    }

    /**
     * @param  Builder<Employee>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', EmployeeStatus::Active);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ATT-03: the shift whose rules apply on days this person comes in without a rota.
     *
     * @return BelongsTo<Shift, $this>
     */
    public function flexibleShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'flexible_shift_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasMany<RosterPattern, $this>
     */
    public function rosterPatterns(): HasMany
    {
        return $this->hasMany(RosterPattern::class);
    }

    /**
     * @return HasMany<RosterChange, $this>
     */
    public function rosterChanges(): HasMany
    {
        return $this->hasMany(RosterChange::class);
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * @return HasMany<AttendanceDay, $this>
     */
    public function attendanceDays(): HasMany
    {
        return $this->hasMany(AttendanceDay::class);
    }
}
