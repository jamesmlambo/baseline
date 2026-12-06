<?php

declare(strict_types=1);

use App\Enums\ScheduleRecurrence;
use App\Enums\StaffRole;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Staff\WorkSchedules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;

/**
 * WFM-03, one-off: the seven timetables the client supplied on 2 Dec 2026 reached Cloud only as drafts (the set-up
 * seeder never publishes), so nobody there had shifts. The client asked for them to be in use, as on the laptop:
 * each untouched supplied draft is published from today, repeating until changed. A timetable someone already
 * dated, published or replaced is left alone. Nothing happens where there are no such drafts (the laptop, tests).
 */
return new class extends Migration
{
    public function up(): void
    {
        $drafts = WorkSchedule::query()
            ->where('status', WorkSchedule::DRAFT)
            ->whereNull('effective_from')
            ->whereNull('created_by')
            ->where('name', 'like', '% — supplied timetable')
            ->orderBy('id')
            ->get();

        if ($drafts->isEmpty()) {
            return;
        }

        $publisher = User::query()
            ->where('is_active', true)
            ->role([StaffRole::Owner->value, StaffRole::Administrator->value, StaffRole::Manager->value])
            ->orderBy('id')
            ->first();

        if ($publisher === null) {
            return;
        }

        $today = CarbonImmutable::today('Africa/Johannesburg');
        $schedules = app(WorkSchedules::class);

        foreach ($drafts as $draft) {
            if (WorkSchedule::query()->where('employee_id', $draft->employee_id)->where('status', WorkSchedule::PUBLISHED)->exists()) {
                continue;
            }

            $draft->forceFill(['effective_from' => $today->toDateString(), 'recurrence' => ScheduleRecurrence::Indefinite])->save();
            $schedules->publish($draft->fresh(), $publisher, $today);
        }
    }

    public function down(): void
    {
        // Published timetables are history (attendance and shifts depend on them): they are not unpublished.
    }
};
