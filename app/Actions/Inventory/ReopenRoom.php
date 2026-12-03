<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\RoomBlock;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * INV-09: open a closed room again from a night onwards. From its first night (or earlier) the closure is
 * released completely; from a later night it is shortened, so the nights before stay closed as they were.
 */
class ReopenRoom
{
    public function __construct(private readonly ReleaseRoomBlock $release) {}

    public function handle(RoomBlock $block, CarbonImmutable $fromNight, User $by, ?CarbonImmutable $today = null): RoomBlock
    {
        if (! $by->can('release', $block)) {
            throw new AuthorizationException('This room cannot be reopened by you, or it is already open.');
        }

        $today ??= CarbonImmutable::today('Africa/Johannesburg');
        $fromNight = CarbonImmutable::parse($fromNight->toDateString(), 'Africa/Johannesburg');

        if ($fromNight->lessThan($today)) {
            throw new InvalidArgumentException('A room can be reopened from today or a later night.');
        }

        if ($fromNight->greaterThanOrEqualTo($block->ends_on)) {
            throw new InvalidArgumentException('The room is already open from that night.');
        }

        if ($fromNight->lessThanOrEqualTo($block->starts_on)) {
            return $this->release->handle($block, $by);
        }

        return DB::transaction(function () use ($block, $fromNight, $by): RoomBlock {
            $block->roomNights()->whereNull('released_at')->whereDate('night_date', '>=', $fromNight->toDateString())
                ->update(['released_at' => now(), 'updated_at' => now()]);
            $block->update(['ends_on' => $fromNight->toDateString()]);

            activity('inventory')->performedOn($block)->causedBy($by)->event('room_reopened')
                ->log("{$block->room->name} reopened from {$fromNight->format('j M Y')}");

            return $block;
        });
    }
}
