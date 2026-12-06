/**
 * Nizam School System - Service Worker
 * Provides offline capability, smart caching, and background sync
 * Version: 1.0.0
 */

const CACHE_VERSION = 'nizam-v1.8.3-authmail';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const DYNAMIC_CACHE = `${CACHE_VERSION}-dynamic`;
const IMAGE_CACHE = `${CACHE_VERSION}-images`;

// Assets that should always be cached (offline-first).
//
// Only genuinely STATIC, non-personalized files belong here. Role-guarded
// pages ('/', '/login', '/dashboard') used to be listed here and were
// prefetched by the install step: an anonymous install fetched them, the
// role guard answered with a redirect to /login, and the Cache API then
// stored the LOGIN page under the '/dashboard' key (cache poisoning) while
// the install also fired a burst of parallel, session-touching requests
// around every fresh sign-in. Role-gated pages are served by the runtime
// network-first strategy instead, which is the correct offline architecture
// for private school data.
const STATIC_ASSETS = [
  '/assets/css/app.css',
  '/assets/css/theme.css',
  '/assets/css/components.css',
  '/assets/css/fonts.css',
  '/assets/css/auth.css',
  '/assets/css/documents-ui.css',
  '/assets/css/executive.css',
  '/assets/img/hadaba-logo.png',
  '/assets/img/icon-192.png',
  '/assets/img/icon-512.png',
  '/assets/img/maskable-512.png',
  '/assets/img/badge-72.png',
  '/assets/js/app.js',
  '/assets/js/confirm.js',
  '/assets/js/offline-queue.js',
  '/assets/js/sync-client.js',
  '/assets/js/sync-workspace.js',
  '/assets/js/document-export.js',
  '/assets/js/dashboard.js',
  '/assets/js/recover-admin.js',
  '/assets/vendor/chartjs/chart.umd.min.js',
  '/manifest.json',
  '/assets/vendor/jquery/jquery.min.js',
  '/assets/vendor/bootstrap/css/bootstrap.min.css',
  '/assets/vendor/bootstrap/css/bootstrap.rtl.min.css',
  '/assets/vendor/bootstrap/js/bootstrap.bundle.min.js',
  '/assets/fonts/Inter-Regular.woff2',
  '/assets/fonts/Inter-Medium.woff2',
  '/assets/fonts/Inter-SemiBold.woff2',
  '/assets/fonts/Inter-Bold.woff2',
  '/assets/fonts/IBMPlexSansArabic-Regular.woff2',
  '/assets/fonts/IBMPlexSansArabic-Medium.woff2',
  '/assets/fonts/IBMPlexSansArabic-SemiBold.woff2',
  '/assets/fonts/IBMPlexSansArabic-Bold.woff2',
  '/assets/fonts/alexandria-arabic.woff2',
  '/assets/fonts/manrope-latin.woff2',
  '/offline.html'
];

// Cache limits to prevent storage overflow
const CACHE_LIMITS = {
  dynamic: 50,    // Max 50 dynamic pages
  images: 100     // Max 100 images
};

/**
 * Install Event - Cache static assets
 */
self.addEventListener('install', (event) => {
  console.log('[SW] Installing service worker...');

  event.waitUntil(
    caches.open(STATIC_CACHE)
      .then((cache) => {
        console.log('[SW] Caching static assets');
        // Added one by one on purpose: cache.addAll() rejects the WHOLE
        // batch when a single asset is missing or fails, which would leave
        // the worker with no precached shell at all. One missing file must
        // never cost the school its offline support.
        return Promise.allSettled(
          STATIC_ASSETS.map((asset) => cache.add(asset))
        ).then((results) => {
          const failed = results.filter((r) => r.status === 'rejected').length;
          if (failed > 0) {
            console.warn(`[SW] ${failed} static asset(s) could not be cached`);
          }
        });
      })
      .then(() => {
        console.log('[SW] Static assets cached successfully');
        return self.skipWaiting(); // Activate immediately
      })
      .catch((error) => {
        console.error('[SW] Failed to cache static assets:', error);
        return self.skipWaiting();
      })
  );
});

/**
 * Activate Event - Clean up old caches
 */
self.addEventListener('activate', (event) => {
  console.log('[SW] Activating service worker...');
  
  event.waitUntil(
    caches.keys()
      .then((cacheNames) => {
        return Promise.all(
          cacheNames
            .filter((cacheName) => {
              // Delete caches that don't match current version
              return cacheName.startsWith('nizam-') && !cacheName.startsWith(CACHE_VERSION);
            })
            .map((cacheName) => {
              console.log('[SW] Deleting old cache:', cacheName);
              return caches.delete(cacheName);
            })
        );
      })
      .then(() => {
        console.log('[SW] Service worker activated');
        return self.clients.claim(); // Take control immediately
      })
  );
});

