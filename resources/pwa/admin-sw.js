// Service worker del panel del barbero (/admin/). Solo hace la app instalable y muestra
// una pantalla sin conexión. NUNCA guarda en caché páginas ni respuestas: tienen datos
// de clientes y tokens CSRF.
const OFFLINE = `<!doctype html><html lang="es"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>Sin conexión</title>
<style>body{font-family:system-ui,sans-serif;background:#f4f1ec;color:#1f1a17;display:grid;place-items:center;min-height:100vh;margin:0;text-align:center;padding:24px}
a{display:inline-block;margin-top:16px;padding:12px 20px;border-radius:12px;background:#4A0F1A;color:#fff;text-decoration:none;font-weight:600}</style></head>
<body><div><p style="font-size:40px;margin:0">📶</p><h1 style="font-size:22px">Sin conexión</h1>
<p>Para sellar hace falta internet. Revisa el wifi o los datos y vuelve a intentarlo.</p>
<a href="/admin/escaner">Reintentar</a></div></body></html>`;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') return; // el resto va directo a la red
    event.respondWith(
        fetch(event.request).catch(() => new Response(OFFLINE, {
            headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' },
        })),
    );
});
