<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * MP-08: the app version of one staff panel screen, keyed by that screen's slug. Who may open it is decided by the
 * staff panel screen itself (see StaffAppFeatures); this only builds what it shows and runs its buttons, through the
 * same Actions and Services as the web.
 */
abstract class StaffAppScreen
{
    /** The staff panel slug this screen stands in for, e.g. "my-shifts". */
    abstract public function key(): string;

    abstract public function build(User $user): StaffScreen;

    /**
     * Runs one of the screen's buttons and returns the sentence to show. A business refusal throws a
     * ValidationException with the web's sentence; an unknown button is refused the same way.
     *
     * @param  array<string, mixed>  $values
     */
    public function handle(User $user, string $action, ?string $item, array $values): string
    {
        throw ValidationException::withMessages(['action' => 'That button is not available here.']);
    }
}
