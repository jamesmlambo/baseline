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
    <section class="flex items-center gap-4 lodge-card p-5">
        @if ($photo)
            <img src="{{ route('staff.photo', $employee) }}" alt="" class="size-14 rounded-full object-cover ring-2 ring-[var(--lodge-gold-400)] ring-offset-2 dark:ring-offset-gray-900">
        @else
            <span class="flex size-14 items-center justify-center rounded-full bg-primary-50 font-serif text-2xl text-primary-700 ring-2 ring-[var(--lodge-gold-400)] ring-offset-2 dark:bg-white/10 dark:text-[var(--lodge-gold-200)] dark:ring-offset-gray-900">{{ mb_substr($employee->displayName(), 0, 1) }}</span>
        @endif
        <div class="min-w-0">
            <p class="font-serif text-2xl">Hello, <em class="text-primary-700 dark:text-[var(--lodge-gold-200)]">{{ $employee->displayName() }}</em></p>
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
        <section class="{{ $running->status === 'paused' ? 'lodge-card' : 'lodge-hero' }} p-6 sm:p-8"
                 x-data="{ base: {{ $elapsed }}, from: Date.now(), running: {{ $running->status === 'active' ? 'true' : 'false' }}, now: Date.now() }"
                 x-init="setInterval(() => now = Date.now(), 1000)">
            <p>@if ($running->status === 'paused')<span class="lodge-pill bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">Paused</span>@else<span class="lodge-pill lodge-pill-live">{{ $running->is_break ? 'On break' : 'Now doing' }}</span>@endif</p>
            <p class="lodge-hero-title mt-3">{{ $running->type->name }}</p>
            @if ($running->whereLabel())<p class="mt-1 text-lg opacity-80">{{ $running->whereLabel() }}</p>@endif
            @if ($running->task)<p class="text-sm opacity-70">Task: {{ $running->task->title }}</p>@endif
            <p class="mt-4 flex flex-wrap items-baseline gap-x-3 text-sm opacity-90">Started {{ $running->started_at->setTimezone('Africa/Johannesburg')->format('H:i') }} ·
                <span class="font-serif text-4xl tabular-nums tracking-tight" x-text="(() => { const s = base + (running ? Math.floor((now - from) / 1000) : 0); return String(Math.floor(s / 3600)).padStart(2, '0') + ':' + String(Math.floor(s % 3600 / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); })()"></span>
            </p>

            <div class="mt-4 grid gap-3">
                <textarea wire:model="notes" rows="2" placeholder="Notes when you finish (optional)" class="w-full rounded-xl border-0 bg-white/90 text-base text-gray-900 ring-1 ring-black/10 placeholder:text-gray-500 focus:ring-2 focus:ring-[var(--lodge-gold-400)] dark:bg-white/10 dark:text-white"></textarea>
                <div class="grid grid-cols-2 gap-3">
                    @if ($running->status === 'active')
                        <x-filament::button size="xl" color="gray" icon="phosphor-pause-duotone" wire:click="pause">Pause</x-filament::button>
                    @else
                        <x-filament::button size="xl" color="gray" icon="phosphor-play-duotone" wire:click="resume">Resume</x-filament::button>
                    @endif
                    <x-filament::button size="xl" color="success" icon="phosphor-check-bold" wire:click="finish">Finish</x-filament::button>
                </div>
            </div>
        </section>
    @elseif ($selected)
        {{-- Choosing the details for the chosen activity --}}
        <section class="lodge-card p-5 sm:p-6">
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

            <x-filament::button class="mt-5 w-full" size="xl" icon="phosphor-play-duotone" wire:click="start">
                {{ $selected->isBreak() ? 'Start break' : 'Start activity' }}
            </x-filament::button>
        </section>
    @else
        <section>
            <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">No activity recorded. What are you doing now?</p>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($this->activityTypes() as $type)
                    <button type="button" wire:click="choose({{ $type->id }})"
                        class="lodge-tile min-h-28 flex-col justify-center text-center text-base font-semibold hover:-translate-y-0.5">
                        @if ($type->icon)<span class="lodge-tile-icon"><x-filament::icon :icon="$type->icon" /></span>@endif
                        {{ $type->name }}
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Today's tasks --}}
    <section class="lodge-card p-5">
        <div class="flex items-center justify-between">
            <h2 class="font-serif text-xl">My tasks today</h2>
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
    <section class="lodge-card p-5">
        <h2 class="font-serif text-xl">My attendance this month</h2>
        <dl class="mt-4 grid grid-cols-3 gap-3">
            <div class="lodge-tile flex-col items-start gap-1"><dt class="lodge-tile-label">Days worked</dt><dd class="font-serif text-3xl tabular-nums">{{ $month['days_worked'] }}</dd></div>
            <div class="lodge-tile flex-col items-start gap-1"><dt class="lodge-tile-label">Scheduled</dt><dd class="font-serif text-3xl tabular-nums">{{ $month['scheduled_days'] }}</dd></div>
            <div class="lodge-tile flex-col items-start gap-1"><dt class="lodge-tile-label">Late</dt><dd class="font-serif text-3xl tabular-nums">{{ $month['late_arrivals'] }}</dd></div>
        </dl>
        <x-filament::link class="mt-3" :href="url('/staff/my-attendance')">My attendance history</x-filament::link>
    </section>
</x-filament-panels::page>
