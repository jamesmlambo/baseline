@props(['title', 'summary' => null, 'image' => null, 'eyebrow' => null, 'demo' => false])
{{-- Inner-page banner: a shaded photo (the page's own, else the pool deck) with a centred title and a "Home / page" trail. --}}
<section class="relative overflow-hidden bg-lodge-900 text-white">
    <img src="{{ $image ?? asset('images/home-hero-small.webp') }}" alt="" class="absolute inset-0 size-full object-cover" fetchpriority="high">
    <div class="absolute inset-0 bg-lodge-900/75" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-4xl px-4 py-16 text-center sm:px-6 sm:py-24">
        @if ($eyebrow)
            <p class="eyebrow-lines text-gold-300 before:bg-gold-300 after:bg-gold-300">{{ $eyebrow }}</p>
        @endif
        <h1 class="mt-3 flex flex-wrap items-center justify-center gap-3 font-display text-3xl tracking-wide sm:text-5xl">
            {{ $title }}
            @if ($demo) <x-site.demo-badge class="text-xs" /> @endif
        </h1>
        <nav aria-label="Breadcrumb" class="mt-4 text-sm text-sand-200">
            <a href="{{ route('home') }}" class="hover:text-gold-300">Home</a>
            <span class="mx-2 text-gold-400" aria-hidden="true">/</span>
            <span aria-current="page">{{ \Illuminate\Support\Str::limit($title, 40) }}</span>
        </nav>
        @if ($summary)
            <p class="mx-auto mt-5 max-w-2xl text-lg text-sand-100">{{ $summary }}</p>
        @endif
        {{ $slot }}
    </div>
</section>
