{{-- One available room type in the availability results, with its price for the stay and a link to book it. --}}
<x-site.room-card :type="$result->type" :price="$result->quote->total()" price-label="" :price-suffix="'for '.$stay->nights().' '.\Illuminate\Support\Str::plural('night', $stay->nights())">
    <p class="relative z-10 text-xs font-semibold text-lodge-700">
        {{ $result->availableRooms === 1 ? 'Last room left' : $result->availableRooms.' rooms left' }}
    </p>
    <a href="{{ route('book', ['type' => $result->type->id, 'arrival' => $stay->arrivalString(), 'departure' => $stay->departureString(), 'adults' => $adults, 'children' => $children]) }}"
       class="relative z-10 mt-3 inline-flex rounded-full bg-lodge-800 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-lodge-700">
        Book this room
    </a>
</x-site.room-card>
