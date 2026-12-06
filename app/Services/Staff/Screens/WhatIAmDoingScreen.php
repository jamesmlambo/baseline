<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Models\ActivityType;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkActivity;
use App\Services\Staff\Attendance\AttendanceSummary;
use App\Services\Staff\Roster;
use App\Services\Workforce\DutyScheduler;
use App\Services\Workforce\WorkActivities;
use App\Services\Workforce\WorkdayOverview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * MP-08 / WFM-15/16: the staff website's "What I Am Doing" in the app: today's shift and clocking, the activity running
 * now (Pause, Carry on, Finish), what to start next, today's tasks and this month's attendance. Everything runs through
 * WorkActivities, so the web and the app always show the same thing.
 */
final class WhatIAmDoingScreen extends StaffAppScreen
{
    public function __construct(
        private readonly WorkActivities $activities,
        private readonly WorkdayOverview $overview,
        private readonly Roster $roster,
        private readonly AttendanceSummary $summary,
        private readonly DutyScheduler $duties,
    ) {}

    public function key(): string
    {
        return 'what-i-am-doing';
    }

    public function build(User $user): StaffScreen
    {
        $employee = $user->employee()->firstOrFail();
        $today = CarbonImmutable::today('Africa/Johannesburg');

        // WFM-21: as on the web, opening the screen makes today's tasks for this person's recurring duties.
        try {
            $this->duties->generateForEmployee($employee, $today);
        } catch (Throwable $exception) {
            report($exception);
        }

        $running = $this->activities->running($employee);
        $tasks = $this->overview->todaysTasks($user, $today);
        $month = $this->summary->forEmployee($employee, $today->startOfMonth(), $today->endOfMonth()->startOfDay());

        $screen = (new StaffScreen('What I Am Doing', 'Hello '.$employee->displayName()))
            ->notice($this->shiftLine($employee, $today), 'info');

        if ($running !== null) {
            $this->nowDoing($screen, $running);
        } else {
            $screen->list($this->startRows($employee, $today, $tasks), 'Start something', 'No activities are set up yet. Ask a manager.');
        }

        return $screen
            ->list($tasks->map(fn (Task $task): array => [
                'id' => (string) $task->getKey(),
                'title' => $task->title,
                'subtitle' => collect([
                    $task->status->label(),
                    $task->due_at ? 'by '.$task->due_at->setTimezone('Africa/Johannesburg')->format('H:i') : null,
                    $task->checklistItems() !== [] ? count($task->checklistItems()).' checks' : null,
                ])->filter()->implode(' · '),
                'icon' => 'clipboard-document-list',
                'actions' => $running === null ? [StaffScreen::button('start-task', 'Start', style: 'secondary')] : [],
            ])->all(), 'My tasks today', 'No tasks for today.')
            ->stats([
                ['label' => 'Days worked', 'value' => (string) $month['days_worked']],
                ['label' => 'Scheduled', 'value' => (string) $month['scheduled_days']],
                ['label' => 'Late', 'value' => (string) $month['late_arrivals'], 'tone' => (int) $month['late_arrivals'] > 0 ? 'warn' : null],
            ]);
    }