/**
 * Fetch Event - Smart caching strategy
 */
self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);

  // Skip non-GET requests and chrome-extension requests
  if (request.method !== 'GET' || url.protocol === 'chrome-extension:') {
    return;
  }

  // Login/setup/recovery pages carry live CSRF and session state. Serving a
  // cached copy can show a stale "no active code" banner or submit an expired
  // CSRF token, so these routes are deliberately network-only and are never
  // available as an offline snapshot. Sync pulls are network-only for the
  // same privacy reason (see isSyncEndpoint).
  if (isSensitivePage(url) || isSyncEndpoint(url)) {
    event.respondWith(networkOnly(request));
  } else if (isStaticAsset(url)) {
    // JS/CSS: stale-while-revalidate. cacheFirst() would happily serve a
    // years-old cached app.js/app.css forever if the browser's own SW
    // update check ever gets delayed (it frequently is -- SW update checks
    // are throttled and only run on navigation) -- there would be no error,
    // no console warning, just a site silently stuck on old code after a
    // real fix has already shipped. This still returns the cached response
    // instantly (same offline guarantee), but always fires a background
    // fetch that updates the cache for next time.
    event.respondWith(staleWhileRevalidate(request, STATIC_CACHE));
  } else if (isImage(url)) {
    // Images: Cache-first with cleanup
    event.respondWith(cacheFirst(request, IMAGE_CACHE, CACHE_LIMITS.images));
  } else if (isAPIRequest(url)) {
    // API answers are per-member JSON (bell counts, scheduled jobs) with no
    // offline value -- the sync engine keeps the mirrored data in IndexedDB.
    // Caching them would leave another member's payload in the shared cache
    // if a sign-out purge raced an in-flight poll, so they are never stored.
    event.respondWith(networkOnly(request));
  } else {
    // HTML pages: Network-first with cache fallback
    event.respondWith(networkFirst(request, DYNAMIC_CACHE, CACHE_LIMITS.dynamic));
  }
});

/** Network-only for live authentication/recovery state; never cache fallback. */
async function networkOnly(request) {
  return fetch(request, { cache: 'no-store' });
}

/**
 * Cache-first strategy: Check cache, fallback to network
 */
async function cacheFirst(request, cacheName, limit = null) {
  try {
    const cachedResponse = await caches.match(request);
    if (cachedResponse) {
      console.log('[SW] Cache hit:', request.url);
      return cachedResponse;
    }

    console.log('[SW] Cache miss, fetching:', request.url);
    const networkResponse = await fetch(request);
    
    if (networkResponse.ok) {
      const cache = await caches.open(cacheName);
      
      // Apply cache limit if specified
      if (limit) {
        await trimCache(cacheName, limit);
      }
      
      cache.put(request, networkResponse.clone());
    }
    
    return networkResponse;
  } catch (error) {
    console.error('[SW] Cache-first failed:', error);
    return createOfflineResponse();
  }
}

/**
 * Stale-while-revalidate: return the cached response immediately if one
 * exists (instant load, works offline), while always kicking off a network
 * fetch in the background to refresh the cache for the *next* request. A
 * fetch failure (offline) is silently ignored here -- the cached response
 * already answered this request either way.
 */
async function staleWhileRevalidate(request, cacheName) {
  const cache = await caches.open(cacheName);

  // Pages request versioned URLs (?v=<mtime>) while install precaches the
  // bare path. Matching by full URL would therefore never hit the precache
  // and a freshly installed school could open the app offline with NO
  // stylesheet at all. One canonical entry per path fixes both the offline
  // hit and unbounded duplicate versions.
  const url = new URL(request.url);
  const key = new Request(url.origin + url.pathname);

  const cachedResponse = await cache.match(key) || await cache.match(request, { ignoreSearch: true });

  const networkFetch = fetch(request)
    .then((networkResponse) => {
      if (networkResponse.ok) {
        cache.put(key, networkResponse.clone());
      }
      return networkResponse;
    })
    .catch(() => null);

  if (cachedResponse) {
    networkFetch.catch(() => {}); // let it update the cache in the background; ignore errors
    return cachedResponse;
  }

  const networkResponse = await networkFetch;
  return networkResponse || createOfflineResponse();
}

/**
 * Network-first strategy: Try network, fallback to cache
 */
