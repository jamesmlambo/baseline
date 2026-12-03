@php
    $roster = $this->rosterToday();
    $activity = $this->runningActivity();
    $rooms = $this->roomsToday();
    $duties = collect($this->upcomingDuties())->groupBy(fn (array $duty): string => $duty['date']->toDateString());
    $activities = $this->recentActivities();
@endphp
<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-3">
        <x-filament::section heading="Today">
            <p class="text-sm">{{ $this->today()->format('l j F') }}</p>
            <p class="mt-1 font-medium">{{ $roster->isWorking() ? $roster->shift->timesLabel() : $roster->label() }}</p>
            @if ($roster->breakLabel())<p class="text-sm text-gray-500">{{ $roster->breakLabel() }}</p>@endif
            @if ($rooms->isNotEmpty())
                <p class="mt-2 text-sm text-gray-500">Rooms looked after today: {{ $rooms->pluck('name')->implode(', ') }}</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Doing now (recorded)">
            @if ($activity)
                <p class="font-medium">{{ $activity->type->name }}@if ($activity->whereLabel()) — {{ $activity->whereLabel() }}@endif</p>
                <p class="text-sm text-gray-500">
                    {{ $activity->status === 'paused' ? 'Paused' : 'Since '.$activity->started_at->setTimezone('Africa/Johannesburg')->format('H:i') }}
                    · {{ \App\Models\WorkActivity::durationLabel($activity->elapsedSeconds()) }} so far
                </p>
                @if ($activity->task)<p class="text-sm">Task: {{ $activity->task->title }}</p>@endif
            @else
                <p class="text-gray-400">No activity recorded</p>
            @endif
            <p class="mt-2 text-xs text-gray-500">What the person recorded themselves. It is not attendance.</p>
        </x-filament::section>

        <x-filament::section heading="Recurring duties, next 14 days">
            @forelse ($duties as $date => $items)
                <p class="mt-1 text-sm"><span class="font-medium">{{ $items->first()['date']->format('D j M') }}:</span>
                    {{ $items->map(fn (array $item): string => $item['label'].($item['time'] ? ' at '.$item['time'] : ''))->implode('; ') }}</p>
            @empty
                <p class="text-gray-400">No recurring duties on their working days.</p>
            @endforelse
            <p class="mt-2 text-xs text-gray-500">
                Change or hand these over under <a class="underline" href="{{ \App\Filament\Resources\DutyAssignments\DutyAssignmentResource::getUrl('index') }}">Duties</a>.
                Their tasks are made each morning.
            </p>
        </x-filament::section>
    </div>

    <x-filament::section heading="Tasks" description="Choose Now and overdue, Coming up, or Done and cancelled under Show. Open tasks can be edited, reassigned or cancelled; finished ones keep what was recorded and can get a note.">
        {{ $this->table }}
    </x-filament::section>

    <x-filament::section heading="Recorded activities (latest 20)" collapsible>
        @if ($activities->isEmpty())
            <p class="text-gray-400">Nothing recorded yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <caption class="sr-only">Recorded activities</caption>
                    <thead>
                        <tr class="border-b border-gray-200 text-left dark:border-white/10">
                            <th scope="col" class="p-2">Started</th>
                            <th scope="col" class="p-2">Activity</th>
                            <th scope="col" class="p-2">Where</th>
                            <th scope="col" class="p-2 text-right">Time spent</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($activities as $row)
                            <tr>
                                <td class="p-2">{{ $row->started_at->setTimezone('Africa/Johannesburg')->format('D j M H:i') }}</td>
                                <td class="p-2">{{ $row->type->name }}</td>
                                <td class="p-2">{{ $row->whereLabel() ?? '—' }}</td>
                                <td class="p-2 text-right">{{ \App\Models\WorkActivity::durationLabel($row->duration_seconds) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-500">The full list with dates and CSV is under <a class="underline" href="{{ \App\Filament\Resources\WorkActivities\WorkActivityResource::getUrl('index') }}">Activity history</a>.</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
