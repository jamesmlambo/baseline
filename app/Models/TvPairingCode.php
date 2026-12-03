<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TV-02: the short code a new TV shows for 10 minutes. Only hashes are stored. Once staff pair it, the device token
 * waits here encrypted until the TV collects it with its pairing secret, then it is wiped.
 */
#[Fillable(['public_id', 'code_hash', 'secret_hash', 'device_info', 'expires_at'])]
#[Hidden(['code_hash', 'secret_hash', 'token_ciphertext'])]
class TvPairingCode extends Model
{
    public const VALID_MINUTES = 10;

    /** Wrong codes typed by staff before a pairing code is no longer accepted. */
    public const MAX_ATTEMPTS = 5;

    protected function casts(): array
    {
        return [
            'device_info' => 'array',
            'attempts' => 'integer',
            'expires_at' => 'immutable_datetime',
            'paired_at' => 'immutable_datetime',
            'collected_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<TvDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(TvDevice::class, 'tv_device_id');
    }

    public static function hashCode(string $code): string
    {
        return hash('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? ''));
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
