<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\AccommodationType;
use App\Models\RoomBlock;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deletes room types that have never been booked (INV-08), with their rooms, room blocks,
 * seasonal rates, ticked amenities and photos. A type that has ever been booked is kept, so
 * booking history and invoices stay intact: switch it off ("Bookable") instead.
 */
class DeleteRoomTypes
{
    /**
     * @param  iterable<AccommodationType>  $types
     * @return array{deleted: list<string>, kept: list<string>} names of the deleted and the kept types
     */
    public function handle(iterable $types, User $by): array
    {
        $result = ['deleted' => [], 'kept' => []];

        if (! $by->can('deleteAny', AccommodationType::class)) {
            throw new AuthorizationException('You cannot delete room types.');
        }

        foreach ($types as $type) {
            if (self::wasEverBooked($type)) {
                $result['kept'][] = $type->name;

                continue;
            }

            DB::transaction(function () use ($type): void {
                /** @var AccommodationType $locked */
                $locked = AccommodationType::query()->whereKey($type->id)->lockForUpdate()->firstOrFail();

                // Checked again inside the transaction: a booking may have arrived meanwhile.
                if (self::wasEverBooked($locked)) {
                    return;
                }

                $roomIds = $locked->rooms()->pluck('id');

                RoomBlock::query()->whereIn('room_id', $roomIds)->get()->each->delete();
                DB::table('room_nights')->whereIn('room_id', $roomIds)->delete();
                $locked->rooms()->get()->each->delete();
                $locked->delete();
            });

            if (AccommodationType::query()->whereKey($type->id)->exists()) {
                $result['kept'][] = $type->name;
            } else {
                $result['deleted'][] = $type->name;
            }
        }

        return $result;
    }

    /**
     * Has any booking ever used this room type or one of its rooms (including cancelled ones)?
     */
    public static function wasEverBooked(AccommodationType $type): bool
    {
        return DB::table('booking_rooms')
            ->where('accommodation_type_id', $type->id)
            ->orWhereIn('room_id', DB::table('rooms')->select('id')->where('accommodation_type_id', $type->id))
            ->exists();
    }

    /**
     * Of these types, which can be deleted.
     *
     * @param  Collection<int, AccommodationType>  $types
     * @return Collection<int, AccommodationType>
     */
    public static function deletable(Collection $types): Collection
    {
        return $types->reject(fn (AccommodationType $type): bool => self::wasEverBooked($type));
    }
}
