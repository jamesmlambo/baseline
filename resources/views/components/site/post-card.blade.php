@props(['post', 'headingLevel' => 3])
<article class="group relative flex flex-col">
    @if ($url = $post->imageUrl('cover', 'card'))
        <div class="overflow-hidden rounded-2xl">
            <img src="{{ $url }}" alt="" loading="lazy" decoding="async" class="aspect-[16/10] w-full object-cover transition duration-700 group-hover:scale-105">
        </div>
    @endif
    <div class="flex flex-1 flex-col gap-2 pt-4">
        <p class="flex flex-wrap items-center gap-2 text-sm text-ink-900/60">
            <span class="font-semibold text-gold-600">{{ $post->type->label() }}</span>
            <span aria-hidden="true">·</span>
            <time datetime="{{ $post->published_at->toIso8601String() }}">{{ $post->published_at->format('j M Y') }}</time>
            @if ($post->is_demo) <x-site.demo-badge /> @endif
        </p>
        @php($headingTag = 'h'.max(2, min(6, (int) $headingLevel)))
        <{{ $headingTag }} class="font-display text-lg leading-snug text-lodge-900 transition group-hover:text-gold-600">
            <a href="{{ route('news.show', $post->slug) }}" class="after:absolute after:inset-0 focus-visible:outline-2 focus-visible:outline-lodge-700">{{ $post->title }}</a>
        </{{ $headingTag }}>
        @if ($post->event_starts_at)
            <p class="text-sm font-medium text-ink-900">
                <time datetime="{{ $post->event_starts_at->toIso8601String() }}">{{ $post->event_starts_at->format('l j F Y, H:i') }}</time>
            </p>
        @endif
        @if ($post->excerpt)
            <p class="text-sm text-ink-900/70">{{ $post->excerpt }}</p>
        @endif
    </div>
</article>
