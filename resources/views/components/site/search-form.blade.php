@props([
    'arrival' => null,
    'departure' => null,
    'adults' => 2,
    'children' => 0,
    'compact' => false,
    'room' => null,
])
@php
    $today = today()->toDateString();
    $arrivalValue = old('arrival', $arrival ?? request('arrival'));
    $departureValue = old('departure', $departure ?? request('departure'));
@endphp
<form method="GET" action="{{ route('availability') }}" {{ $attributes->class([
    'grid gap-4 rounded-2xl bg-white p-5 shadow-[0_0_50px_0_rgba(0,0,0,0.12)] ring-1 ring-sand-200 sm:grid-cols-2 sm:p-6 lg:grid-cols-[1fr_1fr_auto_auto_auto] lg:items-end',
]) }} role="search" aria-label="Check availability">
    @if ($room)
        <input type="hidden" name="room" value="{{ $room }}">
    @endif
    <div>
        <label for="arrival" class="block font-display text-sm text-lodge-900">Arrival</label>
        <input id="arrival" name="arrival" type="date" min="{{ $today }}" value="{{ $arrivalValue }}" required
            class="mt-1 w-full rounded-xl border border-sand-300 bg-sand-50 px-3 py-2.5 text-ink-900 focus:border-gold-500 focus:ring-2 focus:ring-gold-400/40 focus:outline-none">
    </div>
    <div>
        <label for="departure" class="block font-display text-sm text-lodge-900">Departure</label>
        <input id="departure" name="departure" type="date" min="{{ $today }}" value="{{ $departureValue }}" required
            class="mt-1 w-full rounded-xl border border-sand-300 bg-sand-50 px-3 py-2.5 text-ink-900 focus:border-gold-500 focus:ring-2 focus:ring-gold-400/40 focus:outline-none">
    </div>
    <div>
        <label for="adults" class="block font-display text-sm text-lodge-900">Adults</label>
        <select id="adults" name="adults" class="mt-1 w-full rounded-xl border border-sand-300 bg-sand-50 px-3 py-2.5 focus:border-gold-500 focus:ring-2 focus:ring-gold-400/40 focus:outline-none">
            @foreach (range(1, 8) as $n)
                <option value="{{ $n }}" @selected((int) old('adults', $adults) === $n)>{{ $n }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="children" class="block font-display text-sm text-lodge-900">Children</label>
        <select id="children" name="children" class="mt-1 w-full rounded-xl border border-sand-300 bg-sand-50 px-3 py-2.5 focus:border-gold-500 focus:ring-2 focus:ring-gold-400/40 focus:outline-none">
            @foreach (range(0, 6) as $n)
                <option value="{{ $n }}" @selected((int) old('children', $children) === $n)>{{ $n }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn-gold sm:col-span-2 lg:col-span-1">
        Check now
    </button>
</form>
