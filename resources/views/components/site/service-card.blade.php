@props(['service', 'url', 'showDuration' => false])
{{-- A leisure facility or spa treatment on the home page: photo, name, price, and a link to its section. --}}
@php
    $photo = $service->getFirstMedia('photo') ?? $service->getFirstMedia('gallery');
    $tiers = $service->priceTiers();
@endphp
<article class="group relative flex flex-col overflow-hidden rounded-2xl border border-sand-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
    @if ($photo)
        <img src="{{ $photo->hasGeneratedConversion('card') ? $photo->getUrl('card') : $photo->getUrl() }}" alt="" loading="lazy" decoding="async"
             class="aspect-[4/3] w-full object-cover">
    @endif
    <div class="flex flex-1 flex-col gap-2 p-5">
        <h3 class="font-display text-lg font-semibold text-lodge-900 group-hover:text-lodge-700">
            <a href="{{ $url }}" class="after:absolute after:inset-0 focus-visible:outline-2 focus-visible:outline-lodge-700">{{ $service->name }}</a>
        </h3>
        @if ($showDuration)
            <p class="text-sm text-ink-900/70">{{ $service->duration_minutes }} min</p>
        @elseif ($service->restrictions)
            <p class="text-sm text-ink-900/70">{{ $service->restrictions }}</p>
        @elseif ($service->description)
            <p class="text-sm text-ink-900/70">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::before($service->description, "\n"), 90) }}</p>
        @endif
        <p class="mt-auto pt-2 text-ink-900">
            @if ($tiers !== [])
                <span class="text-sm text-ink-900/70">from</span>
                <span class="font-semibold">{{ $tiers[0]['price']->format() }}</span>
            @else
                <span class="font-semibold">{{ $service->price_cents->format() }}</span>
                <span class="text-sm text-ink-900/70">{{ $service->pricing === \App\Models\Service::PER_BOOKING ? 'per booking' : 'per person' }}</span>
            @endif
        </p>
    </div>
</article>
