<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MailFolderRole;
use App\Enums\MailSecurity;
use Database\Factories\MailboxFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * MAIL-01: a shared mailbox the Email Centre reads and sends from (the Gmail test account now,
 * booking@nyalalodge.co.za at go-live). The username and password are encrypted and never logged or shown.
 */
#[Fillable(['name', 'address', 'imap_host', 'imap_port', 'imap_security', 'smtp_host', 'smtp_port', 'smtp_security', 'username', 'password', 'is_active', 'import_days', 'save_sent_copy', 'driver', 'signature'])]
#[Hidden(['username', 'password'])]
class Mailbox extends Model
{
    /** @use HasFactory<MailboxFactory> */
    use HasFactory, LogsActivity;

    public const DRIVER_IMAP = 'imap';

    public const DRIVER_FAKE = 'fake';

    protected function casts(): array
    {
        return [
            'imap_security' => MailSecurity::class,
            'smtp_security' => MailSecurity::class,
            'username' => 'encrypted',
            'password' => 'encrypted',
            'is_active' => 'boolean',
            'save_sent_copy' => 'boolean',
            'imap_port' => 'integer',
            'smtp_port' => 'integer',
            'import_days' => 'integer',
            'sync_failures' => 'integer',
            'last_synced_at' => 'immutable_datetime',
            'last_sync_attempt_at' => 'immutable_datetime',
            'next_sync_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Never the username or password.
        return LogOptions::defaults()
            ->useLogName('email_centre')
            ->logOnly(['name', 'address', 'imap_host', 'imap_port', 'imap_security', 'smtp_host', 'smtp_port', 'smtp_security', 'is_active', 'import_days', 'save_sent_copy', 'signature'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return HasMany<MailFolder, $this>
     */
    public function folders(): HasMany
    {
        return $this->hasMany(MailFolder::class);
    }

    /**
     * @return HasMany<MailConversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(MailConversation::class);
    }

    /**
     * @return HasMany<MailMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(MailMessage::class);
    }

    /**
     * @return HasMany<MailSyncRun, $this>
     */
    public function syncRuns(): HasMany
    {
        return $this->hasMany(MailSyncRun::class);
    }

    /**
     * @return HasMany<MailHeldMessage, $this>
     */
    public function heldMessages(): HasMany
    {
        return $this->hasMany(MailHeldMessage::class);
    }

    public function folder(MailFolderRole $role): ?MailFolder
    {
        return $this->folders->firstWhere('role', $role);
    }

    public function isGmail(): bool
    {
        return str_ends_with(strtolower($this->imap_host), 'gmail.com') || str_ends_with(strtolower($this->imap_host), 'googlemail.com');
    }
}
