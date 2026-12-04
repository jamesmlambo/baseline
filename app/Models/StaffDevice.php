<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StaffDevicePlatform;
use Database\Factories\StaffDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * MP-01: a phone, tablet or computer signed in to the staff API. It holds one revocable Sanctum token; the push
 * token is kept encrypted for later native push (fake driver until approved).
 */
#[Fillable(['user_id', 'personal_access_token_id', 'platform', 'name', 'app_version', 'os_version', 'push_token', 'last_seen_at'])]
#[Hidden(['push_token'])]
class StaffDevice extends Model
{
    /** @use HasFactory<StaffDeviceFactory> */
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return [
            'platform' => StaffDevicePlatform::class,
            'push_token' => 'encrypted',
            'last_seen_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('staff_devices')
            ->logOnly(['user_id', 'platform', 'name', 'revoked_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<PersonalAccessToken, $this>
     */
    public function token(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class, 'personal_access_token_id');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }
}
