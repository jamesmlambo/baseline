@php
    $site = app(\App\Support\SiteContent::class);
    $hero = $page->imageUrl('hero', 'hero');
    $gallery = $page->getMedia('gallery');
@endphp
<x-layouts.site :title="$page->meta_title ?? $page->title" :description="$page->meta_description ?? $page->summary" :image="$hero">
    <x-site.page-header :title="$page->title" :summary="$page->summary" :demo="$page->is_demo" :image="$hero" />

    <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <div class="cms-content">{!! \App\Support\SafeHtml::clean($page->body) !!}</div>

        @if ($treatments->isNotEmpty())
            <section class="mt-12" aria-labelledby="prices-heading">
                <h2 id="prices-heading" class="font-display text-2xl font-semibold text-lodge-900">Treatments &amp; prices</h2>
                <ul class="mt-4 divide-y divide-sand-200 rounded-2xl border border-sand-200 bg-white shadow-sm">
                    @foreach ($treatments as $treatment)
                        <li class="flex items-start gap-4 p-4 sm:items-center sm:p-5">
                            @if ($photo = $treatment->getFirstMedia('photo'))
                                <img src="{{ $photo->hasGeneratedConversion('card') ? $photo->getUrl('card') : $photo->getUrl() }}"
                                     alt="{{ $photo->getCustomProperty('alt', $treatment->name) }}" loading="lazy" decoding="async"
                                     class="aspect-[4/3] w-20 shrink-0 rounded-xl object-cover sm:w-32">
                            @endif
                            <div class="min-w-0 flex-1 sm:flex sm:items-center sm:justify-between sm:gap-4">
                                <div>
                                    <p class="font-semibold text-ink-900">{{ $treatment->name }}</p>
                                    <p class="mt-1 text-sm text-ink-900/70">
                                        <span class="inline-block rounded-full bg-sand-100 px-2 py-0.5 text-xs font-medium text-lodge-800">{{ $treatment->duration_minutes }} min</span>
                                        @if ($treatment->description)
                                            <span class="ml-1">{{ $treatment->description }}</span>
                                        @endif
                                    </p>
                                </div>
                                <p class="mt-2 shrink-0 sm:mt-0 sm:text-right">
                                    <span class="font-display text-xl font-semibold text-lodge-900 sm:block">{{ $treatment->price_cents->format() }}</span>
                                    <span class="text-xs text-ink-900/60 sm:block">{{ $treatment->pricing === \App\Models\Service::PER_BOOKING ? 'per booking' : 'per person' }}</span>
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($contactUrl = $site->pageUrl('contact'))
                    <p class="mt-6">
                        <a href="{{ $contactUrl }}" class="inline-flex items-center rounded-full bg-lodge-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-lodge-800">Contact reception to book</a>
                    </p>
                @endif
            </section>
        @endif

        @if ($gallery->isNotEmpty())
            <ul class="mt-12 grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="Photos">
                @foreach ($gallery as $media)
                    <li>
                        <img src="{{ $media->hasGeneratedConversion('card') ? $media->getUrl('card') : $media->getUrl() }}"
                             alt="{{ $media->getCustomProperty('alt', $page->title) }}" loading="lazy" decoding="async"
                             class="aspect-[4/3] w-full rounded-xl object-cover">
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($amenities->isNotEmpty())
            @foreach ($amenities as $category => $items)
                <h2 class="mt-12 font-display text-2xl font-semibold text-lodge-900">{{ $category }}</h2>
                <ul class="mt-4 grid gap-4 sm:grid-cols-2">
                    @foreach ($items as $amenity)
                        <li class="rounded-2xl border border-sand-200 bg-white p-5">
                            <p class="flex items-center gap-2.5 font-semibold text-ink-900">
                                {{ $amenity->iconSvg('size-6 shrink-0 text-lodge-700') }}
                                {{ $amenity->name }}
                                @if ($amenity->is_demo) <x-site.demo-badge /> @endif
                            </p>
                            @if ($amenity->description)
                                <p class="mt-1 text-sm text-ink-900/70">{{ $amenity->description }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endforeach
        @endif

        @if ($facilities->isNotEmpty())
            <nav class="mt-8 flex flex-wrap gap-2" aria-label="Leisure facilities">
                @foreach ($facilities as $facility)
                    <a href="#{{ $facility->slug }}" class="rounded-full border border-sand-200 bg-white px-4 py-1.5 text-sm font-medium text-lodge-800 hover:border-lodge-700">{{ $facility->name }}</a>
                @endforeach
            </nav>

            @foreach ($facilities as $facility)
                @php($photos = $facility->getMedia('gallery'))
                <section id="{{ $facility->slug }}" class="mt-10 scroll-mt-24 overflow-hidden rounded-2xl border border-sand-200 bg-white shadow-sm" aria-labelledby="{{ $facility->slug }}-heading">
                    @if ($photos->isNotEmpty())
                        @php($main = $photos->first())
                        <img src="{{ $main->hasGeneratedConversion('hero') ? $main->getUrl('hero') : $main->getUrl() }}"
                             alt="{{ $main->getCustomProperty('alt', $facility->name) }}" loading="lazy" decoding="async"
                             class="aspect-[16/9] w-full object-cover">
                        @if ($photos->count() > 1)
                            <ul class="grid grid-cols-3 gap-2 p-2 sm:auto-cols-fr sm:grid-flow-col sm:grid-cols-none" aria-label="More photos of {{ $facility->name }}">
                                @foreach ($photos->skip(1) as $media)
                                    <li>
                                        <img src="{{ $media->hasGeneratedConversion('card') ? $media->getUrl('card') : $media->getUrl() }}"
                                             alt="{{ $media->getCustomProperty('alt', $facility->name) }}" loading="lazy" decoding="async"
                                             class="aspect-[4/3] w-full rounded-lg object-cover">
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif

                    <div class="p-6 sm:p-8">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <h2 id="{{ $facility->slug }}-heading" class="font-display text-2xl font-semibold text-lodge-900">{{ $facility->name }}</h2>
                            @php($tiers = $facility->priceTiers())
                            <p class="text-right">
                                @if ($tiers !== [])
                                    <span class="block text-xs text-ink-900/60">from</span>
                                    <span class="block font-display text-2xl font-semibold text-lodge-900">{{ $tiers[0]['price']->format() }}</span>
                                @else
                                    <span class="block font-display text-2xl font-semibold text-lodge-900">{{ $facility->price_cents->format() }}</span>
                                    <span class="block text-xs text-ink-900/60">{{ $facility->pricing === \App\Models\Service::PER_BOOKING ? 'per booking' : 'per person' }}</span>
                                @endif
                            </p>
                        </div>
                        @if ($facility->restrictions)
                            <p class="mt-2"><span class="inline-block rounded-full bg-sand-100 px-3 py-1 text-xs font-medium text-lodge-800">{{ $facility->restrictions }}</span></p>
                        @endif
                        @if ($tiers !== [])
                            <table class="mt-4 w-full max-w-sm overflow-hidden rounded-xl text-sm ring-1 ring-sand-200">
                                <caption class="sr-only">{{ $facility->name }} prices by group size</caption>
                                <thead class="bg-sand-100 text-left text-xs font-semibold uppercase tracking-wide text-ink-900/70">
                                    <tr><th scope="col" class="px-4 py-2">Group size</th><th scope="col" class="px-4 py-2 text-right">Price</th></tr>
                                </thead>
                                <tbody class="divide-y divide-sand-200">
                                    @foreach ($tiers as $tier)
                                        <tr>
                                            <td class="px-4 py-2 text-ink-900">{{ $tier['people'] }} people</td>
                                            <td class="px-4 py-2 text-right font-semibold text-lodge-900">{{ $tier['price']->format() }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                        @if ($facility->description)
                            <div class="cms-content mt-4">
                                @foreach (preg_split('/\R{2,}/', trim($facility->description)) as $paragraph)
                                    <p>{!! nl2br(e($paragraph)) !!}</p>
                                @endforeach
                            </div>
                        @endif
                        @if ($contactUrl = $site->pageUrl('contact'))
                            <p class="mt-6">
                                <a href="{{ $contactUrl }}" class="inline-flex items-center rounded-full bg-lodge-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-lodge-800">Contact reception to book</a>
                            </p>
                        @endif
                    </div>
                </section>
            @endforeach
        @endif

        @if ($serviceKeys !== [])
            @if ($facilities->isNotEmpty())
                <h2 class="mt-12 font-display text-2xl font-semibold text-lodge-900">Also at the lodge</h2>
            @endif
            <ul class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach ($serviceKeys as $key)
                    @if ($service = $site->page($key))
                        <li>
                            <a href="{{ route('page', $service->slug) }}" class="block h-full rounded-2xl border border-sand-200 bg-white p-6 shadow-sm transition hover:shadow-md">
                                <span class="font-display text-lg font-semibold text-lodge-900">{{ $service->title }}</span>
                                @if ($service->summary)
                                    <span class="mt-2 block text-sm text-ink-900/70">{{ $service->summary }}</span>
                                @endif
                            </a>
                        </li>
                    @endif
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts.site>
