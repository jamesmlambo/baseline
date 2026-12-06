{{-- DASH-01: the staff home card — status and links, no sign-out button. --}}
@php
    $day = $this->rosterDay();
    $attendance = $this->attendance();
    $activity = $this->activity();
    $tasks = $this->taskCounts();
    $unread = $this->unreadMessages();
    $name = $this->employee()?->displayName() ?? auth()->user()->name;
@endphp
<x-filament-widgets::widget>
    <div class="space-y-5">
        <section class="lodge-hero p-6 sm:p-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex items-center gap-4 sm:gap-5">
                    @if ($photo = $this->employee()?->photoUrl())
                        <img src="{{ $photo }}" alt="Your photo" class="size-16 shrink-0 rounded-full object-cover ring-2 ring-[var(--lodge-gold-400)] ring-offset-2 ring-offset-transparent sm:size-20">
                    @endif
                    <div class="space-y-3">
                        <p class="lodge-hero-eyebrow">{{ $this->today()->format('l j F Y') }}</p>
                        <h2 class="lodge-hero-title">Hello, <em>{{ $name }}</em></h2>
                    </div>
                </div>

                @if ($activity)
                    <span class="lodge-pill lodge-pill-live">
                        {{ $activity->status === 'paused' ? 'Paused' : 'Working on' }}: {{ $activity->type->name }}
                    </span>
                @endif
            </div>

            <dl class="lodge-hero-figures lodge-hero-figures-5 mt-7">
                <div class="lodge-hero-figure">
                    <dd class="lodge-hero-figure-text">{{ $day === null ? '—' : ($day->isWorking() ? $day->shift->timesLabel() : $day->label()) }}</dd>
                    <dt class="lodge-hero-figure-label">Today's shift</dt>
                </div>
                <div class="lodge-hero-figure">
                    <dd class="lodge-hero-figure-text">
                        @if ($attendance && $attendance->first_in)
                            In at {{ $attendance->first_in->setTimezone('Africa/Johannesburg')->format('H:i') }}
                        @elseif ($attendance)
                            {{ $attendance->status->label() }}
                        @else
                            {{ $day?->isWorking() ? 'No clock-in yet' : '—' }}
                        @endif
                    </dd>
                    <dt class="lodge-hero-figure-label">Attendance (clock-in)</dt>
                </div>
                <div class="lodge-hero-figure">
                    <dd class="lodge-hero-figure-text">
                        @if ($activity)
                            {{ $activity->type->name }}{{ $activity->status === 'paused' ? ' (paused)' : '' }}
                        @else
                            <span class="opacity-60">Nothing recorded</span>
                        @endif
                    </dd>
                    <dt class="lodge-hero-figure-label">Doing now</dt>
                </div>
                <div class="lodge-hero-figure">
                    <dd class="lodge-hero-figure-text">
                        {{ $tasks['open'] }} to do
                        <span class="block font-sans text-xs opacity-70">{{ $tasks['in_progress'] }} in progress · {{ $tasks['done'] }} done</span>
                    </dd>
                    <dt class="lodge-hero-figure-label">Tasks today</dt>
                </div>
                <div class="lodge-hero-figure">
                    <dd class="lodge-hero-figure-text">
                        @if ($unread > 0)
                            <span class="text-[var(--lodge-gold-200)]">{{ $unread }} unread</span>
                        @else
                            No new messages
                        @endif
                    </dd>
                    <dt class="lodge-hero-figure-label">Messages</dt>
                </div>
            </dl>
        </section>

        <nav class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5" aria-label="My screens">
            @foreach ($this->links() as $link)
                <a href="{{ $link['url'] }}" class="lodge-tile">
                    <span class="lodge-tile-icon">
                        <x-filament::icon :icon="$link['icon']" />
                    </span>
                    <span class="lodge-tile-value min-w-0 flex-1 truncate text-sm">{{ $link['label'] }}</span>
                    @if ($link['badge'])
                        <span class="lodge-pill lodge-pill-danger">{{ $link['badge'] }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
    </div>
</x-filament-widgets::widget>