async function networkFirst(request, cacheName, limit = null) {
  try {
    const networkResponse = await fetch(request);

    // A redirect that the role guard answered (private page -> /login) is
    // FOLLOWED by fetch(), so the response arrives as a normal 200 -- the
    // login page. Storing it under the private page's URL would hand the
    // next visitor (or the next offline session) someone else's page, so a
    // response that arrived via a redirect is never cached.
    if (networkResponse.ok && !networkResponse.redirected && networkResponse.type !== 'opaqueredirect') {
      const cache = await caches.open(cacheName);

      // Apply cache limit if specified
      if (limit) {
        await trimCache(cacheName, limit);
      }

      cache.put(request, networkResponse.clone());
    }

    return networkResponse;
  } catch (error) {
    console.log('[SW] Network failed, checking cache:', request.url);

    const cachedResponse = await caches.match(request);
    if (cachedResponse) {
      console.log('[SW] Cache fallback used');
      return cachedResponse;
    }

    console.error('[SW] Network-first failed:', error);
    // The precached offline document is the real offline page; the inline
    // response below is only the last-resort fallback for the rare case
    // where even /offline.html is not in the cache.
    const offlinePage = await caches.match('/offline.html');
    return offlinePage || createOfflineResponse();
  }
}

/**
 * Trim cache to specified limit (LRU eviction)
 */
async function trimCache(cacheName, maxItems) {
  const cache = await caches.open(cacheName);
  const keys = await cache.keys();
  
  if (keys.length > maxItems) {
    // Delete oldest entries
    const deleteCount = keys.length - maxItems;
    await Promise.all(
      keys.slice(0, deleteCount).map(request => cache.delete(request))
    );
    console.log(`[SW] Trimmed ${deleteCount} items from ${cacheName}`);
  }
}

/**
 * Helper functions to identify request types
 */
function isStaticAsset(url) {
  return url.pathname.match(/\.(css|js|woff2?|ttf|eot)$/);
}

function isImage(url) {
  return url.pathname === '/logo' ||
         url.pathname.includes('/photo') ||
         url.pathname.includes('/avatar') ||
         Boolean(url.pathname.match(/\.(png|jpg|jpeg|gif|svg|webp|ico)$/i));
}

function isAPIRequest(url) {
  return url.pathname.startsWith('/api/') || 
         url.pathname.includes('/notifications/api') ||
         url.pathname.includes('/scheduled/');
}

function isSensitivePage(url) {
  return url.pathname === '/login' ||
         url.pathname === '/csrf-token' ||
         url.pathname === '/forgot-password' ||
         url.pathname === '/reset-password' ||
         url.pathname === '/recover' ||
         url.pathname.startsWith('/recover/') ||
         url.pathname === '/setup' ||
         url.pathname.startsWith('/setup/');
}

/**
 * Sync data endpoints answer with the signed-in member's own change stream.
 * Caching that response would hand a later offline session (or one that
 * outlived a sign-out purge by milliseconds) another user's records, and a
 * stale change set is not a useful offline page anyway -- the sync engine
 * already keeps the mirrored data in IndexedDB. The workspace page itself is
 * a real offline surface and stays cacheable.
 */
function isSyncEndpoint(url) {
  return url.pathname === '/sync/pull' ||
         url.pathname === '/sync/status' ||
         url.pathname === '/api/v1/sync/pull';
}

/**
 * Create offline fallback response
 *
 * Last resort only: the precached /offline.html is served first (it is the
 * real offline document and carries the school's design plus both
 * languages). This inline copy exists for the rare case where even that
 * file is not cached, so it must still look like the product rather than
 * like a browser error page.
 */
