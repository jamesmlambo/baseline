@props(['service', 'url', 'showDuration' => false, 'number' => null])
{{-- A leisure facility or spa treatment on the home page: photo, name, price, and a link to its section. --}}
@php
    $photo = $service->getFirstMedia('photo') ?? $service->getFirstMedia('gallery');
    $tiers = $service->priceTiers();
@endphp
<article class="group relative flex flex-col overflow-hidden rounded-2xl bg-white shadow-[0_0_50px_-10px_rgba(0,0,0,0.12)] transition duration-300 hover:-translate-y-1 hover:shadow-[0_20px_50px_-15px_rgba(0,0,0,0.25)]">
    @if ($photo)
        <div class="overflow-hidden">
            <img src="{{ $photo->hasGeneratedConversion('card') ? $photo->getUrl('card') : $photo->getUrl() }}" alt="" loading="lazy" decoding="async"
                 class="aspect-[4/3] w-full object-cover transition duration-700 group-hover:scale-105">
        </div>
    @endif
    <div class="relative flex flex-1 flex-col gap-2 p-6">
        @if ($number)
            <span class="pointer-events-none absolute right-5 top-3 font-display text-5xl leading-none text-ink-900/[0.06]" aria-hidden="true">{{ str_pad((string) $number, 2, '0', STR_PAD_LEFT) }}</span>
        @endif
        <p class="font-display text-2xl text-gold-600">
            @if ($tiers !== [])
                <span class="text-sm text-ink-900/60">from</span>
                {{ $tiers[0]['price']->format() }}
            @else
                {{ $service->price_cents->format() }}
                <span class="text-sm text-ink-900/60">{{ $service->pricing === \App\Models\Service::PER_BOOKING ? 'per booking' : 'per person' }}</span>
            @endif
        </p>
        <h3 class="font-display text-lg text-lodge-900 transition group-hover:text-gold-600">
            <a href="{{ $url }}" class="after:absolute after:inset-0 focus-visible:outline-2 focus-visible:outline-lodge-700">{{ $service->name }}</a>
        </h3>
        @if ($showDuration)
            <p class="text-sm text-ink-900/70">{{ $service->duration_minutes }} min</p>
        @elseif ($service->restrictions)
            <p class="text-sm text-ink-900/70">{{ $service->restrictions }}</p>
        @elseif ($service->description)
            <p class="text-sm text-ink-900/70">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::before($service->description, "\n"), 90) }}</p>
        @endif
        <p class="mt-auto flex items-center gap-1 border-t border-sand-200 pt-4 text-xs font-bold tracking-widest text-lodge-900 uppercase">
            Read more @svg('phosphor-arrow-right', 'size-4 transition group-hover:translate-x-1')
        </p>
    </div>
</article>
