<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MessageChannel;
use App\Support\PhoneNumbers;
use Database\Factories\GuestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Guest profile reused across bookings (BOOK-06). Email, phone and the ID or passport number are
 * encrypted at rest (the ID number is never written to the audit log); email and phone are
 * found through keyed lookup hashes of their normalised values (SEC-07).
 */
#[Fillable(['title', 'first_name', 'last_name', 'email', 'phone', 'id_number', 'country_code', 'tax_number', 'vat_number', 'is_company', 'company_name', 'company_address', 'company_contact_person', 'company_phone', 'notes', 'marketing_consent', 'marketing_consent_at', 'channel_opt_outs'])]
#[Hidden(['email_hash', 'phone_hash', 'id_number'])]
class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use HasFactory, LogsActivity;

    /** TV-05: titles the room TV may use in its greeting ("Welcome, Mr Smith"). Optional. */
    public const TITLES = ['Mr' => 'Mr', 'Mrs' => 'Mrs', 'Ms' => 'Ms', 'Miss' => 'Miss', 'Dr' => 'Dr', 'Prof' => 'Prof'];

    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'id_number' => 'encrypted',
            'is_company' => 'boolean',
            'legal_hold_at' => 'datetime',
            'anonymised_at' => 'datetime',
            'marketing_consent' => 'boolean',
            'marketing_consent_at' => 'immutable_datetime',
            'channel_opt_outs' => 'array',
        ];
    }

    /**
     * MSG-04: the guest asked not to be messaged on this channel (SMS or WhatsApp).
     */
    public function hasOptedOutOf(MessageChannel $channel): bool
    {
        return in_array($channel->value, $this->channel_opt_outs ?? [], true);
    }

    protected static function booted(): void
    {
        static::saving(function (Guest $guest): void {
            $guest->email_hash = self::lookupHash('email', $guest->email);
            $guest->phone_hash = self::lookupHash('phone', $guest->phone);
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Encrypted contact details are deliberately not copied into the audit log in clear text.
        return LogOptions::defaults()
            ->useLogName('guests')
            ->logOnly(['title', 'first_name', 'last_name', 'email_hash', 'phone_hash', 'country_code', 'is_company', 'company_name', 'marketing_consent'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public static function normaliseEmail(?string $email): ?string
    {
        $email = $email !== null ? strtolower(trim($email)) : null;

        return $email === '' ? null : $email;
    }

    /**
     * Phone numbers are stored in international (E.164) form: 082 123 4567 → +27821234567 (PHONE-01).
     * A number libphonenumber cannot confirm keeps the earlier digits-only form, so lookups of numbers
     * already on file still match.
     */
    public static function normalisePhone(?string $phone, ?string $region = PhoneNumbers::DEFAULT_REGION): ?string
    {
        if ($phone === null) {
            return null;
        }

        $valid = PhoneNumbers::normalise($phone, $region);

        if ($valid !== null) {
            return $valid;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '27'.substr($digits, 1);
        }

        return '+'.$digits;
    }

    public static function lookupHash(string $field, ?string $value): ?string
    {
        $normalised = $field === 'email' ? self::normaliseEmail($value) : self::normalisePhone($value);

        return $normalised === null ? null : hash_hmac('sha256', $field.':'.$normalised, (string) config('app.key'));
    }

    /**
     * @param  Builder<Guest>  $query
     */
    public function scopeMatchingContact(Builder $query, ?string $email, ?string $phone): void
    {
        $emailHash = self::lookupHash('email', $email);
        $phoneHash = self::lookupHash('phone', $phone);

        $query->where(function (Builder $query) use ($emailHash, $phoneHash): void {
            if ($emailHash !== null) {
                $query->orWhere('email_hash', $emailHash);
            }

            if ($phoneHash !== null) {
                $query->orWhere('phone_hash', $phoneHash);
            }

            if ($emailHash === null && $phoneHash === null) {
                $query->whereRaw('1 = 0');
            }
        });
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
