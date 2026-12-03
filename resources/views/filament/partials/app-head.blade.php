{{-- APP-01: makes the admin and staff apps installable, with the Lodge@Nyala icon. --}}
<link rel="manifest" href="{{ asset('app.webmanifest') }}">
<meta name="theme-color" content="#31473a">
<link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Lodge@Nyala">
<script>
    (() => {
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
