{{-- INV-09: room type prices and room closures, nothing else. --}}
<x-filament-panels::page>
    <x-filament::section heading="Room type prices" icon="heroicon-o-banknotes"
        description="The standard price applies on every night without a price for a period. Bookings already made keep their price.">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-500">
                        <th class="py-2 pe-4">Room type</th>
                        <th class="py-2 pe-4">Standard price / night</th>
                        <th class="py-2">Prices for a period (now and coming)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                    @foreach ($this->roomTypes() as $type)
                        <tr class="align-top">
                            <td class="py-2 pe-4 font-medium">{{ $type->name }}</td>
                            <td class="py-2 pe-4">{{ $type->base_nightly_rate_cents?->format() ?? '—' }}</td>
                            <td class="py-2">
                                @forelse ($type->seasonalRates as $rate)
                                    <div class="flex flex-wrap items-center gap-2 py-0.5">
                                        <span>
                                            <span class="font-medium">{{ $rate->nightly_rate_cents->format() }}</span>
                                            · {{ $rate->starts_on->format('j M Y') }} – {{ $rate->ends_on->format('j M Y') }}
                                            @if ($rate->name !== 'Price change')<span class="text-gray-500">({{ $rate->name }})</span>@endif
                                            @if ($rate->starts_on->lessThanOrEqualTo($this->today()))<x-filament::badge color="success" size="sm">Now</x-filament::badge>@endif
                                        </span>
                                        {{ ($this->endPriceAction)(['rate' => $rate->id]) }}
                                    </div>
                                @empty
                                    <span class="text-gray-400">None</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section heading="Closed rooms" icon="heroicon-o-lock-closed"
        description="Rooms closed now or later. A closed room cannot be booked on those nights.">
        @php($closures = $this->closures())
        @if ($closures->isEmpty())
            <p class="text-sm text-gray-400">All rooms are open.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500">
                            <th class="py-2 pe-4">Room</th>
                            <th class="py-2 pe-4">Closed</th>
                            <th class="py-2 pe-4">Why</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                        @foreach ($closures as $block)
                            <tr class="align-top">
                                <td class="py-2 pe-4 font-medium">{{ $block->room->name }} <span class="text-gray-500">({{ $block->room->accommodationType->name }})</span></td>
                                <td class="py-2 pe-4">
                                    {{ $block->starts_on->format('j M Y') }} – {{ $block->ends_on->subDay()->format('j M Y') }}
                                    <span class="text-gray-500">(open again {{ $block->ends_on->format('j M') }})</span>
                                    @if ($block->starts_on->lessThanOrEqualTo($this->today()))<x-filament::badge color="warning" size="sm">Closed now</x-filament::badge>@endif
                                </td>
                                <td class="py-2 pe-4">{{ $block->reason->label() }}@if ($block->notes)<br><span class="text-gray-500">{{ $block->notes }}</span>@endif</td>
                                <td class="py-2 text-right">{{ ($this->reopenRoomAction)(['block' => $block->id]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
