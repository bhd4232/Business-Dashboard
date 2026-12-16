// ZamZam One web app: service worker (WEB-IPHONE-PLAN.md, Phase 3).
// The build (shared/build.gradle.kts, webApp) fills in __VERSION__ (a fingerprint of every file) and
// __FILES__ (every file of the app). What it does:
//  - first open: every file is saved on the phone, so later opens start at once, even on a weak network;
//  - the app's own files come from that copy; the page itself is asked from the network first, so a
//    new version is noticed on every open; its files are fetched in the background and the app's code
//    switches at the next open (code already running stays as it is; a picture asked for later may
//    already be the new one, which is harmless);
//  - the ERP's API (/api/…) is outside this folder and never passes through here.
const VERSION = '__VERSION__';
const FILES = __FILES__;
const CACHE = 'zamzam-one-' + VERSION;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            .then((cache) => cache.addAll(FILES.map((f) => new Request(f, { cache: 'no-cache' }))))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        // Keep this version and the one before it (an app still open on the old version may ask it for a picture).
        const names = (await caches.keys()).filter((n) => n.startsWith('zamzam-one-') && n !== CACHE);
        const keep = names.length ? names[names.length - 1] : null;
        await Promise.all(names.filter((n) => n !== keep).map((n) => caches.delete(n)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin || !url.pathname.startsWith(new URL('./', self.location).pathname)) return;

    if (request.mode === 'navigate') {
        // The page: network first (quick to notice a new version), the saved copy when offline.
        event.respondWith(
            fetch(request).catch(async () => (await caches.match('index.html', { cacheName: CACHE })) || (await caches.match('index.html')))
        );
        return;
    }
    event.respondWith((async () => {
        const saved = (await caches.match(request, { cacheName: CACHE })) || (await caches.match(request));
        return saved || fetch(request);
    })());
});
