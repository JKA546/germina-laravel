/**
 * Germina Progressive Web App Service Worker (public/sw.js)
 *
 * WHAT IS A SERVICE WORKER?
 * A Service Worker is a background browser proxy script that sits between the
 * PWA and the network. It intercepts HTTP requests so Germina loads instantly
 * and remains usable inside highland greenhouses with weak mobile signal.
 *
 * CACHING STRATEGIES USED HERE:
 * 1. Cache-First for Static Assets (HTML, CSS, JS, manifest):
 *    Serves UI files directly from local cache for sub-second startup, while
 *    updating the cache silently in the background.
 * 2. Network-First for API Calls (/api/*):
 *    Farmers need live greenhouse temperature & humidity readings, so we always
 *    try the Laravel server first and fall back to cached JSON only if offline.
 */

const CACHE_NAME = 'germina-static-v1';

const STATIC_ASSETS = [
    '/',
    '/index.html',
    '/batches.html',
    '/checklist.html',
    '/alerts.html',
    '/css/style.css',
    '/js/app.js',
    '/js/api.js',
    '/js/charts.js',
    '/js/offline.js',
    '/manifest.json',
];

/**
 * INSTALL EVENT: Pre-cache all core PWA shell files.
 */
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.addAll(STATIC_ASSETS))
    );
    self.skipWaiting();
});

/**
 * ACTIVATE EVENT: Delete outdated cache versions when `CACHE_NAME` is bumped.
 */
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys
                    .filter((key) => key !== CACHE_NAME)
                    .map((oldKey) => caches.delete(oldKey))
            )
        )
    );
    self.clients.claim();
});

/**
 * FETCH EVENT: Route API requests to Network-First and static assets to Cache-First.
 */
self.addEventListener('fetch', (event) => {
    const { request } = event;

    // Only cache GET requests (POST mutations are queued in localStorage by offline.js)
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    // Strategy 1: Network-First for Laravel API endpoints (/api/*)
    if (url.pathname.startsWith('/api/')) {
        event.respondWith(
            fetch(request)
                .then((networkResponse) => {
                    const clone = networkResponse.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(request, clone));
                    return networkResponse;
                })
                .catch(() => caches.match(request))
        );
        return;
    }

    // Strategy 2: Cache-First with background refresh for static PWA assets
    event.respondWith(
        caches.match(request).then((cachedResponse) => {
            const networkFetch = fetch(request)
                .then((networkResponse) => {
                    if (networkResponse && networkResponse.status === 200) {
                        const clone = networkResponse.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(request, clone));
                    }
                    return networkResponse;
                })
                .catch(() => cachedResponse);

            return cachedResponse || networkFetch;
        })
    );
});

/**
 * BACKGROUND SYNC EVENT: Notify open PWA tabs to flush localStorage checklist drafts.
 */
self.addEventListener('sync', (event) => {
    if (event.tag === 'sync-germina-checklist') {
        event.waitUntil(
            self.clients.matchAll().then((clients) => {
                clients.forEach((client) => client.postMessage({ type: 'SYNC_CHECKLIST' }));
            })
        );
    }
});