{{-- The shared photo viewer: any photo with data-lightbox opens here (resources/js/lightbox.js). --}}
<dialog id="lightbox" class="lightbox m-0 h-dvh max-h-none w-screen max-w-none bg-transparent p-0 backdrop:bg-ink-900/90" aria-label="Photo viewer">
    <div class="relative flex size-full flex-col items-center justify-center px-4 py-16 sm:px-20" data-lightbox-stage>
        <figure class="flex max-h-full flex-col items-center">
            <img data-lightbox-image src="data:," alt="" class="max-h-[calc(100dvh-10rem)] w-auto max-w-full rounded-lg object-contain shadow-2xl">
            <figcaption data-lightbox-caption class="mt-3 max-w-2xl text-center text-sm text-white/90"></figcaption>
        </figure>
        <p data-lightbox-counter class="absolute top-5 left-1/2 -translate-x-1/2 text-sm text-white/70" aria-live="polite"></p>

        <button type="button" data-lightbox-close
                class="absolute top-3 right-3 inline-flex size-12 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-white"
                aria-label="Close photo">
            <x-heroicon-o-x-mark class="size-7" aria-hidden="true" />
        </button>
        <button type="button" data-lightbox-prev
                class="absolute top-1/2 left-2 inline-flex size-12 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-white sm:left-5"
                aria-label="Previous photo">
            <x-heroicon-o-chevron-left class="size-7" aria-hidden="true" />
        </button>
        <button type="button" data-lightbox-next
                class="absolute top-1/2 right-2 inline-flex size-12 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-white sm:right-5"
                aria-label="Next photo">
            <x-heroicon-o-chevron-right class="size-7" aria-hidden="true" />
        </button>
    </div>
</dialog>
