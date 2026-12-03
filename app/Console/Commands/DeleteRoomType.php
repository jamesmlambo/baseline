<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Inventory\DeleteRoomTypes;
use App\Enums\StaffRole;
use App\Models\AccommodationType;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Deletes one room type by its web address (slug), with its rooms, room blocks and photos, on any
 * environment (e.g. Laravel Cloud, where the dashboard is not to hand). Like the dashboard's Delete,
 * a room type that has ever been booked is kept (INV-08).
 */
class DeleteRoomType extends Command
{
    protected $signature = 'app:delete-room-type
        {slug : The room type\'s web address, e.g. standard-rooms}
        {--force : Delete without asking}';

    protected $description = 'Delete a room type that was never booked, with its rooms and photos';

    public function handle(DeleteRoomTypes $deleteRoomTypes): int
    {
        $type = AccommodationType::query()->where('slug', $this->argument('slug'))->withCount('rooms')->first();

        if ($type === null) {
            $this->info('No room type with that web address: nothing to delete.');

            return self::SUCCESS;
        }

        if (DeleteRoomTypes::wasEverBooked($type)) {
            $this->error("{$type->name} has been booked before, so it is kept. Switch it off instead.");

            return self::FAILURE;
        }

        $owner = User::role(StaffRole::Owner->value)->where('is_active', true)->orderBy('id')->first();

        if ($owner === null) {
            $this->error('No active Owner account to record the deletion against.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Delete {$type->name} and its {$type->rooms_count} room(s)? This cannot be undone.")) {
            return self::FAILURE;
        }

        $result = $deleteRoomTypes->handle([$type], $owner);

        if ($result['deleted'] === []) {
            $this->error("{$type->name} was kept.");

            return self::FAILURE;
        }

        $this->info("Deleted {$type->name} and its {$type->rooms_count} room(s).");

        return self::SUCCESS;
    }
}
