/* Cashier System PWA Service Worker */
const CACHE_VERSION = 'cashier-pwa-v5';
const PRECACHE_URLS = [
  '/offline.html',
  '/manifest.webmanifest',
  '/apple-touch-icon.png',
  '/icons/icon-192x192.png',
  '/icons/icon-96x96.png',
  '/icons/icon-512x512.png',
  '/icons/icon-maskable-192x192.png',
  '/icons/icon-maskable-512x512.png',
];

function absUrl(path) {
  if (!path) {
    return undefined;
  }
  try {
    return new URL(path, self.location.origin).href;
  } catch (_) {
    return path;
  }
}

async function precacheSafely(cache, urls) {
  // cache.addAll fails the whole install if any URL 404s (e.g. Apache /icons/ alias).
  await Promise.all(
    urls.map((url) =>
      cache.add(url).catch(() => {
        // ignore missing assets so the worker can still activate
      })
    )
  );
}

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(CACHE_VERSION)
      .then((cache) => precacheSafely(cache, PRECACHE_URLS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) =>
        Promise.all(keys.filter((key) => key !== CACHE_VERSION).map((key) => caches.delete(key)))
      )
      .then(() => self.clients.claim())
  );
});

function isStaticAsset(url) {
  return (
    url.pathname.startsWith('/build/') ||
    url.pathname.startsWith('/icons/') ||
    url.pathname.startsWith('/images/') ||
    url.pathname.startsWith('/fonts/') ||
    /\.(?:js|css|png|jpe?g|gif|svg|ico|webp|woff2?|ttf|eot|map)$/i.test(url.pathname)
  );
}

function shouldBypass(url) {
  return (
    url.pathname.startsWith('/api/') ||
    url.pathname.startsWith('/sanctum/') ||
    url.pathname.startsWith('/livewire/') ||
    url.pathname.startsWith('/_ignition/') ||
    url.pathname.startsWith('/telescope/') ||
    url.pathname === '/sw.js'
  );
}

async function cacheFirst(request) {
  const cache = await caches.open(CACHE_VERSION);
  const cached = await cache.match(request);
  if (cached) {
    fetch(request)
      .then((response) => {
        if (response && response.ok) {
          cache.put(request, response.clone());
        }
      })
      .catch(() => {});
    return cached;
  }

  const response = await fetch(request);
  if (response && response.ok) {
    cache.put(request, response.clone());
  }
  return response;
}

async function networkFirstNavigation(request) {
  try {
    const response = await fetch(request);
    return response;
  } catch (error) {
    const offline = await caches.match('/offline.html');
    return offline || Response.error();
  }
}

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') {
    return;
  }

  const url = new URL(request.url);
  if (url.origin !== self.location.origin || shouldBypass(url)) {
    return;
  }

  if (request.mode === 'navigate') {
    event.respondWith(networkFirstNavigation(request));
    return;
  }

  if (isStaticAsset(url)) {
    event.respondWith(cacheFirst(request));
  }
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

self.addEventListener('push', (event) => {
  let payload = {
    title: 'نظام الكاشير',
    body: 'لديك إشعار جديد',
    icon: absUrl('/icons/icon-192x192.png'),
    badge: absUrl('/icons/icon-96x96.png'),
    data: { url: '/' },
    dir: 'rtl',
    lang: 'ar',
  };

  try {
    if (event.data) {
      const parsed = event.data.json();
      payload = { ...payload, ...parsed };
    }
  } catch (error) {
    try {
      payload.body = event.data ? event.data.text() : payload.body;
    } catch (_) {
      // keep defaults
    }
  }

  const title = payload.title || 'نظام الكاشير';
  const options = {
    body: payload.body || '',
    icon: absUrl(payload.icon) || absUrl('/icons/icon-192x192.png'),
    badge: absUrl(payload.badge) || absUrl('/icons/icon-96x96.png'),
    data: payload.data || { url: '/' },
    dir: payload.dir || 'rtl',
    lang: payload.lang || 'ar',
    tag: payload.tag || `cashier-webpush-${Date.now()}`,
    renotify: payload.renotify !== false,
    requireInteraction: !!payload.requireInteraction,
    vibrate: payload.vibrate || [160, 80, 160],
  };

  if (payload.image) {
    options.image = absUrl(payload.image);
  }

  event.waitUntil(
    self.registration.showNotification(title, options).catch(() =>
      // Last resort: bare notification so Chrome still surfaces something.
      self.registration.showNotification(title, {
        body: options.body,
        data: options.data,
        tag: options.tag,
        renotify: true,
      })
    )
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = (event.notification.data && event.notification.data.url) || '/';

  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
      for (const client of clientList) {
        if ('focus' in client) {
          client.focus();
          if ('navigate' in client) {
            return client.navigate(targetUrl);
          }
          return undefined;
        }
      }
      if (clients.openWindow) {
        return clients.openWindow(targetUrl);
      }
      return undefined;
    })
  );
});
