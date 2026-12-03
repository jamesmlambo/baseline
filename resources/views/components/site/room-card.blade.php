@props(['type', 'price' => null, 'priceLabel' => 'from', 'priceSuffix' => 'per night', 'href' => null, 'headingLevel' => 3])
@php
    $media = $type->getFirstMedia('gallery');
@endphp
<article class="group relative flex flex-col overflow-hidden rounded-2xl border border-sand-200 bg-white shadow-[0_0_40px_-12px_rgba(0,0,0,0.12)] transition duration-300 hover:-translate-y-1 hover:shadow-[0_20px_50px_-15px_rgba(0,0,0,0.25)]">
    <div class="relative aspect-[4/3] overflow-hidden bg-gradient-to-br from-lodge-800 to-lodge-700">
        @if ($media)
            <img src="{{ $type->imageUrl('gallery', 'card') }}"
                 @if ($media->hasGeneratedConversion('card')) srcset="{{ $media->getSrcset('card') }}" sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw" @endif
                 alt="{{ $media->getCustomProperty('alt', $type->name) }}"
                 loading="lazy" decoding="async" class="size-full object-cover transition duration-700 group-hover:scale-105">
        @else
            <div class="flex size-full items-center justify-center text-sm text-white/70">Photo coming soon</div>
        @endif
        @if ($type->is_demo)
            <span class="absolute left-3 top-3"><x-site.demo-badge /></span>
        @endif
    </div>
    <div class="flex flex-1 flex-col gap-3 p-6">
        <div class="flex items-start justify-between gap-4">
            @php($headingTag = 'h'.max(2, min(6, (int) $headingLevel)))
            <{{ $headingTag }} class="font-display text-xl text-lodge-900">
                <a href="{{ $href ?? route('rooms.show', $type->slug) }}" class="after:absolute after:inset-0 focus-visible:outline-2 focus-visible:outline-lodge-700">{{ $type->name }}</a>
            </{{ $headingTag }}>
            @if ($price)
                <p class="shrink-0 text-right leading-tight">
                    <span class="block text-xs text-ink-900/60">{{ $priceLabel }}</span>
                    <span class="font-display text-xl text-gold-600">{{ $price->format() }}</span>
                    <span class="block text-xs text-ink-900/60">{{ $priceSuffix }}</span>
                </p>
            @endif
        </div>
        <p class="text-sm text-ink-900/60">Sleeps up to {{ $type->max_occupancy }}</p>
        @if ($type->summary)
            <p class="border-t border-sand-200 pt-3 text-sm leading-relaxed text-ink-900/70">{{ $type->summary }}</p>
        @endif
        <div class="mt-auto">{{ $slot }}</div>
    </div>
</article>
