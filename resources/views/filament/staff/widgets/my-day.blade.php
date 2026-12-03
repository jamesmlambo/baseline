{{-- DASH-01: the staff home card — status and links, no sign-out button. --}}
@php
    $day = $this->rosterDay();
    $attendance = $this->attendance();
    $activity = $this->activity();
    $tasks = $this->taskCounts();
    $unread = $this->unreadMessages();
@endphp
<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-lg font-semibold">Hello, {{ $this->employee()?->displayName() ?? auth()->user()->name }}</h2>
            <p class="text-sm text-gray-500">{{ $this->today()->format('l j F Y') }}</p>
        </div>

        <dl class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-5">
            <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                <dt class="text-xs text-gray-500">Today's shift</dt>
                <dd class="mt-1 font-medium">{{ $day === null ? '—' : ($day->isWorking() ? $day->shift->timesLabel() : $day->label()) }}</dd>
            </div>
            <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                <dt class="text-xs text-gray-500">Attendance (clock-in)</dt>
                <dd class="mt-1 font-medium">
                    @if ($attendance && $attendance->first_in)
                        In at {{ $attendance->first_in->setTimezone('Africa/Johannesburg')->format('H:i') }}
                    @elseif ($attendance)
                        {{ $attendance->status->label() }}
                    @else
                        {{ $day?->isWorking() ? 'No clock-in yet' : '—' }}
                    @endif
                </dd>
            </div>
            <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                <dt class="text-xs text-gray-500">Doing now</dt>
                <dd class="mt-1 font-medium">
                    @if ($activity)
                        {{ $activity->type->name }}{{ $activity->status === 'paused' ? ' (paused)' : '' }}
                    @else
                        <span class="text-gray-400">Nothing recorded</span>
                    @endif
                </dd>
            </div>
            <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                <dt class="text-xs text-gray-500">Tasks today</dt>
                <dd class="mt-1 font-medium">{{ $tasks['open'] }} to do · {{ $tasks['in_progress'] }} in progress · {{ $tasks['done'] }} done</dd>
            </div>
            <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                <dt class="text-xs text-gray-500">Messages</dt>
                <dd class="mt-1 font-medium">
                    @if ($unread > 0)
                        <span class="text-danger-600">{{ $unread }} unread</span>
                    @else
                        No new messages
                    @endif
                </dd>
            </div>
        </dl>

        <nav class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5" aria-label="My screens">
            @foreach ($this->links() as $link)
                <a href="{{ $link['url'] }}" class="flex items-center gap-2 rounded-lg border border-gray-200 p-3 text-sm font-medium hover:bg-gray-50 dark:border-white/10 dark:hover:bg-white/5">
                    <x-filament::icon :icon="$link['icon']" class="h-5 w-5 text-primary-600" />
                    <span class="flex-1">{{ $link['label'] }}</span>
                    @if ($link['badge'])
                        <x-filament::badge color="danger" size="sm">{{ $link['badge'] }}</x-filament::badge>
                    @endif
                </a>
            @endforeach
        </nav>
    </x-filament::section>
</x-filament-widgets::widget>
