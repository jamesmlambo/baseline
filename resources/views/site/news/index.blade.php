<x-layouts.site title="News & Events" description="News, events and specials from Lodge@Nyala.">
    <x-site.page-header title="News & Events" eyebrow="Stay updated" summary="What's happening at the lodge." />

    <section class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
        @if ($posts->isEmpty())
            <p class="text-ink-900/70">No news yet. Check back soon.</p>
        @else
            <div class="grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)
                    <x-site.post-card :post="$post" :heading-level="2" />
                @endforeach
            </div>
            <div class="mt-10">{{ $posts->links() }}</div>
        @endif
    </section>
</x-layouts.site>
