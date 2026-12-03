/*
 * Lodge@Nyala staff app (APP-01, NOTIF-02). Makes the app installable and shows staff alerts that arrive by
 * push while the app is closed. It does not cache pages, so the website and the admin always load fresh.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let alert = {};

    try {
        alert = event.data ? event.data.json() : {};
    } catch (error) {
        alert = { title: 'Lodge@Nyala', body: event.data ? event.data.text() : '' };
    }

    const urgent = Boolean(alert.urgent);

    event.waitUntil(self.registration.showNotification(alert.title || 'Lodge@Nyala', {
        body: alert.body || '',
        icon: '/images/icon-192.png',
        badge: '/images/badge-96.png',
        tag: alert.tag || undefined,
        renotify: Boolean(alert.tag),
        requireInteraction: urgent,
        vibrate: urgent ? [300, 150, 300, 150, 300] : [200, 100, 200],
        data: { url: alert.url || '/app' },
    }));
});

// Tapping the alert opens the page it is about, in the app if it is already open.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/app', self.location.origin);

    if (target.origin !== self.location.origin) {
        return;
    }

    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        for (const client of windows) {
            if ('focus' in client && 'navigate' in client) {
                return client.navigate(target.href).then((opened) => (opened || client).focus());
            }
        }

        return self.clients.openWindow(target.href);
    }));
});
