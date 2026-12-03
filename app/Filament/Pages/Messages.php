<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Staff\Pages\Messages as StaffMessagesPage;
use UnitEnum;

/**
 * MSG-07: the same private staff messages inside the management panel, so managers and reception do not have
 * to switch panels. Its own address and name: "Messages" in this panel is the log of messages sent to guests.
 */
class Messages extends StaffMessagesPage
{
    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Staff messages';

    protected static ?string $title = 'Staff messages';

    protected static ?string $slug = 'staff-messages';

    protected static ?int $navigationSort = 1;
}