function createOfflineResponse() {
  return new Response(
    `<!DOCTYPE html>
    <html lang="ar" dir="rtl">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>غير متصل بالإنترنت — هضبة الأهرام الثانوية</title>
      <style>
        body {
          font-family: "IBM Plex Sans Arabic", "Inter", system-ui, -apple-system, "Segoe UI", sans-serif;
          display: flex;
          align-items: center;
          justify-content: center;
          min-height: 100vh;
          margin: 0;
           background: #f5f6fb;
           color: #101828;
          text-align: center;
          padding: 20px;
        }
        .offline-container {
          max-width: 460px;
          padding: 28px 24px;
          background: #fff;
          border: 1px solid #e4eaf2;
          border-radius: 18px;
          box-shadow: 0 10px 30px rgba(23, 32, 51, .075);
        }
        .offline-icon {
          width: 64px;
          height: 64px;
          margin: 0 auto 18px;
          padding: 17px;
          border-radius: 18px;
          color: #a76610;
          background: #fff6e6;
          opacity: 1;
        }
        h1 {
          font-size: 1.3rem;
          margin-bottom: 10px;
        }
        p {
          color: #64748b;
          line-height: 1.6;
        }
        button {
           background: #0d5c4a;
           color: white;
           border: 1px solid #0d5c4a;
          padding: 10px 20px;
          border-radius: 10px;
          font-weight: 600;
          margin-top: 20px;
          cursor: pointer;
          font-size: 0.95rem;
        }
        button:hover {
          background: #0a4a3b;
          border-color: #0a4a3b;
        }
        button:focus-visible {
          outline: 2px solid #0d5c4a;
          outline-offset: 2px;
        }
      </style>
    </head>
    <body>
      <div class="offline-container">
        <svg class="offline-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636a9 9 0 010 12.728m0 0l-2.829-2.829m2.829 2.829L21 21M15.536 8.464a5 5 0 010 7.072m0 0l-2.829-2.829m-4.243 2.829a4.978 4.978 0 01-1.414-2.83m-1.414 5.658a9 9 0 01-2.167-9.238m7.824 2.167a1 1 0 111.414 1.414m-1.414-1.414L3 3m8.293 8.293l1.414 1.414"/>
        </svg>
        <h1>أنت غير متصل بالإنترنت</h1>
        <p>يبدو أن اتصالك بالشبكة قد انقطع. الصفحات التي زرتها سابقًا ما زالت متاحة.</p>
        <button onclick="window.location.reload()">إعادة المحاولة</button>
      </div>
    </body>
    </html>`,
    {
      status: 503,
      statusText: 'Service Unavailable',
      headers: new Headers({
        'Content-Type': 'text/html; charset=utf-8',
        'Cache-Control': 'no-store'
      })
    }
  );
}

/**
 * Background sync: replay the offline write queue with no tab open.
 *
 * The page-side queue (offline-queue.js) replays on reconnect while a tab is
 * open. When the browser regains connectivity with every tab closed, the
 * SyncManager wakes this worker instead, and the same IndexedDB store is
 * drained here under the SAME cross-tab Web Lock the page uses, so the two
 * replays can never interleave. The protocol is identical: fresh CSRF token,
 * X-Nizam-Queue-Id idempotency header, 204/ok removes the item, an auth
 * refusal stops the flush and leaves the work for the next sign-in.
 */
const QUEUE_DB = 'nizam-offline-queue';
const QUEUE_STORE = 'submissions';
const QUEUE_LOCK = 'nizam-offline-queue:flush';
const QUEUE_SYNC_TAG = 'nizam-offline-queue';

function openQueueDb() {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open(QUEUE_DB, 1);
    request.onupgradeneeded = () => {
      const db = request.result;
      if (!db.objectStoreNames.contains(QUEUE_STORE)) {
        db.createObjectStore(QUEUE_STORE, { keyPath: 'id' });
      }
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}

function queueRequest(mode, operation) {
  return openQueueDb().then((db) => new Promise((resolve, reject) => {
    const tx = db.transaction(QUEUE_STORE, mode);
    const request = operation(tx.objectStore(QUEUE_STORE));
    tx.oncomplete = () => resolve(request ? request.result : undefined);
    tx.onerror = () => reject(tx.error);
    tx.onabort = () => reject(tx.error);
  }));
}

function queueAll() {
  return queueRequest('readonly', (store) => store.getAll());
}

function queueRemove(id) {
  return queueRequest('readwrite', (store) => store.delete(id));
}

function announceQueueChange() {
  try {
    const channel = new BroadcastChannel('nizam-offline-queue');
    channel.postMessage({ type: 'changed' });
    channel.close();
  } catch (error) { /* BroadcastChannel unavailable; tabs refresh on focus */ }
}

async function replayItem(item, token) {
  const body = new URLSearchParams();
  item.fields.forEach((pair) => body.append(pair[0], pair[1]));
  body.set('_csrf_token', token);

  const response = await fetch(item.action, {
    method: 'POST',
    credentials: 'same-origin',
    redirect: 'follow',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'X-Nizam-Queue-Id': item.id
    },
    body: body.toString()
  });
  if (response.status === 204 || response.ok) {
    return 'sent';
  }
  if (response.status === 419 || (response.url || '').indexOf('/login') !== -1) {
    return 'auth';
  }
  return 'failed';
}

