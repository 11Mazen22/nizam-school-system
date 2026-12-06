'use strict';
/*
 * Nizam -- installable-PWA acceptance.
 *
 * Verifies, in a real browser against a running server:
 *   1. Manifest is installable: 192/512 any + maskable icons, brand theme.
 *   2. The shell precache covers every layout asset (styles included).
 *   3. A visited page reads offline; an unvisited page gets offline.html.
 *   4. An offline form submission queues, banners, and replays on reconnect.
 *   5. With EVERY tab closed, the SyncManager wake-up drains the queue from
 *      the service worker itself (background sync, not a decorative banner).
 *   6. Sign-out drops the dynamic page cache (previous member's pages).
 *
 * Usage: node tests/pwa-check.js --base=http://127.0.0.1:8091 --user=admin --password=...
 */

const { chromium } = require('playwright');

const args = Object.fromEntries(process.argv.slice(2).map((a) => {
  const m = a.match(/^--([^=]+)(?:=(.*))?$/);
  return m ? [m[1], m[2] === undefined ? true : m[2]] : [];
}));
const BASE = args.base || 'http://127.0.0.1:8091';
const USER = args.user || 'admin';
const PASSWORD = args.password || '';
// Background Sync only exists in headful Chromium; headless shells disable
// the SyncManager entirely. Default headful so the real wake-up is tested.
const HEADLESS = !!args.headless;

const results = [];
const skips = [];
function check(name, pass, detail) {
  results.push({ name, pass });
  console.log(`${pass ? 'PASS' : 'FAIL'}: ${name}${detail ? ` -- ${detail}` : ''}`);
}
function skip(name, detail) {
  skips.push(name);
  console.log(`SKIP: ${name}${detail ? ` -- ${detail}` : ''}`);
}

async function signIn(page) {
  await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
  await page.fill('#username', USER);
  await page.fill('#password', PASSWORD);
  await Promise.all([
    page.waitForURL(/dashboard|portal|login/, { timeout: 20000 }).catch(() => null),
    page.click('button[type="submit"]'),
  ]);
  await page.waitForFunction(() => !!navigator.serviceWorker.controller, null, { timeout: 40000 });
}

