<x-layouts.portal title="Breakfast">
    <h1 class="font-display text-3xl font-semibold text-lodge-900">Breakfast Menu</h1>
    <p class="mt-1 text-sm text-ink-900/70">
        {{ $booking->lead_guest_name }}@if ($room) · {{ $room }}@endif · until {{ $booking->departure_date->format('D j M') }}
    </p>

    @if ($morning === null)
        <p class="mt-6 rounded-2xl bg-white p-5 text-ink-900/80 shadow-sm ring-1 ring-sand-200">
            Breakfast can't be ordered on this link any more: orders close at {{ $cutoffTime }} the evening before, for mornings of your stay.
            Please speak to reception if you need help.
        </p>
    @else
        @if ($mornings !== [] && count($mornings) > 1)
            <nav aria-label="Which morning" class="mt-5">
                <p class="text-sm font-medium text-ink-900">Which morning?</p>
                <ul class="mt-2 flex flex-wrap gap-2">
                    @foreach ($mornings as $day)
                        @php($current = $day->toDateString() === $morning->toDateString())
                        <li>
                            <a href="{{ $morningLinks[$day->toDateString()] }}" @class([
                                'block rounded-full px-3 py-1.5 text-sm font-medium ring-1',
                                'bg-lodge-800 text-white ring-lodge-800' => $current,
                                'bg-white text-ink-900 ring-sand-300 hover:bg-sand-100' => ! $current,
                            ]) @if ($current) aria-current="page" @endif>
                                {{ $day->format('D j M') }}@if ($orders->has($day->toDateString())) ✓@endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif

        <p class="mt-5 rounded-2xl bg-lodge-800/5 p-4 text-sm text-ink-900/80 ring-1 ring-lodge-700/20">
            Breakfast for <strong>{{ $morning->format('l j F') }}</strong>. {{ $instruction }}
            Order or change it until <strong>{{ $cutoff->format('H:i') }} on {{ $cutoff->format('l j F') }}</strong>.
            @if ($order)<br><span class="font-semibold text-lodge-900">Your order has been received.</span> You can still change it below.@endif
        </p>

        <form method="POST" action="{{ $formAction }}" class="mt-6 space-y-6" novalidate>
            @csrf
            <input type="hidden" name="served_on" value="{{ $morning->toDateString() }}">
            @error('plates')<p class="rounded-xl bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200" role="alert">{{ $message }}</p>@enderror

            @for ($i = 0; $i < $guests; $i++)
                @php($saved = $order?->plates[$i] ?? null)
                @php($included = $i === 0 || old("plates.$i.include", $saved !== null ? '1' : null) === '1')
                <fieldset class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-sand-200">
                    <legend class="sr-only">Guest {{ $i + 1 }}</legend>
                    <div class="flex items-center justify-between gap-3">
                        <p class="font-display text-xl font-semibold text-lodge-900">Guest {{ $i + 1 }}</p>
                        @if ($i > 0)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="plates[{{ $i }}][include]" value="1" @checked($included) class="size-4 rounded border-sand-300 text-lodge-800">
                                Having breakfast
                            </label>
                        @endif
                    </div>

                    @foreach ($sections as $key => $section)
                        <div class="mt-4 border-t border-sand-200 pt-3">
                            <p class="font-display text-lg text-lodge-900">
                                {{ $loop->iteration }}. {{ $section['title'] }}
                                @if ($section['choose'] > 1)<span class="ml-2 text-xs font-semibold uppercase tracking-wide text-amber-700">Choose {{ $section['choose'] === 2 ? 'two' : $section['choose'] }}</span>@endif
                            </p>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                @foreach ($section['options'] as $option)
                                    @php($picked = in_array($option, (array) old("plates.$i.$key", $saved[$key] ?? []), true))
                                    <label class="flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-sand-50">
                                        @if ($section['choose'] === 1)
                                            <input type="radio" name="plates[{{ $i }}][{{ $key }}]" value="{{ $option }}" @checked($picked) class="size-4 border-sand-300 text-lodge-800">
                                        @else
                                            <input type="checkbox" name="plates[{{ $i }}][{{ $key }}][]" value="{{ $option }}" @checked($picked) class="size-4 rounded border-sand-300 text-lodge-800">
                                        @endif
                                        <span>{{ $option }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </fieldset>
            @endfor

            <div>
                <label for="notes" class="font-display text-lg text-lodge-900">Any exclusions or special requests</label>
                <textarea id="notes" name="notes" rows="3" maxlength="500" class="mt-2 w-full rounded-lg border border-sand-300 px-3 py-2">{{ old('notes', $order?->notes) }}</textarea>
            </div>

            <button type="submit" class="w-full rounded-full bg-lodge-800 px-6 py-3.5 font-semibold text-white hover:bg-lodge-700">
                {{ $order ? 'Update my breakfast' : 'Send my breakfast order' }}
            </button>
        </form>
    @endif
</x-layouts.portal>