    public function handle(User $user, string $action, ?string $item, array $values): string
    {
        if (str_starts_with($action, 'start-type-')) {
            $type = ActivityType::query()->active()->find((int) substr($action, strlen('start-type-'))) ?? $this->refuse('That activity is not available.');

            return $this->attempt(fn () => $this->activities->start($user, $type, [
                'room_id' => filled($values['room_id'] ?? null) ? (int) $values['room_id'] : null,
                'location' => $values['location'] ?? null,
                'description' => $values['description'] ?? null,
                'task_id' => filled($values['task_id'] ?? null) ? (int) $values['task_id'] : null,
            ]), 'Started');
        }

        return match ($action) {
            'start-task' => $this->attempt(fn () => $this->activities->startFromTask($user, Task::query()->find($item) ?? $this->refuse('That task is not one of your open tasks.')), 'Started'),
            'pause' => $this->attempt(fn () => $this->activities->pause($user), 'Paused'),
            'resume' => $this->attempt(fn () => $this->activities->resume($user), 'Carrying on'),
            'finish' => $this->finish($user, $values),
            default => $this->refuse(),
        };
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function finish(User $user, array $values): string
    {
        $result = null;
        $this->attempt(function () use ($user, $values, &$result): void {
            $result = $this->activities->finish($user, filled($values['notes'] ?? null) ? mb_substr((string) $values['notes'], 0, 1000) : null);
        }, '');

        return trim('Finished: '.WorkActivity::durationLabel($result['activity']->duration_seconds).'. '.($result['message'] ?? ''));
    }

    private function nowDoing(StaffScreen $screen, WorkActivity $running): void
    {
        $paused = $running->status === WorkActivity::PAUSED;

        $screen->list([[
            'id' => (string) $running->getKey(),
            'title' => $running->type->name,
            'subtitle' => collect([$running->whereLabel(), $running->task ? 'Task: '.$running->task->title : null])->filter()->implode(' · '),
            'meta' => 'Started '.$running->started_at->setTimezone('Africa/Johannesburg')->format('H:i').' · '.WorkActivity::durationLabel($running->elapsedSeconds()),
            'badge' => $paused ? ['label' => 'Paused', 'tone' => null] : ['label' => $running->is_break ? 'On break' : 'Now doing', 'tone' => $running->is_break ? 'info' : 'good'],
            'icon' => 'play-circle',
            'highlight' => ! $paused,
        ]], 'Now doing');

        $screen
            ->action($paused ? 'resume' : 'pause', $paused ? 'Carry on' : 'Pause', style: 'secondary')
            ->action('finish', 'Finish', [StaffScreen::field('notes', 'Notes', 'textarea')]);
    }

    /**
     * One row per activity, with the form its "needs" asks for (a room, a place, a few words, or a task), as the web's
     * big buttons do. One with nothing to pick starts at once.
     *
     * @param  Collection<int, Task>  $tasks
     * @return list<array<string, mixed>>
     */
    private function startRows(Employee $employee, CarbonImmutable $today, Collection $tasks): array
    {
        $rooms = $this->overview->rooms($employee, $today);
        $roomOptions = $rooms['mine']->mapWithKeys(fn (Room $room): array => [(string) $room->id => $room->name.' (yours today)'])
            ->union($rooms['others']->mapWithKeys(fn (Room $room): array => [(string) $room->id => $room->name]))
            ->all();

        return ActivityType::query()->active()->get()->map(function (ActivityType $type) use ($roomOptions, $tasks): array {
            $fields = match ($type->needs) {
                'room' => [StaffScreen::field('room_id', 'Room', 'select', required: true, options: $roomOptions)],
                'location' => [StaffScreen::field('location', 'Where', 'text', required: true)],
                'description' => [StaffScreen::field('description', 'What are you doing?', 'text', required: true)],
                'task' => [
                    StaffScreen::field('task_id', 'Which job (optional)', 'select', options: $tasks
                        ->filter(fn (Task $task): bool => in_array($task->type->value, $type->task_types ?? [], true))
                        ->mapWithKeys(fn (Task $task): array => [(string) $task->id => $task->title])->all()),
                    StaffScreen::field('room_id', 'Room (optional)', 'select', options: $roomOptions),
                    StaffScreen::field('location', 'Or a place (if not a room)', 'text'),
                ],
                default => [],
            };

            return [
                'id' => (string) $type->id,
                'title' => $type->name,
                'icon' => $type->isBreak() ? 'sun' : 'play-circle',
                'actions' => [StaffScreen::button('start-type-'.$type->id, $fields === [] ? 'Start' : 'Start '.mb_strtolower($type->name), $fields, $fields === [] ? 'secondary' : 'primary')],
            ];
        })->all();
    }

    private function shiftLine(Employee $employee, CarbonImmutable $today): string
    {
        $day = $this->roster->dayFor($employee, $today);
        $attendance = AttendanceDay::query()->where('employee_id', $employee->id)->whereDate('work_date', $today->toDateString())->first();

        return collect([
            'Today: '.($day->isWorking() ? $day->shift->timesLabel() : $day->label()),
            $day->breakLabel(),
            'Clocking: '.($attendance?->status->label() ?? 'nothing recorded yet').($attendance?->first_in ? ', in at '.$attendance->first_in->setTimezone('Africa/Johannesburg')->format('H:i') : ''),
        ])->filter()->implode(' · ');
    }
}
