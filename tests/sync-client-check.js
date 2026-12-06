'use strict';
/*
 * Nizam -- PWA sync client acceptance (Phase 5c).
 *
 * Verifies in a real browser against a running dev server:
 *   1. The device registers through the session door and holds a lease.
 *   2. Pull mirrors role-scoped school data into IndexedDB.
 *   3. An offline attendance sheet queues operations -- labelled LOCAL,
 *      never confirmed -- and the offline workspace shows them.
 *   4. Reconnect pushes them; only the server's answer marks them accepted.
 *   5. A duplicate student/date comes back CONFLICTED with the server row,
 *      and an admin resolves it from the workspace (accept_local).
 *   6. An expired lease refuses new offline work; a foreign action is
 *      not permitted by the lease snapshot.
 *   7. Sign-out deletes the whole local mirror.
 *
 * Usage: node tests/sync-client-check.js --base=http://127.0.0.1:8093
 *          --user=admin --password=... [--headless]
 */

const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');

const args = Object.fromEntries(process.argv.slice(2).map((a) => {
  const m = a.match(/^--([^=]+)(?:=(.*))?$/);
  return m ? [m[1], m[2] === undefined ? true : m[2]] : [];
}));
const BASE = args.base || 'http://127.0.0.1:8093';
const USER = args.user || 'admin';
const PASSWORD = args.password || 'HttpSuite!2026';
const HEADLESS = !!args.headless;
const FIXTURES = path.join(__dirname, 'sync-client-fixtures.php');

const results = [];
function check(name, pass, detail) {
  results.push({ name, pass });
  console.log(`${pass ? 'PASS' : 'FAIL'}: ${name}${detail ? ` -- ${detail}` : ''}`);
}

function php(...argv) {
  return execFileSync('php', [FIXTURES, ...argv], { encoding: 'utf8' });
}

async function signIn(page) {
  await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
  await page.fill('#username', USER);
  await page.fill('#password', PASSWORD);
  await Promise.all([
    page.waitForURL(/dashboard|portal|login/, { timeout: 20000 }).catch(() => null),
    page.click('button[type="submit"]'),
  ]);
  await page.waitForFunction(() => !!navigator.serviceWorker.controller, null, { timeout: 20000 });
}

async function outbox(page) {
  return page.evaluate(() => window.NizamSync.outbox());
}

async function waitFor(page, fn, timeout = 20000) {
  const start = Date.now();
  for (;;) {
    if (await fn()) { return true; }
    if (Date.now() - start > timeout) { return false; }
    await page.waitForTimeout(400);
  }
}