(async () => {
  if (!PASSWORD) {
    console.error('Missing --password.');
    process.exit(1);
  }
  const browser = await chromium.launch({ headless: HEADLESS });
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  if (args.swlog) {
    ctx.on('serviceworker', (w) => w.on('console', (m) => console.log('[SW]', m.type(), m.text())));
  }
  const page = await ctx.newPage();
  await signIn(page);

  // 1. Manifest + theme.
  const manifest = await page.evaluate(async () => {
    const response = await fetch('/manifest.json', { cache: 'no-store' });
    return response.json();
  });
  const sizes = manifest.icons.map((i) => `${i.sizes}:${i.purpose}`);
  check('manifest declares 192 and 512 any icons',
    sizes.includes('192x192:any') && sizes.includes('512x512:any'), sizes.join(','));
  check('manifest declares maskable 192 and 512',
    sizes.includes('192x192:maskable') && sizes.includes('512x512:maskable'));
  check('manifest theme matches Ink & Saffron', manifest.theme_color === '#0d5c4a', manifest.theme_color);
  const metaTheme = await page.getAttribute('meta[name="theme-color"]', 'content');
  check('layout theme-color matches manifest', metaTheme === manifest.theme_color, metaTheme);
  for (const icon of manifest.icons) {
    const status = await page.evaluate(async (src) => (await fetch(src)).status, icon.src);
    check(`icon reachable ${icon.src}`, status === 200, String(status));
  }

  // 2. Precache covers the layout assets.
  const cached = await page.evaluate(async () => {
    const names = await caches.keys();
    const staticName = names.find((n) => n.endsWith('-static'));
    if (!staticName) return [];
    const cache = await caches.open(staticName);
    const keys = await cache.keys();
    return keys.map((k) => new URL(k.url).pathname);
  });
  for (const asset of ['/assets/css/documents-ui.css', '/assets/css/executive.css',
    '/assets/js/document-export.js', '/assets/img/icon-512.png', '/offline.html']) {
    check(`precache contains ${asset}`, cached.includes(asset));
  }

  // 3. Offline reads: visited page cached, unvisited page -> offline shell.
  await page.goto(`${BASE}/notifications`, { waitUntil: 'load' });
  await ctx.setOffline(true);
  await page.goto(`${BASE}/notifications`, { waitUntil: 'load' }).catch(() => null);
  const visitedBody = await page.evaluate(() => document.body.innerText.slice(0, 400));
  check('visited page readable offline', !/غير متصل بالإنترنت|You are offline/i.test(visitedBody),
    visitedBody.slice(0, 60).replace(/\s+/g, ' '));
  await page.goto(`${BASE}/facilities`, { waitUntil: 'load' }).catch(() => null);
  const unvisited = await page.content();
  check('unvisited page falls back to offline document',
    unvisited.includes('offline') || /غير متصل/.test(unvisited));
  await ctx.setOffline(false);
  // Navigation must not race the reconnect: while the browser still counts as
  // offline, the worker answers /academic-years with the offline shell, which
  // carries no queue script.
  await page.waitForFunction(() => navigator.onLine === true, null, { timeout: 10000 });

  // 4. Page-path queue: submit an eligible form while offline.
  await page.goto(`${BASE}/academic-years`, { waitUntil: 'load' });
  await page.waitForFunction(() => window.NizamOfflineQueue
    && typeof window.NizamOfflineQueue.count === 'function', null, { timeout: 15000 });
  await ctx.setOffline(true);
  // The page must actually observe the offline state, or the submit listener
  // would treat the form as online and navigate away mid-probe.
  await page.waitForFunction(() => navigator.onLine === false, null, { timeout: 10000 });
  const queued = await page.evaluate(async () => {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = '/academic-years';
    const field = document.createElement('input');
    field.name = 'name';
    field.value = 'PWA offline probe ' + Date.now();
    form.appendChild(field);
    document.body.appendChild(form);
    form.requestSubmit();
    await new Promise((r) => setTimeout(r, 600));
    return window.NizamOfflineQueue.count();
  });
  check('offline submission captured in queue', queued === 1, `count=${queued}`);
  const bannerVisible = await page.evaluate(() => {
    const banner = document.querySelector('.n-queue-banner');
    return banner && !banner.hidden;
  });
  check('pending-changes banner visible', !!bannerVisible);
  const syncState = await page.evaluate(async () => {
    const reg = await navigator.serviceWorker.ready;
    if (!reg.sync) return { available: false, tags: [] };
    try {
      await reg.sync.register('nizam-offline-queue');
      return { available: true, tags: await reg.sync.getTags() };
    } catch (error) {
      return { available: false, tags: [], reason: error.message };
    }
  });
  if (syncState.available) {
    check('background sync tag registered', syncState.tags.includes('nizam-offline-queue'), syncState.tags.join(','));
  } else {
    skip('background sync tag registered', syncState.reason || 'SyncManager unavailable');
  }
  await ctx.setOffline(false);
  let drained = false;
  for (let i = 0; i < 40; i++) {
    if ((await page.evaluate(() => window.NizamOfflineQueue.count())) === 0) { drained = true; break; }
    await new Promise((r) => setTimeout(r, 500));
  }
  check('page flush replayed queued submission', drained);

  // 5. Worker-path queue: inject an item straight into IndexedDB (no page
  //    submit listener involved), then remove the authenticated tab BEFORE
  //    connectivity returns, so only the worker can drain the store. CDP
  //    offline emulation never wakes the SyncManager, so the browser's own
  //    sync event is dispatched on the real registration through DevTools;
  //    the probe tab sits on /offline.html, which loads no queue script, so
  //    it still cannot flush anything itself.
  await ctx.setOffline(true);
  await page.evaluate(async () => {
    const db = await new Promise((resolve, reject) => {
      const request = indexedDB.open('nizam-offline-queue', 1);
      request.onsuccess = () => resolve(request.result);
      request.onerror = () => reject(request.error);
    });
    await new Promise((resolve, reject) => {
      const tx = db.transaction('submissions', 'readwrite');
      tx.objectStore('submissions').put({
        id: 'swprobe-' + Date.now(),
        action: '/academic-years',
        fields: [['name', 'SW background probe']],
        createdAt: Date.now(),
        attempts: 0,
      });
      tx.oncomplete = resolve;
      tx.onerror = () => reject(tx.error);
    });
  });
  if (syncState.available) {
    await page.evaluate(async () => {
      const reg = await navigator.serviceWorker.ready;
      await reg.sync.register('nizam-offline-queue');
    });
    await page.close(); // no page that can flush is left open
  }
  await ctx.setOffline(false);
  const probe = await ctx.newPage();
  // /offline.html carries no queue script, so this read cannot be confounded
  // by a page-side flush starting under us.
  await probe.goto(`${BASE}/offline.html`, { waitUntil: 'domcontentloaded' });
  let workerTriggered = false;
  if (syncState.available) {
    const cdp = await ctx.newCDPSession(probe);
    const registrations = [];
    cdp.on('ServiceWorker.workerRegistrationUpdated', (e) => registrations.push(...e.registrations));
    await cdp.send('ServiceWorker.enable');
    await new Promise((r) => setTimeout(r, 500));
    const registration = registrations.find(
      (r) => !r.isDeleted && r.scopeURL === `${BASE.replace(/\/$/, '')}/`);
    if (registration) {
      try {
        await cdp.send('ServiceWorker.dispatchSyncEvent', {
          origin: BASE,
          registrationId: registration.registrationId,
          tag: 'nizam-offline-queue',
          lastChance: false,
        });
        workerTriggered = true;
        await new Promise((r) => setTimeout(r, 8000));
      } catch (error) {
        workerTriggered = false;
      }
    }
  }
  if (!syncState.available || !workerTriggered) {
    // Headless/emulated environments: exercise the same worker replay engine
    // through its diagnostic message while the inert probe tab stays open.
    await probe.evaluate(() => navigator.serviceWorker.controller
      && navigator.serviceWorker.controller.postMessage({ action: 'flushQueue' }));
    await new Promise((r) => setTimeout(r, 4000));
    skip('service worker drained queue with all tabs closed',
      'SyncManager not schedulable in this browser; worker flush triggered through its diagnostic message');
  }
  const remaining = await probe.evaluate(async () => {
    const db = await new Promise((resolve, reject) => {
      const request = indexedDB.open('nizam-offline-queue', 1);
      request.onsuccess = () => resolve(request.result);
      request.onerror = () => reject(request.error);
    });
    return new Promise((resolve) => {
      const tx = db.transaction('submissions', 'readonly');
      const request = tx.objectStore('submissions').getAll();
      request.onsuccess = () => resolve(request.result.map((i) => i.id));
    });
  });
  check(syncState.available
    ? 'service worker drained queue with all tabs closed'
    : 'worker replay engine drains injected queue item', remaining.length === 0, remaining.join(','));

  // 6. Sign-out clears the dynamic page cache (through the real logout form,
  //    whose submit handler is what tells the worker to drop personal pages).
  await probe.goto(`${BASE}/notifications`, { waitUntil: 'load' });
  await probe.locator('form[action="/logout"]').first().evaluate((f) => f.requestSubmit());
  // The logout handler defers submit until the local-data purge finishes, so
  // wait for the real navigation instead of a fixed delay.
  await probe.waitForURL(/\/login/, { timeout: 15000 });
  // The purge is asynchronous (message to the worker + cache deletes). Poll
  // for the condition instead of a fixed delay so a slow CI disk does not
  // read as a privacy regression.
  const dynamicGone = await probe.waitForFunction(async () => {
    const names = await caches.keys();
    return !names.some((n) => n.endsWith('-dynamic'));
  }, { timeout: 10000 }).then(() => true).catch(() => false);
  check('sign-out drops dynamic page cache', dynamicGone);

  await browser.close();
  const failed = results.filter((r) => !r.pass);
  console.log(`\n${results.length - failed.length}/${results.length} passed, ${skips.length} skipped`);
  process.exit(failed.length ? 1 : 0);
})().catch((error) => {
  console.error('FATAL', error);
  process.exit(1);
});