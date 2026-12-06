<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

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

    /**
     * Runs a service call and turns its business refusals (the same ones the web shows as "Not done") into a 422 with
     * that sentence, then returns $success.
     */
    protected function attempt(callable $callback, string $success): string
    {
        try {
            $callback();
        } catch (InvalidArgumentException|AuthorizationException $refusal) {
            throw ValidationException::withMessages(['action' => $refusal->getMessage()]);
        }

        return $success;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @return array<string, mixed>
     */
    protected function validate(array $values, array $rules, array $messages = []): array
    {
        return Validator::make($values, $rules, $messages)->validate();
    }

    protected function refuse(string $message = 'That button is not available here.'): never
    {
        throw ValidationException::withMessages(['action' => $message]);
    }

    /** A Filament colour name as a screen tone. */
    protected static function tone(string $color): ?string
    {
        return match ($color) {
            'success' => 'good',
            'warning' => 'warn',
            'danger' => 'urgent',
            'info', 'primary' => 'info',
            default => null,
        };
    }
}
