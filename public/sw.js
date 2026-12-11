/* Service worker de la tarjeta web (scope /c/). Estrategias:
 *  - /build/* y /brand/*  -> cache-first (activos versionados).
 *  - Navegación /c/{id}   -> network-first con copia offline.
 *  - El token del QR (/token) NUNCA se cachea.
 */
const CACHE = 'barberpass-v2';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);
    if (req.method !== 'GET' || url.origin !== self.location.origin) return;
    if (url.pathname.endsWith('/token') || url.pathname.endsWith('.pkpass')) return;

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/brand/')) {
        event.respondWith(
            caches.match(req).then((hit) => hit || fetch(req).then((res) => {
                if (res.ok) caches.open(CACHE).then((c) => c.put(req, res.clone()));
                return res;
            })),
        );
        return;
    }

    // Solo la página de la tarjeta (/c/{id}). Rutas que redirigen (p. ej. /c/{id}/google -> Google Wallet)
    // NO deben pasar por el service worker: un redirect servido desde aquí da ERR_FAILED.
    if (req.mode === 'navigate' && /^\/c\/[A-Za-z0-9]+\/?$/.test(url.pathname)) {
        event.respondWith(
            fetch(req).then((res) => {
                if (res.ok) {
                    const copy = res.clone();
                    caches.open(CACHE).then((c) => c.put(req, copy));
                }
                return res;
            }).catch(() => caches.match(req)),
        );
    }
});
