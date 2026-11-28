<?php

declare(strict_types=1);

namespace App\Policies;

use App\Actions\Inventory\DeleteRoomTypes;
use App\Models\AccommodationType;
use App\Models\User;
use App\Policies\Concerns\ChecksStaffRoles;

/**
 * Room types that have never been booked can be deleted; booked ones are switched off instead,
 * so booking history and invoices stay intact (INV-08).
 */
class AccommodationTypePolicy
{
    use ChecksStaffRoles;

    public function viewAny(User $user): bool
    {
        return $this->viewsInventory($user);
    }

    public function view(User $user, AccommodationType $type): bool
    {
        return $this->viewsInventory($user);
    }

    public function create(User $user): bool
    {
        return $this->managesInventory($user);
    }

    public function update(User $user, AccommodationType $type): bool
    {
        return $this->managesInventory($user);
    }

    /**
     * INV-08: only a room type that has never been booked can be deleted; booked ones are switched off.
     */
    public function delete(User $user, AccommodationType $type): bool
    {
        return $this->managesInventory($user) && ! DeleteRoomTypes::wasEverBooked($type);
    }

    public function deleteAny(User $user): bool
    {
        return $this->managesInventory($user);
    }
}
