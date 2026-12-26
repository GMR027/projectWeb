// Service Worker de las láminas guardadas (Vplan → «Guardar para usar sin conexión»). Solo controla /vplan/sin-conexion:
// el resto de la plataforma sigue yendo siempre a la red. No guarda nada por su cuenta; lee lo que dejó vplan-offline.js.
const CACHE = 'pwvplan-1', PAGINA = '/vplan/sin-conexion';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', e => {
    const url = new URL(e.request.url);
    if (e.request.method !== 'GET' || url.origin !== location.origin || url.pathname.startsWith('/api/')) return;
    e.respondWith(caches.open(CACHE).then(c => c.match(e.request.mode === 'navigate' ? PAGINA : e.request, { ignoreVary: true })).then(r => r || fetch(e.request)));
});
