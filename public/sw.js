/*
 * Lodge@Nyala staff app (APP-01). Only makes the app installable for now; it does not cache pages,
 * so the website and the admin always load fresh from the server.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
