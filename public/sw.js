self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

self.addEventListener('push', event => {
    let message = {};
    try {
        message = event.data?.json() ?? {};
    } catch {
        // An invalid payload must not prevent the browser from displaying the alert.
    }
    event.waitUntil(self.registration.showNotification(message.title || 'Cité Étoile', {
        body: message.body || 'Une notification est disponible dans votre espace.',
        icon: '/images/cite-etoile-logo-v1.png',
        tag: message.tag,
        data: { url: '/notifications' },
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil(self.clients.openWindow(new URL('/notifications', self.location.origin).href));
});
