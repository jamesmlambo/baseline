<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\RoomInspectionChecklist;
use Database\Factories\RoomInspectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One completed Room Inspection Checklist (client, 22 Dec 2026). Never edited afterwards: the results keep the wording
 * the inspector saw. Separate from {@see Inspection}, which scores a finished clean.
 *
 * @property list<array{key: string, section: string, label: string, result: string, note: string|null, urgent: bool}> $results
 */
#[Fillable(['room_id', 'inspector_id', 'inspected_at', 'results', 'attention_count', 'notes'])]
class RoomInspection extends Model
{
    /** @use HasFactory<RoomInspectionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'inspected_at' => 'immutable_datetime',
            'results' => 'array',
            'attention_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    /**
     * @return list<string>
     */
    public function attentionLabels(): array
    {
        return array_values(array_map(
            fn (array $row): string => "{$row['section']}: {$row['label']}",
            array_filter($this->results, fn (array $row): bool => $row['result'] === RoomInspectionChecklist::ATTENTION),
        ));
    }
}
