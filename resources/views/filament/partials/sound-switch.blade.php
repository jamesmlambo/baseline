{{-- NOTIF-01: the speaker button in the top bar. Settings are for this device only. --}}
@php
    $soundTests = [
        'guest' => 'Guest request or message',
        'urgent' => 'Urgent (late request, channel problem, urgent task)',
        'task' => 'New task for me',
        'booking' => 'New confirmed booking',
        'payment' => 'Payment to check',
        'email' => 'New email',
        'message' => 'Message from a colleague',
        'kitchen' => 'Kitchen order',
        'soft' => 'Duties, shifts or leave changed',
    ];
@endphp
<div
    x-data="{
        open: false,
        on: true,
        volume: 70,
        repeat: true,
        ready: false,
        push: 'checking',
        pushError: '',
        pushTest: '',
        pushInfo: null,
        async loadPushInfo() {
            this.pushInfo = this.push === 'on' && window.LodgePush ? await window.LodgePush.details().catch(() => null) : null;
        },
        async testPush() {
            this.pushTest = 'Sending…';
            this.pushTest = await window.LodgePush.test().catch(() => 'That did not work.');
            setTimeout(() => this.loadPushInfo(), 1500);
        },
        async loadPush() {
            this.push = window.LodgePush ? await window.LodgePush.status().catch(() => 'unavailable') : 'unavailable';
        },
        async setPush(on) {
            this.pushError = '';
            this.push = 'busy';

            try {
                this.push = on ? await window.LodgePush.enable() : await window.LodgePush.disable();
            } catch (error) {
                this.pushError = 'That did not work. Try again in a moment.';
                await this.loadPush();
            }
        },
        load() {
            if (! window.LodgeSounds) {
                return;
            }

            const settings = window.LodgeSounds.prefs();
            this.on = settings.on;
            this.volume = Math.round(settings.volume * 100);
            this.repeat = settings.repeat;
            this.ready = window.LodgeSounds.ready();
        },
        save() {
            window.LodgeSounds?.save({ on: this.on, volume: this.volume / 100, repeat: this.repeat });
        },
        test(name) {
            window.LodgeSounds?.play(name, true);
        },
    }"
    x-init="load(); loadPush()"
    x-on:lodge-sounds-changed.window="load()"
    x-on:click.outside="open = false"
    x-on:keydown.escape.window="open = false"
    class="relative"
