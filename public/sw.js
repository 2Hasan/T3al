/*
 * Shows "your order is ready" on the customer's phone. It does nothing else: no page or
 * file is kept or changed here.
 */
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let message = {};

    try {
        message = event.data?.json() ?? {};
    } catch {
        // The browser requires a notification for every push, even an unreadable one.
    }

    event.waitUntil(self.registration.showNotification(message.title ?? 'T3al', {
        body: message.body,
        icon: message.icon,
        badge: message.badge,
        tag: message.tag,
        renotify: Boolean(message.tag),
        requireInteraction: true,
        vibrate: [200, 100, 200, 100, 200],
        lang: message.lang,
        dir: message.dir,
        data: { url: message.url },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const address = event.notification.data?.url;

    if (! address) {
        return;
    }

    event.waitUntil((async () => {
        const pages = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const open = pages.find((page) => new URL(page.url).pathname === new URL(address).pathname);

        return open ? open.focus() : self.clients.openWindow(address);
    })());
});
