<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\BreakfastMenu;
use Database\Factories\BreakfastOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A guest's custom breakfast for one morning (client, 22 Dec 2026): a plate per guest from {@see BreakfastMenu},
 * plus exclusions or special requests. Sent from the breakfast link (WhatsApp), the guest portal or the room TV.
 */
#[Fillable(['booking_id', 'served_on', 'plates', 'notes', 'source', 'submitted_at'])]
class BreakfastOrder extends Model
{
    /** @use HasFactory<BreakfastOrderFactory> */
    use HasFactory;

    use LogsActivity;

    public const SOURCE_LINK = 'link';

    public const SOURCE_PORTAL = 'portal';

    public const SOURCE_TV = 'tv';

    public const SOURCES = [self::SOURCE_LINK, self::SOURCE_PORTAL, self::SOURCE_TV];

    protected function casts(): array
    {
        return [
            'served_on' => 'immutable_date',
            'plates' => 'array',
            'submitted_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('breakfast')->logOnly(['served_on', 'plates', 'notes'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return list<string>
     */
    public function plateSummaries(): array
    {
        return array_values(array_map(fn (array $plate): string => BreakfastMenu::summary($plate), $this->plates ?? []));
    }
}
