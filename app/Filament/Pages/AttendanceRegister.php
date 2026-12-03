<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\StaffRole;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Services\Staff\Attendance\AttendanceSummary;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * WFM-07/18: the attendance register for a day, a week (Monday to Sunday) or a month — days worked,
 * absences, leave, lateness and hours per employee — from the central AttendanceSummary service, with a
 * CSV download (Excel opens it). The day view also shows each person's first and last clocking.
 */
class AttendanceRegister extends Page
{
    public const DAY = 'day';

    public const WEEK = 'week';

    public const MONTH = 'month';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Attendance register';

    protected static ?string $slug = 'attendance-register';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.attendance-register';

    #[Url]
    public string $period = self::MONTH;

    /** Any date inside the period shown (Y-m-d). */
    #[Url]
    public ?string $date = null;

    /** Kept so older links like ?month=2027-06 still open that month. */
    #[Url]
    public ?string $month = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole([StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Administrator->value]) ?? false;
    }

    public function getTitle(): string|Htmlable
    {
        return match ($this->periodKind()) {
            self::DAY => 'Daily attendance register',
            self::WEEK => 'Weekly attendance register',
            default => 'Monthly attendance register',
        };
    }

    public function periodKind(): string
    {
        return in_array($this->period, [self::DAY, self::WEEK, self::MONTH], true) ? $this->period : self::MONTH;
    }

    public function anchor(): CarbonImmutable
    {
        if (filled($this->date)) {
            return CarbonImmutable::parse($this->date, 'Africa/Johannesburg')->startOfDay();
        }

        if (filled($this->month)) {
            return CarbonImmutable::parse($this->month.'-01', 'Africa/Johannesburg')->startOfDay();
        }

        return CarbonImmutable::today('Africa/Johannesburg');
    }

    public function periodStart(): CarbonImmutable
    {
        return match ($this->periodKind()) {
            self::DAY => $this->anchor(),
            self::WEEK => $this->anchor()->startOfWeek(CarbonImmutable::MONDAY),
            default => $this->anchor()->startOfMonth(),
        };
    }

    public function periodEnd(): CarbonImmutable
    {
        return match ($this->periodKind()) {
            self::DAY => $this->periodStart(),
            self::WEEK => $this->periodStart()->addDays(6),
            default => $this->periodStart()->endOfMonth()->startOfDay(),
        };
    }

    /** Kept for the monthly view and older callers. */
    public function monthStart(): CarbonImmutable
    {
        return $this->anchor()->startOfMonth();
    }

    public function periodLabel(): string
    {
        return match ($this->periodKind()) {
            self::DAY => $this->periodStart()->format('l j F Y'),
            self::WEEK => $this->periodStart()->format('j M').' – '.$this->periodEnd()->format('j M Y'),
            default => $this->periodStart()->format('F Y'),
        };
    }

    public function showPeriod(string $period): void
    {
        $this->period = in_array($period, [self::DAY, self::WEEK, self::MONTH], true) ? $period : self::MONTH;
        $this->date = $this->anchor()->toDateString();
        $this->month = null;
    }

    public function previous(): void
    {
        $this->move(-1);
    }

    public function next(): void
    {
        $this->move(1);
    }

    public function today(): void
    {
        $this->date = CarbonImmutable::today('Africa/Johannesburg')->toDateString();
        $this->month = null;
    }

    /** Kept for older links and buttons. */
    public function previousMonth(): void
    {
        $this->period = self::MONTH;
        $this->move(-1);
    }

    public function nextMonth(): void
    {
        $this->period = self::MONTH;
        $this->move(1);
    }

    private function move(int $steps): void
    {
        $start = $this->periodStart();

        $moved = match ($this->periodKind()) {
            self::DAY => $start->addDays($steps),
            self::WEEK => $start->addWeeks($steps),
            default => $start->addMonthsNoOverflow($steps),
        };

        $this->date = $moved->toDateString();
        $this->month = null;
    }

    /**
     * @return list<array{employee: Employee, summary: array<string, int|string>}>
     */
    public function rows(): array
    {
        return app(AttendanceSummary::class)->forPeriod($this->periodStart(), $this->periodEnd());
    }

    /**
     * For the day view: each employee's attendance record that day, keyed by employee.
     *
     * @return Collection<int, AttendanceDay>
     */
    public function dayRecords(): Collection
    {
        if ($this->periodKind() !== self::DAY) {
            return collect();
        }

        return AttendanceDay::query()->whereDate('work_date', $this->periodStart()->toDateString())->get()->keyBy('employee_id');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')
                ->label('Download CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn (): StreamedResponse => $this->csv()),
        ];
    }

    public function csv(): StreamedResponse
    {
        abort_unless(self::canAccess(), 403);
        $start = $this->periodStart();
        $end = $this->periodEnd();
        $rows = $this->rows();
        $labels = AttendanceSummary::labels();
        $name = $this->periodKind() === self::MONTH ? $start->format('Y-m') : $start->toDateString().($start->equalTo($end) ? '' : '-to-'.$end->toDateString());

        activity('attendance')->causedBy(auth()->user())->event('attendance_register_exported')
            ->withProperties(['period' => $this->periodKind(), 'from' => $start->toDateString(), 'until' => $end->toDateString(), 'month' => $start->format('Y-m')])
            ->log("Attendance register exported for {$this->periodLabel()}");

        return response()->streamDownload(function () use ($rows, $labels): void {
            $handle = fopen('php://output', 'wb');
            fputcsv($handle, ['Employee number', 'Name', 'Department', ...array_values($labels)], escape: '\\');

            foreach ($rows as $row) {
                $safe = fn (string $value): string => preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
                fputcsv($handle, [
                    $safe((string) $row['employee']->employee_number),
                    $safe($row['employee']->full_name),
                    $safe((string) $row['employee']->department?->name),
                    ...array_map(fn (string $key): string => (string) $row['summary'][$key], array_keys($labels)),
                ], escape: '\\');
            }

            fclose($handle);
        }, "attendance-register-{$name}.csv", ['Content-Type' => 'text/csv']);
    }
}
