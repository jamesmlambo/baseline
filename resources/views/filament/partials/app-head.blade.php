{{-- APP-01: makes the admin and staff apps installable, with the Lodge@Nyala icon. --}}
<link rel="manifest" href="{{ asset('app.webmanifest') }}">
<meta name="theme-color" content="#31473a">
<link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Lodge@Nyala">
@if (filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key')))
    <meta name="lodge-push-key" content="{{ config('services.webpush.public_key') }}">
@endif
<script>
    (() => {
        // NOTIF-02: switch alerts on or off for this device (phone or computer).
        const appleDevice = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const installed = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        const pushKey = () => document.querySelector('meta[name="lodge-push-key"]')?.content || '';
        const keyBytes = (base64) => {
            const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');

            return Uint8Array.from(atob(padded), (character) => character.charCodeAt(0));
        };
        const deviceName = () => {
            const agent = navigator.userAgent;
            const kind = /android/i.test(agent) ? 'Android' : (/iphone/i.test(agent) ? 'iPhone' : (/ipad/i.test(agent) ? 'iPad' : (/windows/i.test(agent) ? 'Windows' : (/mac/i.test(agent) ? 'Mac' : 'Computer'))));
            const browser = /edg\//i.test(agent) ? 'Edge' : (/samsungbrowser/i.test(agent) ? 'Samsung Internet' : (/chrome|crios/i.test(agent) ? 'Chrome' : (/firefox|fxios/i.test(agent) ? 'Firefox' : (/safari/i.test(agent) ? 'Safari' : 'browser'))));

            return `${kind}, ${browser}${installed() ? ' (app)' : ''}`;
        };
        const tell = (method, body) => fetch(@js(url('/push-subscriptions')), {
            method,
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify(body),
        }).then((response) => {
            if (! response.ok) {
                throw new Error('The server did not accept the change.');
            }
        });

        window.LodgePush = {
            secure: window.isSecureContext,
            hasKey: () => pushKey() !== '',
            async status() {
                if (! window.isSecureContext || ! ('serviceWorker' in navigator) || ! ('PushManager' in window) || ! ('Notification' in window) || ! pushKey()) {
                    return appleDevice && window.isSecureContext && ! installed() && pushKey() ? 'homescreen' : 'unavailable';
                }

                if (Notification.permission === 'denied') {
                    return 'blocked';
                }

                const registration = await navigator.serviceWorker.ready;
                const subscription = await registration.pushManager.getSubscription();

                // Keep the device linked to whoever is signed in now (once per visit).
                if (subscription && ! sessionStorage.getItem('lodge-push-linked')) {
                    tell('POST', { ...subscription.toJSON(), device: deviceName() }).then(() => sessionStorage.setItem('lodge-push-linked', '1')).catch(() => {});
                }

                return subscription ? 'on' : 'off';
            },
            async enable() {
                if (await Notification.requestPermission() !== 'granted') {
                    return 'blocked';
                }

                const registration = await navigator.serviceWorker.ready;
                const subscription = await registration.pushManager.getSubscription()
                    || await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(pushKey()) });
                await tell('POST', { ...subscription.toJSON(), device: deviceName() });
                sessionStorage.setItem('lodge-push-linked', '1');

                return 'on';
            },
            async details() {
                const registration = await navigator.serviceWorker.ready;
                const subscription = await registration.pushManager.getSubscription();

                if (! subscription) {
                    return null;
                }

                const response = await fetch(@js(url('/push-subscriptions/status')) + '?endpoint=' + encodeURIComponent(subscription.endpoint), {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });

                return response.ok ? response.json() : null;
            },
            async test() {
                const response = await fetch(@js(url('/push-subscriptions/test')), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                });
                const answer = await response.json().catch(() => ({}));

                return answer.message || (response.ok ? 'Sent.' : 'That did not work.');
            },
            async disable() {
                const registration = await navigator.serviceWorker.ready;
                const subscription = await registration.pushManager.getSubscription();

                if (subscription) {
                    await tell('DELETE', { endpoint: subscription.endpoint });
                    await subscription.unsubscribe();
                }

                return 'off';
            },
        };
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register(@js(asset('sw.js')), { scope: '/' }).catch(() => {});
        }

        // Chrome, Edge and Samsung Internet offer installing; keep the offer for our own button.
        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            window.lodgeInstallEvent = event;
            window.dispatchEvent(new CustomEvent('lodge-installable'));
        });

        document.addEventListener('alpine:init', () => {
            window.Alpine.data('lodgeInstall', (variant) => ({
                variant,
                canPrompt: Boolean(window.lodgeInstallEvent),
                apple: /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1),
                installed: window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true,
                dismissed: localStorage.getItem('lodge-install-dismissed') === '1',
                init() {
                    window.addEventListener('lodge-installable', () => (this.canPrompt = true));
                    window.addEventListener('appinstalled', () => (this.installed = true));
                },
                get visible() {
                    if (this.installed || (this.variant === 'banner' && this.dismissed)) {
                        return false;
                    }

                    return this.canPrompt || this.apple;
                },
                async install() {
                    const offer = window.lodgeInstallEvent;

                    if (! offer) {
                        return;
                    }

                    offer.prompt();
                    const choice = await offer.userChoice;
                    window.lodgeInstallEvent = null;
                    this.canPrompt = false;
                    this.installed = choice.outcome === 'accepted';
                },
                dismiss() {
                    localStorage.setItem('lodge-install-dismissed', '1');
                    this.dismissed = true;
                },
            }));
        });
    })();
</script>
