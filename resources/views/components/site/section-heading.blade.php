@props(['title', 'eyebrow' => null, 'id' => null, 'light' => false])
{{-- A centred section title in the "luxury hotel" style: a gold-lined label, then the title with its last word in gold. --}}
@php
    $words = preg_split('/\s+/', trim($title));
    $lastWord = array_pop($words);
@endphp
<div class="mx-auto max-w-2xl text-center">
    @if ($eyebrow)
        <p class="eyebrow-lines">{{ $eyebrow }}</p>
    @endif
    <h2 @if ($id) id="{{ $id }}" @endif @class([
        'mt-3 font-display text-3xl leading-tight sm:text-4xl',
        'text-lodge-900' => ! $light,
        'text-white' => $light,
    ])>
        @if ($words !== []){{ implode(' ', $words) }} @endif<span class="text-gold-500">{{ $lastWord }}</span>
    </h2>
    @if ($slot->isNotEmpty())
        <p @class(['mt-4 leading-relaxed', 'text-ink-900/70' => ! $light, 'text-sand-200' => $light])>{{ $slot }}</p>
    @endif
</div>
