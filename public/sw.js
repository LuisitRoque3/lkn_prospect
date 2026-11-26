const CACHE_NAME = 'locknode-crm-v2';
const ASSETS = [
    '/favicon.ico'
];

self.addEventListener('install', event => {
    self.skipWaiting();
    event.waitUntil(
        caches.open(CACHE_NAME).then(cache => {
            return cache.addAll(ASSETS);
        })
    );
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(keys =>
            Promise.all(
                keys.filter(key => key !== CACHE_NAME).map(key => caches.delete(key))
            )
        ).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', event => {
    // Bypasear peticiones de navegación para evitar bugs de redirección en Safari
    if (event.request.mode === 'navigate') {
        return;
    }

    // No interceptar peticiones externas/cross-origin (ej. analytics bloqueados por el navegador)
    const requestUrl = new URL(event.request.url);
    if (requestUrl.origin !== self.location.origin) {
        return;
    }

    event.respondWith(
        caches.match(event.request).then(response => {
            return response || fetch(event.request);
        }).catch(() => Response.error())
    );
});
