@props([
    'name',
])
{{-- "Book <service>" with WhatsApp, phone and email links; each link only shows once that contact detail is set. --}}
@php
    $site = app(\App\Support\SiteContent::class);
    $message = "Hi. I would like to book {$name}.";
    $links = array_filter([
        ['url' => $site->whatsAppUrl($message), 'icon' => 'phosphor-whatsapp-logo-duotone', 'label' => "Book {$name} on WhatsApp", 'external' => true],
        ['url' => $site->phoneUrl(), 'icon' => 'phosphor-phone-duotone', 'label' => 'Call reception to book '.$name, 'external' => false],
        ['url' => $site->emailUrl("Booking: {$name}", $message), 'icon' => 'phosphor-envelope-simple-duotone', 'label' => "Email us to book {$name}", 'external' => false],
    ], fn (array $link): bool => $link['url'] !== null);
@endphp
<div {{ $attributes->class(['flex flex-wrap items-center gap-3']) }}>
    <p class="font-display text-lg font-semibold text-lodge-900">Book {{ $name }}</p>
    @if ($links !== [])
        <ul class="flex items-center gap-2" aria-label="Ways to book {{ $name }}">
            @foreach ($links as $link)
                <li>
                    <a href="{{ $link['url'] }}" @if ($link['external']) target="_blank" rel="noopener" @endif
                       class="inline-flex size-11 items-center justify-center rounded-full bg-lodge-800 text-white shadow-sm transition hover:bg-lodge-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lodge-700"
                       aria-label="{{ $link['label'] }}" title="{{ $link['label'] }}">
                        @svg($link['icon'], 'size-6')
                    </a>
                </li>
            @endforeach
        </ul>
    @elseif ($contactUrl = $site->pageUrl('contact'))
        <a href="{{ $contactUrl }}" class="text-sm font-medium text-lodge-700 underline">Contact us</a>
    @endif
</div>