(async () => {
  const fixture = JSON.parse(php('before'));
  if (!fixture.students.length) { throw new Error('fixture picked no students'); }
  let browser;
  try {
    browser = await chromium.launch({ headless: HEADLESS });
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await ctx.newPage();
    await signIn(page);

    // 1. Device registration + lease through the session door.
    await page.evaluate(() => window.NizamSync.ready);
    const state1 = await page.evaluate(() => window.NizamSync.status());
    check('PWA device registered with a lease', !!(state1.device && state1.device.device_uid),
      state1.device ? state1.device.device_uid : 'none');
    check('lease is valid and carries attendance.record',
      state1.leaseValid && state1.device.lease.operations.includes('attendance.record'));
    check('lease snapshot carries permission codes',
      Array.isArray(state1.device.lease.permissions) && state1.device.lease.permissions.length > 0);

    // 2. Pull mirrors school data locally.
    await page.evaluate(() => window.NizamSync.syncNow());
    const students = await page.evaluate(() => window.NizamSync.entities('students'));
    const state2 = await page.evaluate(() => window.NizamSync.status());
    check('pull mirrored students into IndexedDB', students.length > 0, `${students.length} rows`);
    check('client sequence advanced', state2.state.sequence > 0, `seq=${state2.state.sequence}`);
    const minimized = students.every((row) =>
      !('national_id' in row.payload) && !('phone' in row.payload) && !('religion' in row.payload));
    check('local mirror carries minimized payloads only', minimized);

    // Precache covers the new scripts.
    const cached = await page.evaluate(async () => {
      const names = await caches.keys();
      const staticName = names.find((n) => n.endsWith('-static'));
      if (!staticName) { return []; }
      const keys = await (await caches.open(staticName)).keys();
      return keys.map((k) => new URL(k.url).pathname);
    });
    check('precache contains sync-client.js', cached.includes('/assets/js/sync-client.js'));
    check('precache contains sync-workspace.js', cached.includes('/assets/js/sync-workspace.js'));

    // 3. Workspace renders online, then the attendance sheet is visited so
    //    the worker can serve it offline.
    await page.goto(`${BASE}/sync/workspace`, { waitUntil: 'load' });
    await page.waitForFunction(() => {
      const el = document.querySelector('[data-field="device"]');
      return el && el.textContent !== '—';
    }, null, { timeout: 15000 });
    check('workspace shows the registered device', true);

    const sheetUrl = `${BASE}/attendance?class_id=${fixture.classId}&date=${fixture.date}`;
    await page.goto(sheetUrl, { waitUntil: 'load' });
    const hasHook = await page.evaluate(() =>
      !!document.querySelector('form[data-sync-attendance][data-offline-queue="off"]'));
    check('attendance sheet carries the sync hook', hasHook);

    await ctx.setOffline(true);
    await page.goto(sheetUrl, { waitUntil: 'load' }).catch(() => null);
    const offlineSheet = await page.evaluate(() =>
      !!document.querySelector('form[data-sync-attendance]'));
    check('attendance sheet readable offline', offlineSheet);

    const targets = fixture.students.slice(0, 2);
    for (const id of targets) {
      await page.click(`label[for="s${id}_absent"]`);
    }
    await page.evaluate(() => document.querySelector('form[data-sync-attendance]').requestSubmit());
    const queuedOk = await waitFor(page, async () => {
      const rows = await outbox(page);
      return rows.filter((r) => r.status === 'queued').length === targets.length;
    });
    const rows3 = await outbox(page);
    check('offline marks queued as operations', queuedOk,
      rows3.map((r) => `${r.action}:${r.status}`).join(','));
    check('nothing is accepted before the server answers',
      rows3.every((r) => r.status === 'queued'));
    const toastText = await page.evaluate(() => {
      const el = document.querySelector('.n-queue-toast');
      return el ? el.textContent : '';
    });
    check('offline toast says saved locally, not confirmed',
      /محليًا|locally/i.test(toastText) && !/تم التسجيل|recorded successfully/i.test(toastText),
      toastText.slice(0, 80));

    // The offline workspace shows the same queued operations.
    await page.goto(`${BASE}/sync/workspace`, { waitUntil: 'load' }).catch(() => null);
    const workspaceRendered = await waitFor(page, () => page.evaluate(() => {
      const badges = document.querySelectorAll('[data-sync-outbox] .badge');
      return badges.length > 0;
    }), 15000);
    const workspaceOffline = await page.evaluate(() => {
      const notice = document.querySelector('[data-sync-offline-notice]');
      const badges = Array.from(document.querySelectorAll('[data-sync-outbox] .badge'))
        .map((b) => b.textContent);
      return { noticeVisible: notice ? !notice.hidden : false, badges };
    });
    check('offline workspace renders the outbox', workspaceRendered);
    check('offline workspace notice visible', workspaceOffline.noticeVisible);
    check('queued operations badged local in workspace',
      workspaceOffline.badges.length >= targets.length &&
      workspaceOffline.badges.every((b) => /محلي|Local/i.test(b)),
      workspaceOffline.badges.join('|'));

    // 4. Reconnect: the server accepts, and only then the badge changes.
    await ctx.setOffline(false);
    await page.evaluate(() => window.NizamSync.syncNow());
    const acceptedOk = await waitFor(page, async () => {
      const rows = await outbox(page);
      return rows.filter((r) => r.status === 'accepted').length === targets.length;
    });
    check('operations accepted after reconnect', acceptedOk);
    const serverRows = JSON.parse(php('verify'));
    const absentOnServer = serverRows.filter((r) => r.status === 'absent').map((r) => Number(r.student_id));
    check('server holds the synced attendance',
      targets.every((id) => absentOnServer.includes(id)), JSON.stringify(serverRows));

    // 5. Conflict: the same student/date already exists on the server.
    await page.goto(sheetUrl, { waitUntil: 'load' });
    await ctx.setOffline(true);
    await page.goto(sheetUrl, { waitUntil: 'load' }).catch(() => null);
    await page.click(`label[for="s${targets[0]}_late"]`);
    await page.evaluate(() => document.querySelector('form[data-sync-attendance]').requestSubmit());
    await waitFor(page, async () => (await outbox(page)).some((r) => r.status === 'queued'));
    await ctx.setOffline(false);
    await page.evaluate(() => window.NizamSync.syncNow());
    const conflictOk = await waitFor(page, async () => {
      const rows = await outbox(page);
      return rows.some((r) => r.status === 'conflicted' && r.conflict &&
        r.conflict.reason === 'already_recorded' && r.conflict.server);
    });
    check('duplicate attendance comes back conflicted with the server row', conflictOk);

    await page.goto(`${BASE}/sync/workspace`, { waitUntil: 'load' });
    await page.waitForFunction(() =>
      Array.from(document.querySelectorAll('[data-sync-outbox] .badge'))
        .some((b) => /تعارض|Conflict/i.test(b.textContent)), null, { timeout: 15000 });
    const resolveButtons = await page.evaluate(() =>
      Array.from(document.querySelectorAll('[data-sync-outbox] button'))
        .map((b) => b.textContent));
    check('workspace offers conflict resolution to the admin',
      resolveButtons.some((x) => /اعتمد النسخة المحلية|Apply local version/i.test(x)),
      resolveButtons.join('|'));
    await page.evaluate(() => {
      const button = Array.from(document.querySelectorAll('[data-sync-outbox] button'))
        .find((b) => /اعتمد النسخة المحلية|Apply local version/i.test(b.textContent));
      button.click();
    });
    const resolvedOk = await waitFor(page, async () => {
      const rows = await outbox(page);
      return !rows.some((r) => r.status === 'conflicted');
    });
    check('accept_local resolution closes the conflict', resolvedOk);
    const serverRows2 = JSON.parse(php('verify'));
    const resolvedRow = serverRows2.find((r) => Number(r.student_id) === targets[0]);
    check('server record now carries the resolved local status',
      !!resolvedRow && resolvedRow.status === 'late', JSON.stringify(resolvedRow));

    // 6. Lease enforcement on the device side. The foreign-action refusal
    //    is checked first, while the lease is still valid.
    const foreignRefusal = await page.evaluate(() =>
      window.NizamSync.enqueue('students.delete', {}));
    check('lease snapshot does not permit foreign actions',
      foreignRefusal.ok === false && foreignRefusal.error === 'not_permitted',
      JSON.stringify(foreignRefusal));
    const leaseRefusal = await page.evaluate(async () => {
      const db = await new Promise((resolve, reject) => {
        const request = indexedDB.open('nizam-sync', 1);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
      });
      await new Promise((resolve, reject) => {
        const tx = db.transaction('meta', 'readwrite');
        const store = tx.objectStore('meta');
        const get = store.get('device');
        get.onsuccess = () => {
          const row = get.result;
          row.value.lease_expires_at = '2000-01-01 00:00:00';
          store.put(row);
        };
        tx.oncomplete = resolve;
        tx.onerror = () => reject(tx.error);
      });
      db.close();
      return window.NizamSync.enqueue('attendance.record', {
        academic_year_id: 1, class_id: 1, student_id: 1,
        record_date: '2099-06-02', status: 'present'
      });
    });
    check('expired lease refuses new offline work',
      leaseRefusal.ok === false && leaseRefusal.error === 'lease_expired',
      JSON.stringify(leaseRefusal));

    // 7. Sign-out deletes the local mirror.
    await page.goto(`${BASE}/notifications`, { waitUntil: 'load' });
    await page.locator('form[action="/logout"]').first().evaluate((f) => f.requestSubmit());
    await page.waitForURL(/login/, { timeout: 15000 }).catch(() => null);
    await page.waitForTimeout(1500);
    const dbs = await page.evaluate(async () => {
      if (indexedDB.databases) { return (await indexedDB.databases()).map((d) => d.name); }
      return ['unknown'];
    });
    check('sign-out deletes the local mirror', !dbs.includes('nizam-sync'), dbs.join(','));

    await browser.close();
    browser = null;
  } finally {
    if (browser) { await browser.close().catch(() => {}); }
    php('after', `--seq=${fixture.startSeq}`);
  }

  const failed = results.filter((r) => !r.pass);
  console.log(`\n${results.length - failed.length}/${results.length} passed`);
  process.exit(failed.length ? 1 : 0);
})().catch((error) => {
  console.error('FATAL', error);
  try { php('after'); } catch (e) { /* best effort */ }
  process.exit(1);
});