async function flushQueueInBackground() {
  const run = async () => {
    const items = (await queueAll()).sort((a, b) => (a.createdAt || 0) - (b.createdAt || 0));
    if (!items.length) {
      return 'empty';
    }
    const tokenResponse = await fetch('/csrf-token', {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'Accept': 'application/json' }
    });
    if (!tokenResponse.ok) {
      return 'auth';
    }
    const tokenBody = await tokenResponse.json();
    const token = tokenBody && typeof tokenBody.token === 'string' ? tokenBody.token : null;
    if (!token) {
      return 'auth';
    }

    let changed = false;
    for (const item of items) {
      let result;
      try {
        result = await replayItem(item, token);
      } catch (error) {
        return changed ? 'partial-network' : 'network';
      }
      if (result === 'auth') {
        return changed ? 'partial-auth' : 'auth';
      }
      await queueRemove(item.id);
      changed = true;
    }
    return changed ? 'sent' : 'empty';
  };

  // ifAvailable: a tab already flushing owns the lock; this wake-up then
  // stands down instead of queueing behind it and replaying twice.
  if (self.navigator.locks && typeof self.navigator.locks.request === 'function') {
    return self.navigator.locks.request(
      QUEUE_LOCK,
      { mode: 'exclusive', ifAvailable: true },
      (lock) => (lock ? run() : Promise.resolve('locked'))
    );
  }
  return run();
}

self.addEventListener('sync', (event) => {
  if (event.tag !== QUEUE_SYNC_TAG) {
    return;
  }
  event.waitUntil(
    flushQueueInBackground().then((outcome) => {
      announceQueueChange();
      // A network failure must reject so the SyncManager retries with its
      // own backoff; an auth refusal resolves -- retrying cannot fix it.
      if (outcome === 'network' || outcome === 'partial-network') {
        throw new Error('offline queue replay interrupted by network');
      }
    })
  );
});

/**
 * Push Notification Event
 */
self.addEventListener('push', (event) => {
  console.log('[SW] Push notification received');
  
  const data = event.data ? event.data.json() : {};
  const title = data.title || 'Hadaba Al-Ahram Language School';
  const options = {
    body: data.body || 'You have a new notification',
    icon: '/assets/img/icon-192.png',
    badge: '/assets/img/badge-72.png',
    vibrate: [200, 100, 200],
    tag: data.tag || 'default',
    requireInteraction: data.requireInteraction || false,
    data: data.data || {},
    actions: data.actions || []
  };
  
  event.waitUntil(
    self.registration.showNotification(title, options)
  );
});

/**
 * Notification Click Event
 */
self.addEventListener('notificationclick', (event) => {
  console.log('[SW] Notification clicked:', event.notification.tag);
  
  event.notification.close();
  
  const url = event.notification.data.url || '/notifications';
  
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true })
      .then((clientList) => {
        // Check if app is already open
        for (const client of clientList) {
          if (client.url === url && 'focus' in client) {
            return client.focus();
          }
        }
        // Open new window if not
        if (clients.openWindow) {
          return clients.openWindow(url);
        }
      })
  );
});

/**
 * Message Event - Communication with main thread
 */
self.addEventListener('message', (event) => {
  console.log('[SW] Message received:', event.data);
  
  if (event.data.action === 'skipWaiting') {
    self.skipWaiting();
  }
  
  if (event.data.action === 'clearCache') {
    event.waitUntil(
      caches.keys().then((cacheNames) => {
        return Promise.all(
          cacheNames.map((cacheName) => caches.delete(cacheName))
        );
      })
    );
  }

  if (event.data.action === 'flushQueue') {
    // Diagnostic/manual wake-up for the same replay the SyncManager runs;
    // used by acceptance tooling where headless browsers disable sync.
    event.waitUntil(flushQueueInBackground().then(() => announceQueueChange()));
  }

  if (event.data.action === 'clearSyncData') {
    // Sign-out: the local mirror holds the leaving member's school data and
    // queued operations. Deleting the whole database means the next person
    // on this machine starts with an empty device, online or offline.
    event.waitUntil(new Promise((resolve) => {
      const request = indexedDB.deleteDatabase('nizam-sync');
      request.onsuccess = () => resolve();
      request.onerror = () => resolve();
      request.onblocked = () => resolve();
    }));
  }

  if (event.data.action === 'clearDynamic') {
    // Sign-out: the dynamic cache holds rendered pages of the user who just
    // left -- those are personal data. Dropping them means the next person
    // to use this machine, online or offline, never sees the previous
    // user's pages. Static assets and images stay cached.
    event.waitUntil(
      caches.delete(DYNAMIC_CACHE)
        .then(() => console.log('[SW] Dynamic page cache cleared on sign-out'))
        .catch((error) => console.error('[SW] Could not clear dynamic cache:', error))
    );
  }
});

console.log('[SW] Service Worker loaded successfully');
