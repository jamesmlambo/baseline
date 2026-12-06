<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceDay;
use App\Models\User;

/**
 * MP-08 / WFM: the person's own clockings, newest first, as on the staff website's My attendance.
 */
final class MyAttendanceScreen extends StaffAppScreen
{
    private const DAYS_SHOWN = 31;

    public function key(): string
    {
        return 'my-attendance';
    }

    public function build(User $user): StaffScreen
    {
        $days = AttendanceDay::query()
            ->with('shift')
            ->whereBelongsTo($user->employee()->firstOrFail())
            ->orderByDesc('work_date')
            ->limit(self::DAYS_SHOWN)
            ->get();

        $minutes = (int) $days->sum('minutes_worked');

        return (new StaffScreen('My attendance', 'Your last '.self::DAYS_SHOWN.' days on record'))
            ->stats([
                ['label' => 'Hours', 'value' => sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60)],
                ['label' => 'Late', 'value' => (string) $days->where('status', AttendanceStatus::Late)->count(), 'tone' => $days->contains('status', AttendanceStatus::Late) ? 'warn' : null],
                ['label' => 'Absent', 'value' => (string) $days->where('status', AttendanceStatus::Absent)->count(), 'tone' => $days->contains('status', AttendanceStatus::Absent) ? 'urgent' : null],
            ])
            ->list($days->map(fn (AttendanceDay $day): array => [
                'id' => (string) $day->getKey(),
                'title' => $day->work_date->format('D j M'),
                'subtitle' => collect([
                    $day->shift?->name,
                    $this->time($day->first_in).' – '.$this->time($day->last_out),
                    $day->is_corrected ? 'Corrected: '.$day->correction_reason : null,
                ])->filter()->implode(' · '),
                'meta' => $day->hoursLabel(),
                'badge' => ['label' => $day->status->label(), 'tone' => $this->tone($day->status)],
                'icon' => 'finger-print',
            ])->all(), empty: 'No clockings on record yet.');
    }

    private function time(?\DateTimeInterface $at): string
    {
        return $at === null ? '—' : $at->setTimezone(new \DateTimeZone('Africa/Johannesburg'))->format('H:i');
    }

    private function tone(AttendanceStatus $status): ?string
    {
        return match ($status->color()) {
            'success' => 'good',
            'warning' => 'warn',
            'danger' => 'urgent',
            'info' => 'info',
            default => null,
        };
    }
}
