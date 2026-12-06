{{-- DASH-02: what this site still needs set up. --}}
<x-filament-widgets::widget>
    <section class="lodge-card p-5 sm:p-6" aria-labelledby="site-setup-gaps-title">
        <div class="flex items-center gap-3">
            <x-filament::icon icon="phosphor-wrench-duotone" class="h-5 w-5 text-warning-600 dark:text-warning-400" />
            <h2 id="site-setup-gaps-title" class="text-base font-semibold text-gray-950 dark:text-white">Set-up still needed on this site</h2>
            <span class="lodge-pill">{{ count($this->gaps()) }}</span>
        </div>

        <ul class="mt-4 divide-y divide-gray-950/5 dark:divide-white/10">
            @foreach ($this->gaps() as $gap)
                <li class="flex flex-wrap items-start justify-between gap-3 py-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $gap['title'] }}</p>
                        <p class="mt-0.5 text-sm text-gray-600 dark:text-gray-400">{{ $gap['detail'] }}</p>
                    </div>
                    @if ($gap['url'])
                        <a href="{{ $gap['url'] }}" class="inline-flex items-center gap-1 text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">
                            {{ $gap['link'] }}
                            <x-filament::icon icon="phosphor-arrow-right-bold" class="h-3.5 w-3.5" />
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
</x-filament-widgets::widget>
