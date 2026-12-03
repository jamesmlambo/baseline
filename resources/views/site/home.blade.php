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

    // Sections alternate between white and cream bands, whichever of them have content.
    $bandIndex = 0;
    $nextBand = function () use (&$bandIndex): string {
        return $bandIndex++ % 2 === 0 ? 'bg-white' : 'bg-sand-50';
    };

    $leisureUrl = $site->pageUrl('services');
    $spaUrl = $site->pageUrl('spa');
    $aboutPhoto = $leisure->first()?->getFirstMedia('photo') ?? $types->first()?->getFirstMedia('gallery');
@endphp
<x-layouts.site title="Guesthouse" :description="$tagline ?? 'Lodge@Nyala guesthouse: rooms, spa, pool, braai and VIP areas.'" :flush="true">
    @push('head')
        <script type="application/ld+json">{!! json_encode($lodgingSchema, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endpush

    {{-- Full-screen welcome: the pool deck under the pergola, evenly shaded, with centred text. --}}
    <section class="relative overflow-hidden bg-lodge-900 text-white">
        <img src="{{ asset('images/home-hero.webp') }}"
             srcset="{{ asset('images/home-hero-small.webp') }} 960w, {{ asset('images/home-hero.webp') }} 1920w"
             sizes="100vw" alt="" fetchpriority="high" decoding="async"
             class="absolute inset-0 size-full object-cover object-[60%_center]">
        <div class="absolute inset-0 bg-lodge-900/70" aria-hidden="true"></div>
        <div class="absolute inset-x-0 bottom-0 h-48 bg-gradient-to-t from-lodge-900/70 to-transparent" aria-hidden="true"></div>
        <div class="relative mx-auto flex min-h-[560px] max-w-4xl flex-col items-center justify-center px-4 pb-36 pt-20 text-center sm:h-[calc(100svh-120px)] sm:max-h-[860px] sm:px-6">
            <p class="eyebrow-lines text-gold-300 before:bg-gold-400 after:bg-gold-400">Guesthouse · Welkom, South Africa</p>
            <h1 class="mt-6 font-display text-4xl leading-tight tracking-[0.06em] uppercase sm:text-6xl">
                Welcome to {{ config('app.name') }}
            </h1>
            @if ($tagline)
                <p class="mt-6 max-w-2xl text-lg leading-relaxed text-sand-100">{{ $tagline }}</p>
            @endif
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ route('rooms.index') }}" class="btn-gold">Rooms &amp; suites</a>
                <a href="{{ route('availability') }}" class="btn-outline border-white/40 text-white hover:border-gold-300 hover:text-gold-300">Book Room</a>
            </div>
        </div>
    </section>

    <div class="relative z-10 mx-auto -mt-20 max-w-6xl px-4 sm:px-6">
        <h2 class="sr-only">Check availability</h2>
        <x-site.search-form />
    </div>

    @if ($types->isNotEmpty())
        <section class="{{ $nextBand() }} -mt-12 pb-20 pt-32 sm:pb-24" aria-labelledby="rooms-heading">
            <div class="mx-auto max-w-6xl px-4 sm:px-6" data-reveal>
                <x-site.section-heading id="rooms-heading" eyebrow="Stay with us" title="Choose your Room">
                    Comfortable, well-kept rooms for every kind of stay.
                </x-site.section-heading>
                <div class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($types as $type)
                        <x-site.room-card :type="$type" :price="$fromPrices[$type->id] ?? null" />
                    @endforeach
                </div>
                <p class="mt-12 text-center"><a href="{{ route('rooms.index') }}" class="btn-outline">View all rooms @svg('phosphor-arrow-right', 'size-4')</a></p>
            </div>
        </section>
    @endif

    <section class="{{ $nextBand() }} py-20 sm:py-24" aria-labelledby="about-heading">
        <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 sm:px-6 lg:grid-cols-2" data-reveal>
            @if ($aboutPhoto)
                <div class="relative">
                    <div class="absolute -bottom-4 -left-4 h-2/3 w-2/3 rounded-2xl border-2 border-gold-400" aria-hidden="true"></div>
                    <img src="{{ $aboutPhoto->hasGeneratedConversion('card') ? $aboutPhoto->getUrl('card') : $aboutPhoto->getUrl() }}" alt="{{ $aboutPhoto->getCustomProperty('alt', '') }}"
                         loading="lazy" decoding="async" class="relative aspect-[4/3] w-full rounded-2xl object-cover shadow-xl">
                </div>
            @endif
            <div @class(['lg:col-span-2 lg:mx-auto lg:max-w-3xl lg:text-center' => ! $aboutPhoto])>
                <p class="eyebrow-lines">About {{ config('app.name') }}</p>
                <h2 id="about-heading" class="mt-3 font-display text-3xl leading-tight text-lodge-900 sm:text-4xl">Ready to stay <span class="text-gold-500">with us?</span></h2>
                @if ($intro)
                    <p class="mt-5 leading-relaxed text-ink-900/75">{{ $intro }}</p>
                @else
                    <p class="mt-5 text-ink-900/75">Check live availability and prices for your dates.</p>
                @endif
                <ul class="mt-6 grid gap-4 rounded-2xl border border-dashed border-lodge-800/40 p-5 text-sm font-semibold text-lodge-900 sm:grid-cols-2">
                    <li class="flex items-center gap-2">@svg('phosphor-shield-check-duotone', 'size-6 text-gold-600') Tight security</li>
                    <li class="flex items-center gap-2">@svg('phosphor-car-duotone', 'size-6 text-gold-600') Secure parking</li>
                    @if ($spaUrl)
                        <li class="flex items-center gap-2">@svg('phosphor-flower-lotus-duotone', 'size-6 text-gold-600') Spa treatments</li>
                    @endif
                    @if ($leisureUrl)
                        <li class="flex items-center gap-2">@svg('phosphor-swimming-pool-duotone', 'size-6 text-gold-600') Leisure facilities</li>
                    @endif
                </ul>
                <a href="{{ route('availability') }}" class="btn-gold mt-8">Check availability</a>
            </div>
        </div>
    </section>

    @if ($leisure->isNotEmpty() && $leisureUrl)
        <section class="{{ $nextBand() }} py-20 sm:py-24" aria-labelledby="leisure-heading">
            <div class="mx-auto max-w-6xl px-4 sm:px-6" data-reveal>
                <x-site.section-heading id="leisure-heading" eyebrow="Relax & celebrate" :title="$site->page('services')->title" />
                <div class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($leisure as $service)
                        <x-site.service-card :service="$service" :url="$leisureUrl.'#'.$service->slug" :number="$loop->iteration" />
                    @endforeach
                </div>
                <p class="mt-12 text-center"><a href="{{ $leisureUrl }}" class="btn-outline">All leisure @svg('phosphor-arrow-right', 'size-4')</a></p>
            </div>
        </section>
    @endif

    @if ($treatments->isNotEmpty() && $spaUrl)
        <section class="{{ $nextBand() }} py-20 sm:py-24" aria-labelledby="spa-heading">
            <div class="mx-auto max-w-6xl px-4 sm:px-6" data-reveal>
                <x-site.section-heading id="spa-heading" eyebrow="Pamper yourself" :title="$site->page('spa')->title" />
                <div class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($treatments as $service)
                        <x-site.service-card :service="$service" :url="$spaUrl.'#prices-heading'" show-duration :number="$loop->iteration" />
                    @endforeach
                </div>
                <p class="mt-12 text-center"><a href="{{ $spaUrl }}" class="btn-outline">All treatments @svg('phosphor-arrow-right', 'size-4')</a></p>
            </div>
        </section>
    @endif

    @if ($reviews->isNotEmpty())
        <section class="{{ $nextBand() }} py-20 sm:py-24" aria-labelledby="reviews-heading">
            <div class="mx-auto max-w-6xl px-4 sm:px-6" data-reveal>
                <x-site.section-heading id="reviews-heading" eyebrow="Testimonials" title="What guests say">
                    Reviews from verified stays, published with the guest's permission.
                </x-site.section-heading>
                <div class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($reviews as $review)
                        <figure class="relative rounded-2xl bg-white p-7 shadow-[0_0_50px_-10px_rgba(0,0,0,0.12)] ring-1 ring-sand-200">
                            @svg('phosphor-quotes-duotone', 'absolute right-6 top-6 size-12 text-gold-400/40')
                            <p class="text-gold-500" aria-label="{{ $review->rating }} out of 5 stars">{{ str_repeat('★', $review->rating) }}<span class="text-sand-300">{{ str_repeat('★', 5 - $review->rating) }}</span></p>
                            @if ($review->comment)
                                <blockquote class="mt-4 leading-relaxed text-ink-900/80">“{{ $review->comment }}”</blockquote>
                            @endif
                            <figcaption class="mt-5 font-display text-lodge-900">{{ $review->display_name ?: 'A verified guest' }}</figcaption>
                        </figure>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($posts->isNotEmpty())
        <section class="{{ $nextBand() }} py-20 sm:py-24" aria-labelledby="news-heading">
            <div class="mx-auto max-w-6xl px-4 sm:px-6" data-reveal>
                <x-site.section-heading id="news-heading" eyebrow="Stay updated" title="News & events" />
                <div class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($posts as $post)
                        <x-site.post-card :post="$post" />
                    @endforeach
                </div>
                <p class="mt-12 text-center"><a href="{{ route('news.index') }}" class="btn-outline">All news @svg('phosphor-arrow-right', 'size-4')</a></p>
            </div>
        </section>
    @endif
</x-layouts.site>
