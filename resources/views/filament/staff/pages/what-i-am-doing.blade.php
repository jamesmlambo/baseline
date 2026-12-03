@php
    $employee = $this->employee();
    $running = $this->running();
    $rosterDay = $this->rosterDay();
    $attendance = $this->attendanceToday();
    $selected = $this->selectedType();
    $tasks = $this->todaysTasks();
    $month = $this->monthSummary();
    $photo = $employee->getFirstMedia('photo');
@endphp
<x-filament-panels::page>
    {{-- Who and today's shift --}}
    <section class="flex items-center gap-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        @if ($photo)
            <img src="{{ route('staff.photo', $employee) }}" alt="" class="size-14 rounded-full object-cover">
        @else
            <span class="flex size-14 items-center justify-center rounded-full bg-primary-50 text-xl font-bold text-primary-700">{{ mb_substr($employee->displayName(), 0, 1) }}</span>
        @endif
        <div class="min-w-0">
            <p class="text-lg font-semibold">Hello {{ $employee->displayName() }}</p>
            <p class="text-sm text-gray-600 dark:text-gray-300">
                Today: {{ $rosterDay->isWorking() ? $rosterDay->shift->timesLabel() : $rosterDay->label() }}
                @if ($rosterDay->breakLabel()) · {{ $rosterDay->breakLabel() }} @endif
            </p>
            <p class="text-xs text-gray-500">
                Clocking: {{ $attendance?->status->label() ?? 'nothing recorded yet' }}
                @if ($attendance?->first_in) · in at {{ $attendance->first_in->setTimezone('Africa/Johannesburg')->format('H:i') }} @endif
            </p>
        </div>
    </section>

    {{-- What I am doing now --}}
    @if ($running)
        @php($elapsed = $running->elapsedSeconds())
        <section class="rounded-2xl p-5 shadow-sm ring-2 {{ $running->status === 'paused' ? 'bg-gray-50 ring-gray-300 dark:bg-gray-800' : ($running->is_break ? 'bg-info-50 ring-info-300 dark:bg-info-950' : 'bg-success-50 ring-success-400 dark:bg-success-950') }}"
                 x-data="{ base: {{ $elapsed }}, from: Date.now(), running: {{ $running->status === 'active' ? 'true' : 'false' }}, now: Date.now() }"
                 x-init="setInterval(() => now = Date.now(), 1000)">
            <p class="text-sm font-medium uppercase tracking-wide text-gray-600 dark:text-gray-300">{{ $running->status === 'paused' ? 'Paused' : 'Now doing' }}</p>
            <p class="mt-1 text-2xl font-bold">{{ $running->type->name }}</p>
            @if ($running->whereLabel())<p class="text-lg">{{ $running->whereLabel() }}</p>@endif
            @if ($running->task)<p class="text-sm text-gray-600 dark:text-gray-300">Task: {{ $running->task->title }}</p>@endif
            <p class="mt-2 text-sm">Started {{ $running->started_at->setTimezone('Africa/Johannesburg')->format('H:i') }} ·
                <span class="font-mono text-lg font-semibold" x-text="(() => { const s = base + (running ? Math.floor((now - from) / 1000) : 0); return String(Math.floor(s / 3600)).padStart(2, '0') + ':' + String(Math.floor(s % 3600 / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); })()"></span>
            </p>

            <div class="mt-4 grid gap-3">
                <textarea wire:model="notes" rows="2" placeholder="Notes when you finish (optional)" class="w-full rounded-xl border-gray-300 text-base dark:border-white/10 dark:bg-gray-900"></textarea>
                <div class="grid grid-cols-2 gap-3">
                    @if ($running->status === 'active')
                        <x-filament::button size="xl" color="gray" icon="heroicon-o-pause" wire:click="pause">Pause</x-filament::button>
                    @else
                        <x-filament::button size="xl" color="gray" icon="heroicon-o-play" wire:click="resume">Resume</x-filament::button>
                    @endif
                    <x-filament::button size="xl" color="success" icon="heroicon-o-check" wire:click="finish">Finish</x-filament::button>
                </div>
            </div>
        </section>
    @elseif ($selected)
        {{-- Choosing the details for the chosen activity --}}
        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex items-center justify-between">
                <p class="text-xl font-bold">{{ $selected->name }}</p>
                <x-filament::link wire:click="cancelChoice" tag="button">Change</x-filament::link>
            </div>

            @if (in_array($selected->needs, ['room', 'task'], true))
                @php($rooms = $this->rooms())
                @if ($rooms['mine']->isNotEmpty())
                    <p class="mt-4 text-sm font-medium">My rooms</p>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($rooms['mine'] as $room)
                            <button type="button" wire:click="chooseRoom({{ $room->id }})"
                                class="rounded-xl px-3 py-4 text-base font-semibold ring-1 {{ $roomId === $room->id ? 'bg-primary-600 text-white ring-primary-600' : 'bg-gray-50 ring-gray-200 dark:bg-gray-800 dark:ring-white/10' }}">{{ $room->name }}</button>
                        @endforeach
                    </div>
                @endif
                <label class="mt-4 block text-sm font-medium" for="other-room">{{ $rooms['mine']->isNotEmpty() ? 'Another room' : 'Room' }}{{ $selected->needs === 'task' ? ' (optional)' : '' }}</label>
                <select id="other-room" wire:model.live="roomId" class="mt-1 w-full rounded-xl border-gray-300 py-3 text-base dark:border-white/10 dark:bg-gray-900">
                    <option value="">Choose…</option>
                    @foreach ($rooms['mine']->concat($rooms['others']) as $room)
                        <option value="{{ $room->id }}">{{ $room->name }}</option>
                    @endforeach
                </select>
            @endif

            @if ($selected->needs === 'task')
                <label class="mt-4 block text-sm font-medium" for="task">Which job (optional)</label>
                <select id="task" wire:model="taskId" class="mt-1 w-full rounded-xl border-gray-300 py-3 text-base dark:border-white/10 dark:bg-gray-900">
                    <option value="">Not a set task</option>
                    @foreach ($tasks->filter(fn ($task) => in_array($task->type->value, $selected->task_types ?? [], true)) as $task)
                        <option value="{{ $task->id }}">{{ $task->title }}</option>
                    @endforeach
                </select>
                <label class="mt-4 block text-sm font-medium" for="task-place">Or a place (if not a room)</label>
                <input id="task-place" type="text" wire:model="location" list="known-locations" class="mt-1 w-full rounded-xl border-gray-300 py-3 text-base dark:border-white/10 dark:bg-gray-900">
            @endif

            @if ($selected->needs === 'location')
                <label class="mt-4 block text-sm font-medium" for="place">Where?</label>
                <input id="place" type="text" wire:model="location" list="known-locations" placeholder="e.g. Pool deck" class="mt-1 w-full rounded-xl border-gray-300 py-3 text-base dark:border-white/10 dark:bg-gray-900">
            @endif

            @if ($selected->needs === 'description')
                <label class="mt-4 block text-sm font-medium" for="what">What are you doing?</label>
                <input id="what" type="text" wire:model="description" maxlength="255" class="mt-1 w-full rounded-xl border-gray-300 py-3 text-base dark:border-white/10 dark:bg-gray-900">
            @endif

            <datalist id="known-locations">
                @foreach ($this->knownLocations() as $place)<option value="{{ $place }}">@endforeach
            </datalist>

            <x-filament::button class="mt-5 w-full" size="xl" icon="heroicon-o-play" wire:click="start">
                {{ $selected->isBreak() ? 'Start break' : 'Start activity' }}
            </x-filament::button>
        </section>
    @else
        <section>
            <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">No activity recorded. What are you doing now?</p>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($this->activityTypes() as $type)
                    <button type="button" wire:click="choose({{ $type->id }})"
                        class="flex min-h-24 flex-col items-center justify-center gap-2 rounded-2xl bg-white p-3 text-center text-base font-semibold shadow-sm ring-1 ring-gray-950/5 hover:ring-primary-500 dark:bg-gray-900 dark:ring-white/10">
                        @if ($type->icon)<x-filament::icon :icon="$type->icon" class="size-7 text-primary-600" />@endif
                        {{ $type->name }}
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Today's tasks --}}
    <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-semibold">My tasks today</h2>
            <x-filament::link :href="url('/staff/my-tasks')">All my tasks</x-filament::link>
        </div>
        <ul class="mt-3 divide-y divide-gray-100 dark:divide-white/5">
            @forelse ($tasks as $task)
                <li class="flex items-center justify-between gap-3 py-3">
                    <div class="min-w-0">
                        <p class="font-medium">{{ $task->title }}</p>
                        <p class="text-xs text-gray-500">{{ $task->status->label() }}@if ($task->due_at) · by {{ $task->due_at->setTimezone('Africa/Johannesburg')->format('H:i') }}@endif @if ($task->checklistItems() !== []) · {{ count($task->checklistItems()) }} checks @endif</p>
                    </div>
                    @unless ($running)
                        <x-filament::button size="lg" color="gray" wire:click="startTask({{ $task->id }})">Start</x-filament::button>
                    @endunless
                </li>
            @empty
                <li class="py-3 text-sm text-gray-500">No tasks for today.</li>
            @endforelse
        </ul>
    </section>

    {{-- This month --}}
    <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <h2 class="text-lg font-semibold">My attendance this month</h2>
        <dl class="mt-3 grid grid-cols-3 gap-3 text-center">
            <div><dt class="text-xs text-gray-500">Days worked</dt><dd class="text-2xl font-bold">{{ $month['days_worked'] }}</dd></div>
            <div><dt class="text-xs text-gray-500">Scheduled</dt><dd class="text-2xl font-bold">{{ $month['scheduled_days'] }}</dd></div>
            <div><dt class="text-xs text-gray-500">Late</dt><dd class="text-2xl font-bold">{{ $month['late_arrivals'] }}</dd></div>
        </dl>
        <x-filament::link class="mt-3" :href="url('/staff/my-attendance')">My attendance history</x-filament::link>
    </section>
</x-filament-panels::page>
