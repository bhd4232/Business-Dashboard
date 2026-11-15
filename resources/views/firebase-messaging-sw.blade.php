@if ($configured)
importScripts('https://www.gstatic.com/firebasejs/12.18.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/12.18.0/firebase-messaging-compat.js');

firebase.initializeApp({
    apiKey: {{ Js::from($config['apiKey']) }},
    authDomain: {{ Js::from($config['authDomain']) }},
    projectId: {{ Js::from($config['projectId']) }},
    storageBucket: {{ Js::from($config['storageBucket']) }},
    messagingSenderId: {{ Js::from($config['messagingSenderId']) }},
    appId: {{ Js::from($config['appId']) }},
});

// The worker can be registered from any host that serves the admin panel;
// always send clicks to the canonical admin origin.
const adminOrigin = {{ Js::from($adminOrigin) }};

// Take over as soon as a new worker is deployed so a changed click handler
// is not held back by an old tab.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(clients.claim()));

const messaging = firebase.messaging();

// FCM auto-displays a message that carries a top-level `notification`
// field (every push this app sends does); onBackgroundMessage only fires
// for pure data messages. Kept as a documented fallback so nothing is
// silently dropped if that ever changes.
messaging.onBackgroundMessage((payload) => {
    const data = payload.data || {};
    const title = data.title || (payload.notification && payload.notification.title) || 'ZamZam ERP';
    const body = data.body || (payload.notification && payload.notification.body) || '';

    self.registration.showNotification(title, {
        body,
        icon: '/favicon.ico',
        data,
    });
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const actionUrl = (event.notification.data && event.notification.data.action_url) || '/admin';
    const raw = new URL(actionUrl, adminOrigin);

    // Never let a stale absolute URL on a storefront/reseller host win:
    // apply its path to the canonical admin origin.
    const targetUrl = new URL(raw.pathname + raw.search + raw.hash, adminOrigin).toString();

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
            for (const client of windowClients) {
                if (new URL(client.url).origin !== adminOrigin) {
                    continue;
                }

                if ('navigate' in client) {
                    return client.navigate(targetUrl).then(() => client.focus());
                }

                if ('focus' in client) {
                    return client.focus();
                }
            }

            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
        }),
    );
});
@else
// Firebase push notifications are not configured yet (Settings -> Push
// Notification Settings). This worker intentionally does nothing until
// they are -- registering it is harmless either way.
@endif
