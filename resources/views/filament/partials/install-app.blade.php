{{-- APP-01: offer to put the Lodge@Nyala app on the home screen. Hidden once installed, and where the browser cannot install. --}}
@php($variant ??= 'login')
<div
    x-data="lodgeInstall(@js($variant))"
    x-show="visible"
    x-cloak
    @class([
        'flex items-start gap-3 rounded-xl p-4 text-sm ring-1',
        'mt-6 bg-primary-50 ring-primary-200 dark:bg-primary-500/10 dark:ring-primary-500/30' => $variant === 'login',
        'mb-6 bg-white ring-gray-950/5 shadow-sm dark:bg-gray-900 dark:ring-white/10' => $variant !== 'login',
    ])
>
    <img src="{{ asset('images/icon-192.png') }}" alt="" class="h-12 w-12 shrink-0 rounded-xl ring-1 ring-gray-950/10">
    <div class="min-w-0 flex-1 space-y-2">
        <p class="font-semibold text-gray-950 dark:text-white">Install the Lodge@Nyala app</p>
        <p class="text-gray-600 dark:text-gray-300">Get the Lodge@Nyala icon on your phone: one tap opens your dashboard, and alerts can reach you.</p>

        <div x-show="canPrompt" class="flex flex-wrap gap-2">
            <x-filament::button type="button" size="sm" icon="heroicon-m-arrow-down-tray" x-on:click="install()">Install app</x-filament::button>
            @if ($variant !== 'login')
                <x-filament::button type="button" size="sm" color="gray" x-on:click="dismiss()">Not now</x-filament::button>
            @endif
        </div>

        <div x-show="! canPrompt && apple" class="space-y-1 text-gray-700 dark:text-gray-200">
            <p>On iPhone or iPad: tap <x-filament::icon icon="heroicon-o-arrow-up-on-square" class="inline h-4 w-4 align-text-bottom" /> <strong>Share</strong>, then <strong>Add to Home Screen</strong>.</p>
            @if ($variant !== 'login')
                <button type="button" x-on:click="dismiss()" class="text-xs text-gray-500 underline dark:text-gray-400">Not now</button>
            @endif
        </div>
    </div>
</div>
