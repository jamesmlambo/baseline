@php
    $rows = $this->rows();
    $isDay = $this->periodKind() === \App\Filament\Pages\AttendanceRegister::DAY;
    $dayRecords = $this->dayRecords();
    $periods = ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'];
    $hours = fn (int $minutes): string => rtrim(rtrim(number_format($minutes / 60, 1), '0'), '.');
@endphp
<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-2">
        <div class="flex gap-1" role="group" aria-label="Period">
            @foreach ($periods as $key => $label)
                <x-filament::button size="sm" :color="$this->periodKind() === $key ? 'primary' : 'gray'" wire:click="showPeriod('{{ $key }}')" :aria-pressed="$this->periodKind() === $key ? 'true' : 'false'">{{ $label }}</x-filament::button>
            @endforeach
        </div>
        <x-filament::button color="gray" size="sm" icon="heroicon-o-chevron-left" wire:click="previous">Previous {{ strtolower($periods[$this->periodKind()]) }}</x-filament::button>
        <span class="text-sm font-medium">{{ $this->periodLabel() }}</span>
        <x-filament::button color="gray" size="sm" icon="heroicon-o-chevron-right" icon-position="after" wire:click="next">Next {{ strtolower($periods[$this->periodKind()]) }}</x-filament::button>
        <x-filament::button color="gray" size="sm" wire:click="today">Today</x-filament::button>
        <label class="ms-2 text-sm">Go to
            <input type="date" wire:model.live="date" class="ms-1 rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-gray-900">
        </label>
    </div>

    <p class="text-sm text-gray-500">
        Days worked count distinct dates with verified attendance (several clockings on one day are one day). Scheduled days are never counted as worked.
        Hours are only counted where there is a real clock-in and clock-out.
    </p>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full text-sm">
            <caption class="sr-only">Attendance for {{ $this->periodLabel() }}</caption>
            <thead>
                <tr class="border-b border-gray-200 text-left dark:border-white/10">
                    <th scope="col" class="p-3">Employee</th>
                    @if ($isDay)
                        <th scope="col" class="p-3">Status</th>
                        <th scope="col" class="p-3">In / out</th>
                    @endif
                    <th scope="col" class="p-3 text-right">Scheduled</th>
                    <th scope="col" class="p-3 text-right">Worked</th>
                    <th scope="col" class="p-3 text-right">Extra days</th>
                    <th scope="col" class="p-3 text-right">Absent</th>
                    <th scope="col" class="p-3 text-right">Leave / sick</th>
                    <th scope="col" class="p-3 text-right">Late</th>
                    <th scope="col" class="p-3 text-right">Left early</th>
                    <th scope="col" class="p-3 text-right">Hours (scheduled / verified)</th>
                    <th scope="col" class="p-3 text-right">To review</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($rows as $row)
                    @php($s = $row['summary'])
                    <tr>
                        <th scope="row" class="p-3 text-left font-medium">
                            {{ $row['employee']->displayName() }}
                            <span class="block text-xs font-normal text-gray-500">{{ $row['employee']->department?->name }}</span>
                        </th>
                        @if ($isDay)
                            @php($record = $dayRecords->get($row['employee']->id))
                            <td class="p-3">{{ $record?->status->label() ?? '—' }}</td>
                            <td class="p-3">{{ $record?->first_in?->setTimezone('Africa/Johannesburg')->format('H:i') ?? '—' }} / {{ $record?->last_out?->setTimezone('Africa/Johannesburg')->format('H:i') ?? '—' }}</td>
                        @endif
                        <td class="p-3 text-right">{{ $s['scheduled_days'] }}</td>
                        <td class="p-3 text-right font-semibold">{{ $s['days_worked'] }}</td>
                        <td class="p-3 text-right">{{ $s['unscheduled_days_worked'] }}</td>
                        <td class="p-3 text-right {{ $s['days_absent'] > 0 ? 'text-danger-600' : '' }}">{{ $s['days_absent'] }}</td>
                        <td class="p-3 text-right">{{ $s['leave_days'] }} / {{ $s['sick_days'] }}</td>
                        <td class="p-3 text-right">{{ $s['late_arrivals'] }}@if ($s['late_minutes']) <span class="text-xs text-gray-500">({{ $s['late_minutes'] }} min)</span>@endif</td>
                        <td class="p-3 text-right">{{ $s['early_departures'] }}</td>
                        <td class="p-3 text-right">{{ $hours($s['scheduled_minutes']) }} / {{ $hours($s['verified_minutes']) }}@if ($s['days_without_hours']) <span class="block text-xs text-gray-500">{{ $s['days_without_hours'] }} day(s) with one clocking</span>@endif</td>
                        <td class="p-3 text-right {{ $s['missing_records'] + $s['pending_review'] > 0 ? 'text-warning-600' : '' }}">{{ $s['missing_records'] + $s['pending_review'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $isDay ? 12 : 10 }}" class="p-6 text-center text-gray-500">No employees in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