>
    <button
        type="button"
        x-on:click="open = ! open; if (open) { loadPush().then(() => loadPushInfo()) }"
        x-bind:title="! on ? 'Sounds are off' : (ready ? 'Sounds are on' : 'Click anywhere once to let sounds play')"
        x-bind:aria-label="! on ? 'Sounds are off' : 'Sounds are on'"
        class="relative flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 outline-none transition hover:bg-gray-50 hover:text-gray-600 focus-visible:bg-gray-50 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-gray-300"
    >
        <span x-show="on" class="flex"><x-filament::icon icon="heroicon-o-speaker-wave" class="h-5 w-5" /></span>
        <span x-show="! on" x-cloak class="flex"><x-filament::icon icon="heroicon-o-speaker-x-mark" class="h-5 w-5" /></span>
        <span x-show="on && ! ready" x-cloak class="absolute end-1.5 top-1.5 h-2 w-2 animate-pulse rounded-full bg-amber-500"></span>
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition.opacity
        class="absolute end-0 z-50 mt-2 w-80 space-y-4 rounded-xl bg-white p-4 text-sm shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
    >
        <div class="flex items-center justify-between gap-3">
            <span class="font-medium text-gray-950 dark:text-white">Alert sounds</span>
            <label class="flex cursor-pointer items-center gap-2 text-gray-700 dark:text-gray-200">
                <input type="checkbox" x-model="on" x-on:change="save()" class="rounded border-gray-300 text-primary-600 focus:ring-primary-600 dark:border-white/20 dark:bg-white/5" />
                <span x-text="on ? 'On' : 'Off'"></span>
            </label>
        </div>

        <p x-show="on && ! ready" x-cloak class="rounded-lg bg-amber-50 p-2 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
            The browser lets sounds play once you have clicked on the page. Click anywhere, or a sound below.
        </p>

        <label class="block space-y-1">
            <span class="text-gray-700 dark:text-gray-200">Volume</span>
            <input type="range" min="10" max="100" step="5" x-model.number="volume" x-on:change="save(); test('guest')" class="w-full accent-primary-600" />
        </label>

        <label class="flex cursor-pointer items-start gap-2 text-gray-700 dark:text-gray-200">
            <input type="checkbox" x-model="repeat" x-on:change="save()" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-600 dark:border-white/20 dark:bg-white/5" />
            <span>Repeat guest requests and messages every minute until someone opens them</span>
        </label>

        <div class="space-y-1">
            <span class="text-gray-500 dark:text-gray-400">Hear each sound</span>
            <ul class="space-y-0.5">
                @foreach ($soundTests as $sound => $label)
                    <li>
                        <button type="button" x-on:click="test(@js($sound))" class="flex w-full items-center gap-2 rounded-md px-2 py-1 text-start text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-white/5">
                            <x-filament::icon icon="heroicon-m-play" class="h-4 w-4 shrink-0 text-gray-400" />
                            <span>{{ $label }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="space-y-2 border-t border-gray-950/5 pt-3 dark:border-white/10">
            <span class="font-medium text-gray-950 dark:text-white">Alerts when the app is closed</span>

            <div x-show="push === 'off'" class="space-y-2">
                <p class="text-gray-600 dark:text-gray-300">Get a notification on this phone or computer, even with the screen off.</p>
                <x-filament::button type="button" size="sm" icon="heroicon-m-bell-alert" x-on:click="setPush(true)">Switch on for this device</x-filament::button>
            </div>

            <div x-show="push === 'on'" x-cloak class="space-y-2">
                <div class="flex items-center justify-between gap-3">
                    <span class="flex items-center gap-1.5 text-success-600 dark:text-success-400"><x-filament::icon icon="heroicon-m-check-circle" class="h-4 w-4" /> On for this device</span>
                    <x-filament::button type="button" size="sm" color="gray" x-on:click="setPush(false)">Switch off</x-filament::button>
                </div>
                <x-filament::button type="button" size="sm" color="gray" icon="heroicon-m-paper-airplane" x-on:click="testPush()">Send me a test alert</x-filament::button>
                <p x-show="pushTest" x-text="pushTest" class="text-gray-600 dark:text-gray-300"></p>
                <div x-show="pushInfo" class="space-y-0.5 rounded-lg bg-gray-50 p-2 text-xs text-gray-600 dark:bg-white/5 dark:text-gray-300">
                    <p x-show="pushInfo && pushInfo.last_sent"><span class="font-medium">Last alert sent here:</span> <span x-text="pushInfo?.last_sent"></span></p>
                    <p x-show="pushInfo && ! pushInfo.last_sent">No alert has been sent to this device yet.</p>
                    <p x-show="pushInfo && pushInfo.last_error" class="text-danger-600 dark:text-danger-400"><span class="font-medium">Last problem:</span> <span x-text="pushInfo?.last_error"></span></p>
                    <p x-show="pushInfo && pushInfo.last_check"><span class="font-medium">Last check:</span> <span x-text="pushInfo?.last_check"></span></p>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400">No sound? In the phone's settings, open Notifications for Lodge@Nyala (or Chrome) and set the sound on.</p>
            </div>

            <p x-show="push === 'busy' || push === 'checking'" x-cloak class="text-gray-500 dark:text-gray-400">One moment…</p>
            <p x-show="push === 'blocked'" x-cloak class="text-gray-600 dark:text-gray-300">Notifications are blocked for this site. Allow them in the browser's site settings, then open this again.</p>
            <p x-show="push === 'homescreen'" x-cloak class="text-gray-600 dark:text-gray-300">On iPhone and iPad, first add the app to your Home Screen (Share, then Add to Home Screen), open it from there and switch this on.</p>
            <p x-show="push === 'unavailable'" x-cloak class="text-gray-600 dark:text-gray-300" x-text="! window.isSecureContext ? 'Works on the live (https) site only, not on this test site.' : (window.LodgePush?.hasKey() ? 'This browser cannot receive alerts.' : 'Not set up on the server yet.')"></p>
            <p x-show="pushError" x-cloak class="text-danger-600 dark:text-danger-400" x-text="pushError"></p>
        </div>

        <p class="text-xs text-gray-500 dark:text-gray-400">These settings are for this device only. Sounds play while this app is open, also in a background tab.</p>
    </div>
</div>
