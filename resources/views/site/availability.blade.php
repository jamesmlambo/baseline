<x-layouts.site title="Check Availability" description="Live room availability and prices at Baseline Lodge." :noindex="request()->hasAny(['arrival', 'departure'])">
    <x-site.page-header title="Check Availability"
        :summary="$wanted ? 'Choose your dates to see if the '.$wanted->name.' is free and what your stay will cost.' : 'Choose your dates to see which rooms are free and what your stay will cost.'" />

    <div class="relative z-10 mx-auto -mt-8 max-w-6xl px-4 sm:px-6">
        <x-site.search-form :arrival="$stay?->arrivalString()" :departure="$stay?->departureString()" :adults="$adults" :children="$children" :room="$wanted?->slug" />
        @if ($errors->any())
            <div class="mt-4 rounded-xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200" role="alert">
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <section class="mx-auto max-w-6xl px-4 py-12 sm:px-6" aria-live="polite">
        @if ($results === null)
            <p class="text-ink-900/70">
                @if ($wanted)
                    Enter your arrival and departure dates above to check the <span class="font-semibold text-ink-900">{{ $wanted->name }}</span>.
                @else
                    Enter your arrival and departure dates above.
                @endif
            </p>
        @else
            @php
                $available = collect($results)->filter->isAvailable();
                $wantedResult = $wanted ? $available->first(fn ($result) => $result->type->is($wanted)) : null;
                $others = $wanted ? $available->reject(fn ($result) => $result->type->is($wanted)) : $available;
                $nightsLabel = $stay->nights().' '.\Illuminate\Support\Str::plural('night', $stay->nights());
            @endphp
            <h2 class="font-display text-2xl font-semibold text-lodge-900">
                {{ $nightsLabel }},
                {{ $stay->arrival->format('D j M') }} – {{ $stay->departure->format('D j M Y') }}
            </h2>
            <p class="mt-1 text-sm text-ink-900/70">
                {{ $adults }} {{ \Illuminate\Support\Str::plural('adult', $adults) }}@if ($children), {{ $children }} {{ \Illuminate\Support\Str::plural('child', $children) }}@endif.
                Prices are for the whole stay. Availability is checked again when you book.
            </p>

            @if ($available->isEmpty())
                <div class="mt-8 rounded-2xl border border-sand-200 bg-white p-8 text-center" role="status">
                    <p class="font-semibold text-ink-900">Sorry, we don't have any rooms available on those dates.</p>
                    <p class="mt-2 text-sm text-ink-900/70">Try different dates, or <a class="font-medium text-lodge-700 underline" href="{{ route('contact') }}">contact us</a> and we'll help.</p>
                </div>
            @else
                @if ($wantedResult)
                    <div class="mt-8 rounded-2xl border-2 border-lodge-700 bg-white p-5 sm:p-6" role="status">
                        <p class="flex items-center gap-2 font-display text-2xl font-semibold text-lodge-900">
                            <x-heroicon-s-check-circle class="size-7 shrink-0 text-lodge-700" aria-hidden="true" />
                            Your Room is Available
                        </p>
                        <div class="mt-5 max-w-sm">
                            @include('site.partials.available-room', ['result' => $wantedResult])
                        </div>
                    </div>
                @elseif ($wanted)
                    <div class="mt-8 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-900 sm:p-6" role="status">
                        <p class="font-semibold">Sorry, the specific room you want ({{ $wanted->name }}) is unavailable, but please see the other available room types for these dates.</p>
                    </div>
                @endif

                @if ($others->isNotEmpty())
                    @if ($wantedResult)
                        <h2 class="mt-12 font-display text-2xl font-semibold text-lodge-900">Other rooms available</h2>
                    @endif
                    <div class="{{ $wantedResult ? 'mt-6' : 'mt-8' }} grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($others as $result)
                            @include('site.partials.available-room', ['result' => $result])
                        @endforeach
                    </div>
                @endif
            @endif
        @endif
    </section>
</x-layouts.site>
