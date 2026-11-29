@php
    $site = app(\App\Support\SiteContent::class);
    $contact = $site->contact();
    $lodgingSchema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'LodgingBusiness',
        'name' => config('app.name'),
        'url' => route('home'),
        'telephone' => $contact['phone'],
        'email' => $contact['email'],
        'address' => $contact['address'] ? ['@type' => 'PostalAddress', 'streetAddress' => $contact['address'], 'addressCountry' => 'ZA'] : null,
        'currenciesAccepted' => 'ZAR',
        'starRating' => $site->gradingStars() ? ['@type' => 'Rating', 'ratingValue' => $site->gradingStars()] : null,
    ]);
@endphp
<x-layouts.site title="Guesthouse" :description="$tagline ?? 'Lodge@Nyala guesthouse: rooms, spa, pool, braai and VIP areas.'">
    @push('head')
        <script type="application/ld+json">{!! json_encode($lodgingSchema, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endpush

    <section class="relative overflow-hidden bg-lodge-800 text-white">
        <div class="absolute inset-0 bg-[radial-gradient(circle_at_20%_20%,rgba(234,179,8,0.25),transparent_45%),radial-gradient(circle_at_85%_70%,rgba(20,184,166,0.35),transparent_50%)]" aria-hidden="true"></div>
        <div class="relative mx-auto max-w-6xl px-4 pb-28 pt-20 sm:px-6 sm:pt-28">
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-amber-300">Guesthouse · Welkom, South Africa</p>
            <h1 class="mt-4 max-w-3xl font-display text-4xl font-semibold leading-tight sm:text-6xl">
                Welcome to {{ config('app.name') }}
            </h1>
            @if ($tagline)
                <p class="mt-6 max-w-xl text-lg text-sand-100">{{ $tagline }}</p>
            @endif
        </div>
    </section>

    <div class="relative z-10 mx-auto -mt-16 max-w-6xl px-4 sm:px-6">
        <h2 class="sr-only">Check availability</h2>
        <x-site.search-form />
    </div>


    @if ($types->isNotEmpty())
        <section class="mx-auto max-w-6xl px-4 pt-16 sm:px-6" aria-labelledby="rooms-heading">
            <div class="flex items-end justify-between gap-4">
                <h2 id="rooms-heading" class="font-display text-3xl font-semibold text-lodge-900">Our rooms</h2>
                <a href="{{ route('rooms.index') }}" class="text-sm font-semibold text-lodge-700 hover:text-lodge-900">All rooms →</a>
            </div>
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($types as $type)
                    <x-site.room-card :type="$type" :price="$fromPrices[$type->id] ?? null" />
                @endforeach
            </div>
        </section>
    @endif

    @php($leisureUrl = $site->pageUrl('services'))
    @if ($leisure->isNotEmpty() && $leisureUrl)
        <section class="mx-auto max-w-6xl px-4 pt-16 sm:px-6" aria-labelledby="leisure-heading">
            <div class="flex items-end justify-between gap-4">
                <h2 id="leisure-heading" class="font-display text-3xl font-semibold text-lodge-900">{{ $site->page('services')->title }}</h2>
                <a href="{{ $leisureUrl }}" class="text-sm font-semibold text-lodge-700 hover:text-lodge-900">All leisure →</a>
            </div>
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($leisure as $service)
                    <x-site.service-card :service="$service" :url="$leisureUrl.'#'.$service->slug" />
                @endforeach
            </div>
        </section>
    @endif

    @php($spaUrl = $site->pageUrl('spa'))
    @if ($treatments->isNotEmpty() && $spaUrl)
        <section class="mx-auto max-w-6xl px-4 pt-16 sm:px-6" aria-labelledby="spa-heading">
            <div class="flex items-end justify-between gap-4">
                <h2 id="spa-heading" class="font-display text-3xl font-semibold text-lodge-900">{{ $site->page('spa')->title }}</h2>
                <a href="{{ $spaUrl }}" class="text-sm font-semibold text-lodge-700 hover:text-lodge-900">All treatments →</a>
            </div>
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($treatments as $service)
                    <x-site.service-card :service="$service" :url="$spaUrl.'#prices-heading'" show-duration />
                @endforeach
            </div>
        </section>
    @endif

    @if ($reviews->isNotEmpty())
        <section class="mx-auto max-w-6xl px-4 pt-16 sm:px-6" aria-labelledby="reviews-heading">
            <h2 id="reviews-heading" class="font-display text-3xl font-semibold text-lodge-900">What guests say</h2>
            <p class="mt-2 text-sm text-ink-900/60">Reviews from verified stays, published with the guest's permission.</p>
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($reviews as $review)
                    <figure class="rounded-2xl bg-sand-50 p-6 ring-1 ring-sand-200">
                        <p class="text-amber-600" aria-label="{{ $review->rating }} out of 5 stars">{{ str_repeat('★', $review->rating) }}<span class="text-sand-300">{{ str_repeat('★', 5 - $review->rating) }}</span></p>
                        @if ($review->comment)
                            <blockquote class="mt-3 text-ink-900/80">“{{ $review->comment }}”</blockquote>
                        @endif
                        <figcaption class="mt-4 text-sm font-semibold text-lodge-900">{{ $review->display_name ?: 'A verified guest' }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif

    @if ($posts->isNotEmpty())
        <section class="mx-auto max-w-6xl px-4 pt-16 sm:px-6" aria-labelledby="news-heading">
            <div class="flex items-end justify-between gap-4">
                <h2 id="news-heading" class="font-display text-3xl font-semibold text-lodge-900">News &amp; events</h2>
                <a href="{{ route('news.index') }}" class="text-sm font-semibold text-lodge-700 hover:text-lodge-900">All news →</a>
            </div>
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)
                    <x-site.post-card :post="$post" />
                @endforeach
            </div>
        </section>
    @endif

    <section class="mx-auto max-w-6xl px-4 pt-16 sm:px-6" aria-labelledby="about-heading">
        <div class="grid items-center gap-8 rounded-3xl bg-lodge-900 p-8 text-white sm:p-12 lg:grid-cols-[1fr_auto]">
            <div>
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-amber-300">About {{ config('app.name') }}</p>
                <h2 id="about-heading" class="mt-3 font-display text-2xl font-semibold sm:text-3xl">Ready to stay with us?</h2>
                @if ($intro)
                    <p class="mt-4 max-w-3xl leading-relaxed text-sand-100">{{ $intro }}</p>
                @else
                    <p class="mt-2 text-sand-200">Check live availability and prices for your dates.</p>
                @endif
            </div>
            <a href="{{ route('availability') }}" class="justify-self-start rounded-full bg-amber-400 px-6 py-3 font-semibold whitespace-nowrap text-ink-900 transition hover:bg-amber-300 lg:justify-self-end">Check availability</a>
        </div>
    </section>
</x-layouts.site>
