{{-- WEB-01 / REC-01: the dashboard's opening panel. --}}
@php
    $figures = $this->figures();
@endphp
<x-filament-widgets::widget>
    <section class="lodge-hero p-6 sm:p-8">
        <div class="flex flex-wrap items-start justify-between gap-6">
            <div class="flex items-start gap-4 sm:gap-5">
                @if ($photo = auth()->user()->getFilamentAvatarUrl())
                    <img src="{{ $photo }}" alt="Your photo" class="size-16 shrink-0 rounded-full object-cover ring-2 ring-[var(--lodge-gold-400)] ring-offset-2 ring-offset-transparent sm:size-20">
                @endif
                <div class="space-y-3">
                    <p class="lodge-hero-eyebrow">{{ $this->now()->format('l j F') }} · Lodge@Nyala</p>
                    <h2 class="lodge-hero-title">{{ $this->greeting() }}, <em>{{ $this->firstName() }}</em></h2>
                    @if ($figures)
                        <p class="lodge-hero-text text-sm sm:text-base">{{ $this->summary($figures) }}</p>
                    @endif
                </div>
            </div>

            @if ($this->actions() !== [])
                <nav class="flex flex-wrap gap-2" aria-label="Quick actions">
                    @foreach ($this->actions() as $action)
                        <a href="{{ $action['url'] }}" class="lodge-hero-action {{ $action['primary'] ? 'lodge-hero-action-primary' : '' }}">
                            <x-filament::icon :icon="$action['icon']" />
                            {{ $action['label'] }}
                        </a>
                    @endforeach
                </nav>
            @endif
        </div>

        @if ($figures)
            <dl class="lodge-hero-figures mt-7">
                <div class="lodge-hero-figure">
                    <dd class="lodge-hero-figure-value">{{ $figures['arrivals'] }}</dd>
                    <dt class="lodge-hero-figure-label">Arrivals today</dt>
                </div>
                <div class="lodge-hero-figure">
                    <dd class="lodge-hero-figure-value">{{ $figures['departures'] }}</dd>
                    <dt class="lodge-hero-figure-label">Departures today</dt>
                </div>
                <div class="lodge-hero-figure">
                    <dd class="lodge-hero-figure-value">{{ $figures['in_house'] }}</dd>
                    <dt class="lodge-hero-figure-label">In house</dt>
                </div>
                <div class="lodge-hero-figure">
                    <dd class="lodge-hero-figure-value">{{ $figures['free_tonight'] }}</dd>
                    <dt class="lodge-hero-figure-label">Free rooms tonight{{ $figures['blocked'] > 0 ? ' · '.$figures['blocked'].' blocked' : '' }}</dt>
                </div>
            </dl>
        @endif
    </section>
</x-filament-widgets::widget>
