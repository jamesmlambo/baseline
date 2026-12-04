<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Services\Workforce\DutyScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Throwable;

/**
 * WFM-21, MP-02: a worker's own task lists (Today, Coming up, Done), shared by the staff web page and the staff
 * API so both show exactly the same tasks.
 */
final class MyTasks
{
    public const TABS = ['today', 'upcoming', 'done'];

    public function __construct(private readonly DutyScheduler $duties) {}

    /**
     * Makes today's tasks for the person's recurring duties now, so the work is there even if the 05:00 run has
     * not happened yet. A problem is reported, never shown to the worker.
     */
    public function prepareToday(User $user): void
    {
        $employee = $user->employee()->first();

        if ($employee === null) {
            return;
        }

        try {
            $this->duties->generateForEmployee($employee, self::today());
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @return Builder<Task>
     */
    public function query(User $user, string $tab): Builder
    {
        return $this->apply(Task::query()->where('assigned_to', $user->id), $tab);
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function apply(Builder $query, string $tab): Builder
    {
        $endOfToday = self::today()->endOfDay();
        $open = array_map(fn (TaskStatus $status): string => $status->value, TaskStatus::openCases());

        return match ($tab) {
            'today' => $query->whereIn('status', $open)
                ->where(fn (Builder $due) => $due->whereNull('due_at')->orWhere('due_at', '<=', $endOfToday)),
            'upcoming' => $query->whereIn('status', $open)->where('due_at', '>', $endOfToday),
            'done' => $query->whereIn('status', [TaskStatus::Done->value, TaskStatus::Cancelled->value])->latest('updated_at'),
            default => throw new InvalidArgumentException("Unknown task list \"{$tab}\"."),
        };
    }

    /**
     * DASH-01: today's numbers for the home card.
     *
     * @return array{open: int, in_progress: int, done: int}
     */
    public function todayCounts(User $user): array
    {
        $mine = fn (): Builder => Task::query()->where('assigned_to', $user->id);

        return [
            'open' => $this->apply($mine(), 'today')->count(),
            'in_progress' => $mine()->where('status', TaskStatus::InProgress)->count(),
            'done' => $mine()->where('status', TaskStatus::Done)->where('completed_at', '>=', self::today()->startOfDay())->count(),
        ];
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::today('Africa/Johannesburg');
    }
}
