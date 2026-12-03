<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Enums\StaffRole;
use App\Models\DutyAssignment;
use App\Models\DutyTransfer;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\StaffAlert;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * WFM-11..13: handing duties over. Only management (owner, manager, administrator) can do this; staff never
 * allocate work. A hand-over covers one day, a period, or from a date onwards (no end date). Tasks already
 * generated or completed keep their assignee; only future tasks follow the new holder.
 */
class DutyHandovers
{
    public function transfer(DutyAssignment $duty, Employee $to, CarbonImmutable $from, ?CarbonImmutable $until, string $reason, User $by): DutyTransfer
    {
        $this->authorize($by);
        $this->validatePeriod($from, $until, $reason);

        $transfer = DutyTransfer::query()->create([
            'duty_assignment_id' => $duty->id,
            'employee_id' => $to->id,
            'starts_on' => $from->toDateString(),
            'ends_on' => $until?->toDateString(),
            'reason' => trim($reason),
            'created_by' => $by->id,
        ]);

        $to->user?->notify(new StaffAlert(
            "New duty: {$duty->label()}",
            "From {$from->format('D j M')}".($until !== null ? " to {$until->format('D j M')}" : ' onwards').'.',
            url('/staff/my-tasks'),
        ));

        return $transfer;
    }

    /**
     * Swap two duties between their holders for a period (e.g. Sunday/Monday laundry ↔ housekeeping).
     * Working hours are not changed.
     *
     * @return array{0: DutyTransfer, 1: DutyTransfer}
     */
    public function swap(DutyAssignment $first, DutyAssignment $second, CarbonImmutable $from, ?CarbonImmutable $until, string $reason, User $by): array
    {
        $this->authorize($by);
        $this->validatePeriod($from, $until, $reason);

        $firstHolder = $first->holderOn($from);
        $secondHolder = $second->holderOn($from);

        if ($firstHolder === null || $secondHolder === null) {
            throw new InvalidArgumentException('Both duties need someone holding them on the start date before they can be swapped.');
        }

        if ($firstHolder->is($secondHolder)) {
            throw new InvalidArgumentException('Both duties are held by the same person, so there is nothing to swap.');
        }

        return DB::transaction(fn (): array => [
            $this->transfer($first, $secondHolder, $from, $until, $reason, $by),
            $this->transfer($second, $firstHolder, $from, $until, $reason, $by),
        ]);
    }

    private function validatePeriod(CarbonImmutable $from, ?CarbonImmutable $until, string $reason): void
    {
        if ($until !== null && $until->lessThan($from)) {
            throw new InvalidArgumentException('The last day must be on or after the first day.');
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException('Give a short reason for the hand-over.');
        }
    }

    private function authorize(User $by): void
    {
        if (! $by->is_active || ! $by->hasAnyRole([StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Administrator->value])) {
            throw new AuthorizationException('Only management can hand duties over.');
        }
    }
}
