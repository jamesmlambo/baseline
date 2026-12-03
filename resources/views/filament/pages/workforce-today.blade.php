@php
    $rows = $this->rows();
    $counts = $this->taskCounts();
    $labels = ['present' => ['Clocked in', 'success'], 'not_in_yet' => ['Not in yet', 'warning'], 'absent' => ['Absent', 'danger'], 'leave' => ['On leave', 'info'], 'off' => ['Day off', 'gray']];
@endphp
<x-filament-panels::page>
    <div wire:poll.60s class="space-y-6">
        <div class="flex flex-wrap items-end gap-3">
            <label class="text-sm">Department
                <select wire:model.live="department" class="mt-1 block rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-gray-900">
                    <option value="">All</option>
                    @foreach ($this->departments() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </label>
            <label class="text-sm">Attendance
                <select wire:model.live="show" class="mt-1 block rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-gray-900">
                    <option value="">Everyone</option>
                    @foreach ($labels as $key => [$label])<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select>
            </label>
            <p class="text-sm text-gray-500">{{ $this->today()->format('l j F') }} · {{ $counts['open'] }} open tasks · {{ $counts['done_today'] }} done today</p>
        </div>

        <p class="text-xs text-gray-500">"Clocked in" comes from the attendance register (verified). "Doing now" is what the person recorded themselves and is not attendance.</p>

        <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <table class="w-full text-sm">
                <caption class="sr-only">Staff today</caption>
                <thead>
                    <tr class="border-b border-gray-200 text-left dark:border-white/10">
                        <th scope="col" class="p-3">Person</th>
                        <th scope="col" class="p-3">Scheduled</th>
                        <th scope="col" class="p-3">Attendance (verified)</th>
                        <th scope="col" class="p-3">Doing now (recorded)</th>
                        <th scope="col" class="p-3">Today's tasks</th>
                        <th scope="col" class="p-3 text-right">Open tasks</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @forelse ($rows as $row)
                        @php([$label, $color] = $labels[$row['status']])
                        <tr>
                            <th scope="row" class="p-3 text-left font-medium">
                                <a class="underline decoration-dotted" href="{{ \App\Filament\Resources\Employees\EmployeeResource::getUrl('work', ['record' => $row['employee']]) }}">{{ $row['employee']->displayName() }}</a>
                                <span class="block text-xs font-normal text-gray-500">{{ $row['employee']->department?->name }}</span>
                            </th>
                            <td class="p-3">{{ $row['roster']->isWorking() ? $row['roster']->shift->timesLabel() : $row['roster']->label() }}</td>
                            <td class="p-3">
                                <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
                                @if ($row['attendance']?->first_in)<span class="block text-xs text-gray-500">in {{ $row['attendance']->first_in->setTimezone('Africa/Johannesburg')->format('H:i') }}</span>@endif
                            </td>
                            <td class="p-3">
                                @if ($row['activity'])
                                    <span class="font-medium">{{ $row['activity']->type->name }}</span>
                                    @if ($row['activity']->whereLabel()) — {{ $row['activity']->whereLabel() }}@endif
                                    <span class="block text-xs text-gray-500">{{ $row['activity']->status === 'paused' ? 'Paused' : 'Since '.$row['activity']->started_at->setTimezone('Africa/Johannesburg')->format('H:i') }}</span>
                                @else
                                    <span class="text-gray-400">No activity recorded</span>
                                @endif
                            </td>
                            <td class="p-3">
                                @forelse ($row['today_tasks'] as $task)
                                    <span class="block text-sm">{{ $task->title }} —
                                        <x-filament::badge size="sm" :color="$task->already_done ? 'gray' : $task->status->color()" class="inline-flex">{{ $task->already_done ? 'Found already done' : $task->status->label() }}</x-filament::badge>
                                    </span>
                                @empty
                                    <span class="text-gray-400">None</span>
                                @endforelse
                            </td>
                            <td class="p-3 text-right">{{ $row['open_tasks'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6 text-center text-gray-500">Nobody matches.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <h2 class="font-semibold">Rooms waiting for cleaning</h2>
                <p class="mt-2 text-sm">{{ $this->roomsAwaitingCleaning()->pluck('name')->implode(', ') ?: 'None.' }}</p>
            </section>
            <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <h2 class="font-semibold">Maintenance not yet resolved</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    @forelse ($this->openMaintenance() as $task)
                        <li>{{ $task->title }} <span class="text-gray-500">· {{ $task->status->label() }}{{ $task->assignee ? ' · '.$task->assignee->name : ' · unassigned' }}</span></li>
                    @empty
                        <li class="text-gray-500">None.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-filament-panels::page>
