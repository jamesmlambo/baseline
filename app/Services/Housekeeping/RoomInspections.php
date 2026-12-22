<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Enums\StaffRole;
use App\Models\Room;
use App\Models\RoomInspection;
use App\Models\RoomProblem;
use App\Models\User;
use App\Notifications\StaffAlert;
use App\Support\RoomInspectionChecklist;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Room Inspection Checklist (client, 22 Dec 2026).
 *
 * - Every item is answered OK, needs attention or not applicable, and the inspection is kept as it was.
 * - "Needs attention" opens a problem for the room, or refreshes the one already open.
 * - A problem closes when someone marks it fixed, or when a later inspection finds that item OK.
 * - The owner and managers are warned at once about urgent problems, and again while a problem stays unfixed.
 */
class RoomInspections
{
    /**
     * @param  array<string, array{result?: ?string, note?: ?string, urgent?: ?bool}>  $answers  keyed by checklist item
     */
    public function record(Room $room, User $inspector, array $answers, ?string $notes = null): RoomInspection
    {
        if (! $inspector->can('create', RoomInspection::class)) {
            throw new AuthorizationException('Only an inspector or management can inspect a room.');
        }

        if (! $room->is_active) {
            throw new InvalidArgumentException('That room is not in use.');
        }

        $results = [];

        foreach (RoomInspectionChecklist::items() as $key => $item) {
            $result = $answers[$key]['result'] ?? null;

            if (! is_string($result) || ! array_key_exists($result, RoomInspectionChecklist::RESULTS)) {
                throw new InvalidArgumentException("Mark “{$item['label']}” under {$item['section']}.");
            }

            $attention = $result === RoomInspectionChecklist::ATTENTION;
            $note = trim((string) ($answers[$key]['note'] ?? ''));
            $results[] = [
                'key' => $key,
                ...$item,
                'result' => $result,
                'note' => $attention && $note !== '' ? $note : null,
                'urgent' => $attention && (bool) ($answers[$key]['urgent'] ?? false),
            ];
        }

        /** @var list<RoomProblem> $newlyUrgent */
        $newlyUrgent = [];

        $inspection = DB::transaction(function () use ($room, $inspector, $results, $notes, &$newlyUrgent): RoomInspection {
            // One inspection of a room at a time, so a problem is never opened twice.
            Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            $inspection = RoomInspection::query()->create([
                'room_id' => $room->id,
                'inspector_id' => $inspector->id,
                'inspected_at' => now(),
                'results' => $results,
                'attention_count' => count(array_filter($results, fn (array $row): bool => $row['result'] === RoomInspectionChecklist::ATTENTION)),
                'notes' => filled($notes) ? trim((string) $notes) : null,
            ]);

            $open = RoomProblem::query()->open()->where('room_id', $room->id)->get()->keyBy('item_key');

            foreach ($results as $row) {
                /** @var RoomProblem|null $problem */
                $problem = $open->get($row['key']);

                if ($row['result'] === RoomInspectionChecklist::OK) {
                    $problem?->update(['fixed_at' => now(), 'fixed_by' => $inspector->id, 'fix_note' => 'Found OK at the next inspection.']);
                }

                if ($row['result'] !== RoomInspectionChecklist::ATTENTION) {
                    continue;
                }

                $becomesUrgent = $row['urgent'] && $problem?->is_urgent !== true;
                $seen = [
                    'last_seen_in_id' => $inspection->id,
                    'note' => $row['note'] ?? $problem?->note,
                    'is_urgent' => $row['urgent'],
                ] + ($becomesUrgent ? ['warned_at' => now()] : []);

                if ($problem !== null) {
                    $problem->update($seen);
                } else {
                    $problem = RoomProblem::query()->create($seen + [
                        'room_id' => $room->id,
                        'found_in_id' => $inspection->id,
                        'item_key' => $row['key'],
                        'section' => $row['section'],
                        'label' => $row['label'],
                        'found_at' => now(),
                    ]);
                }

                if ($becomesUrgent) {
                    $newlyUrgent[] = $problem;
                }
            }

            return $inspection;
        });

        if ($newlyUrgent !== []) {
            $this->warn(new Collection($newlyUrgent), "Urgent problem found in {$room->name}");
        }

        return $inspection;
    }

    public function markFixed(RoomProblem $problem, User $by, ?string $note = null): RoomProblem
    {
        return DB::transaction(function () use ($problem, $by, $note): RoomProblem {
            $locked = RoomProblem::query()->whereKey($problem->id)->lockForUpdate()->firstOrFail();

            if ($locked->fixed_at !== null) {
                throw new InvalidArgumentException('This was already marked as fixed.');
            }

            if (! $by->can('fix', $locked)) {
                throw new AuthorizationException('You cannot mark this as fixed.');
            }

            $locked->update(['fixed_at' => now(), 'fixed_by' => $by->id, 'fix_note' => filled($note) ? trim((string) $note) : null]);

            return $locked;
        });
    }

    /**
     * One email listing the problems not fixed in time. Each is repeated after the same number of days while it stays
     * open; urgent ones every day.
     */
    public function warnAboutUnfixed(): int
    {
        // An hour's grace, so a daily run does not skip a day because the last one ran a minute later.
        $repeatFrom = now()->subDays(RoomProblem::daysAllowed())->addHour();
        $due = RoomProblem::query()->overdue()->with('room')
            ->where(fn (Builder $query): Builder => $query
                ->whereNull('warned_at')
                ->orWhere('warned_at', '<=', $repeatFrom)
                ->orWhere(fn (Builder $urgent): Builder => $urgent->where('is_urgent', true)->where('warned_at', '<=', now()->subDay()->addHour())))
            ->orderBy('found_at')
            ->get();

        if ($due->isEmpty()) {
            return 0;
        }

        $this->warn($due, $due->count() === 1 ? 'A room problem is still not fixed' : "{$due->count()} room problems are still not fixed");
        RoomProblem::query()->whereKey($due->modelKeys())->update(['warned_at' => now()]);

        return $due->count();
    }

    /**
     * @param  Collection<int, RoomProblem>  $problems
     */
    private function warn(Collection $problems, string $subject): void
    {
        $problems->loadMissing('room');
        $lines = $problems->map(fn (RoomProblem $problem): string => "{$problem->room->name}: {$problem->label} ({$problem->section})"
            .($problem->note !== null ? ", {$problem->note}" : '')
            .', found '.$problem->found_at->setTimezone('Africa/Johannesburg')->format('j M Y'));

        Notification::send(
            User::query()->role([StaffRole::Owner->value, StaffRole::Manager->value])->where('is_active', true)->get(),
            // Marked urgent so it also reaches a manager who is off duty.
            new StaffAlert($subject, $lines->implode('; ').'.', url('/admin/room-problems'), urgent: true),
        );
    }
}
