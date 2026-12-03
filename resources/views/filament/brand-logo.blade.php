{{-- Panel logo for the admin and staff panels: the emblem on a cream tile, the name, and an optional tag such as "Staff". --}}
<span class="lodge-brand">
    <img src="{{ asset('images/logo-emblem.webp') }}" alt="" class="lodge-brand-emblem">
    <span class="lodge-brand-name">{{ config('app.name') }}</span>
    @if (filled($tag ?? null))
        <span class="lodge-brand-tag">{{ $tag }}</span>
    @endif
</span>
