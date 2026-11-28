const CACHE_NAME = 'qr-iutecp-v6';
const STATIC_ASSETS = [
    '/index.php',
    '/assets/css/style.css',
    '/script.js',
    '/favicon.ico',
    '/assets/img/logoIUTECP_azul.png',
    '/assets/img/k-listo-foto.png',
    '/assets/img/k-listo-happy.png',
    '/assets/icons/icon-192.png',
    '/assets/icons/icon-512.png',
    '/assets/icons/icon-maskable-192.png',
    '/assets/icons/icon-maskable-512.png',
    '/assets/icons/apple-touch-icon.png',
    '/manifest.php'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            return Promise.allSettled(
                STATIC_ASSETS.map((url) => cache.add(url))
            );
        })
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => {
            return Promise.all(
                keys.map((key) => {
                    if (key !== CACHE_NAME) {
                        return caches.delete(key);
                    }
                })
            );
        })
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);

    if (url.pathname.match(/\.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2)$/i) || url.pathname === '/manifest.php') {
        event.respondWith(
            caches.match(request).then((cachedResponse) => {
                if (cachedResponse) {
                    fetch(request).then((networkResponse) => {
                        if (networkResponse && networkResponse.status === 200) {
                            caches.open(CACHE_NAME).then((cache) => cache.put(request, networkResponse));
                        }
                    }).catch(() => {});
                    return cachedResponse;
                }
                return fetch(request).then((networkResponse) => {
                    if (!networkResponse || networkResponse.status !== 200 || networkResponse.type !== 'basic') {
                        return networkResponse;
                    }
                    const responseToCache = networkResponse.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(request, responseToCache));
                    return networkResponse;
                }).catch(() => {
                    if (url.pathname.match(/\.(png|jpg|jpeg|gif|ico|svg)$/i)) {
                        return caches.match('/favicon.ico');
                    }
                    return new Response('Recurso no disponible offline', { status: 503 });
                });
            })
        );
        return;
    }

    event.respondWith(
        fetch(request).catch(() => {
            return caches.match(request).then((cachedResponse) => {
                if (cachedResponse) return cachedResponse;
                return caches.match('/index.php');
            });
        })
    );
});
