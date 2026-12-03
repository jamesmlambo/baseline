<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One email the system sent, for the admin Emails section. Recipients and contents are encrypted
 * (personal data). Password-reset and sign-in emails are listed without their contents, so their
 * one-time links are never stored.
 */
#[Fillable(['kind', 'mailable', 'subject', 'recipients', 'cc', 'html_body', 'text_body', 'attachments', 'related_type', 'related_id', 'sent_by', 'sent_at'])]
class SentEmail extends Model
{
    public const KINDS = [
        'invoice' => 'Invoice',
        'quotation' => 'Quotation',
        'booking_received' => 'Booking received',
        'booking_confirmed' => 'Booking confirmed',
        'daily_report' => 'Daily report',
        'enquiry' => 'Website enquiry',
        'reception_booking' => 'New booking (to reception)',
        'portal' => 'Guest portal (code or link)',
        'staff_alert' => 'Staff alert',
        'account' => 'Account (sign-in, password)',
        'email_centre' => 'Email Centre',
        'other' => 'Other',
    ];

    protected function casts(): array
    {
        return [
            'recipients' => 'encrypted',
            'cc' => 'encrypted',
            'html_body' => 'encrypted',
            'text_body' => 'encrypted',
            'attachments' => 'array',
            'sent_at' => 'immutable_datetime',
        ];
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? self::KINDS['other'];
    }

    public function hasContent(): bool
    {
        return filled($this->html_body) || filled($this->text_body);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
