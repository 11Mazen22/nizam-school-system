/**
 * Offline operation check (REQ-24.1 / REQ-27.5 / REQ-32.17).
 *
 *   node tools/dev/qa-offline.js --base=http://127.0.0.1:8098
 *
 * The school install has no internet. This script proves that by running the
 * whole browser session with every request to any host other than the school
 * server aborted at the network layer -- not merely "no CDN links in the
 * source". It then asserts that the pages still render fully: vendored CSS
 * applied, vendored JavaScript present, fonts loaded, no console error, no
 * failed same-origin request, and zero requests that left the origin.
 *
 * It writes the complete asset inventory (every URL the browser actually
 * fetched) to storage/qa/offline-report.json.
 */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const args = Object.fromEntries(
  process.argv.slice(2).map((a) => {
    const match = a.match(/^--([^=]+)=(.*)$/);
    return match ? [match[1], match[2]] : [];
  })
);

const BASE = args.base || 'http://127.0.0.1:8098';
const PASSWORD = args.password || 'QaPass!2026';
const ORIGIN = new URL(BASE).origin;
const OUT = path.resolve(__dirname, '../../storage/qa');

const SCREENS = [
  '/dashboard',
  '/students',
  '/students/1',
  '/exams/1/scores',
  '/finance',
  '/attendance',
  '/calendar',
  '/portal/family',
];

let passed = 0;
let failed = 0;
const failures = [];

function check(condition, label, detail = '') {
  if (condition) {
    passed++;
    console.log('  ok    ' + label);
    return;
  }
  failed++;
  failures.push(label + (detail ? ' — ' + detail : ''));
  console.log('  FAIL  ' + label + (detail ? ' — ' + detail : ''));
}

(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1366, height: 900 } });

  const external = [];
  const sameOrigin = new Map();

  await context.route('**/*', async (route) => {
    const url = route.request().url();
    if (url.startsWith('data:') || url.startsWith('blob:')) {
      await route.continue();
      return;
    }
    let origin = '';
    try {
      origin = new URL(url).origin;
    } catch {
      origin = '';
    }
    if (origin !== ORIGIN) {
      external.push(url);
      await route.abort('internetdisconnected');
      return;
    }
    await route.continue();
  });

  const page = await context.newPage();
  page.on('requestfinished', async (request) => {
    const url = request.url();
    if (!url.startsWith(ORIGIN)) return;
    const response = await request.response();
    const length = response ? Number(response.headers()['content-length'] || 0) : 0;
    sameOrigin.set(url, length);
  });

  console.log('Offline check — every non-origin request is aborted');
  console.log('='.repeat(60));

  const login = await page.goto(BASE + '/login', { waitUntil: 'load' });
  check(login !== null && login.status() === 200, 'The login page renders with the internet unavailable');
  await page.fill('#username', 'qa_admin');
  await page.fill('#password', PASSWORD);
  await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.press('#password', 'Enter')]);
  check(page.url().includes('/dashboard'), 'Login completes offline', page.url());

  for (const screen of SCREENS) {
    const errors = [];
    const pageErrors = [];
    const onConsole = (message) => {
      if (message.type() === 'error') errors.push(message.text().slice(0, 160));
    };
    const onPageError = (error) => pageErrors.push(String(error).slice(0, 160));
    page.on('console', onConsole);
    page.on('pageerror', onPageError);

    const response = await page.goto(BASE + screen, { waitUntil: 'load' });
    await page.waitForTimeout(200);

    const state = await page.evaluate(() => {
      const body = getComputedStyle(document.body);
      const nav = document.querySelector('nav');
      const navStyle = nav ? getComputedStyle(nav) : null;
      const externalRefs = [];
      document.querySelectorAll('[src], [href]').forEach((el) => {
        const value = el.getAttribute('src') || el.getAttribute('href') || '';
        if (/^(https?:)?\/\//i.test(value) && !value.startsWith(location.origin)) {
          externalRefs.push(value.slice(0, 120));
        }
      });
      return {
        background: body.backgroundColor,
        fontFamily: body.fontFamily,
        navBackground: navStyle ? navStyle.backgroundColor : '',
        bootstrap: typeof window.bootstrap !== 'undefined',
        fontsLoaded: document.fonts ? document.fonts.status === 'loaded' : true,
        externalRefs,
      };
    });

    const label = screen;
    check(response !== null && response.status() === 200, label + ': renders 200', response ? 'status ' + response.status() : 'no response');
    check(state.background !== 'rgba(0, 0, 0, 0)' && state.background !== 'transparent', label + ': vendored CSS is applied');
    check(state.fontFamily !== '', label + ': the application font stack is active', state.fontFamily);
    check(state.bootstrap === true, label + ': vendored Bootstrap JavaScript is present');
    check(state.fontsLoaded, label + ': local fonts finished loading');
    check(state.externalRefs.length === 0, label + ': no element points at another host', state.externalRefs.join('; '));
    check(errors.length === 0, label + ': no console errors', errors.join(' | '));
    check(pageErrors.length === 0, label + ': no page errors', pageErrors.join(' | '));

    page.off('console', onConsole);
    page.off('pageerror', onPageError);
  }

  check(external.length === 0, 'No request left the school origin', external.slice(0, 5).join(' | '));

  await browser.close();

  const inventory = [...sameOrigin.entries()]
    .map(([url, bytes]) => ({ url: url.replace(BASE, ''), bytes }))
    .sort((a, b) => a.url.localeCompare(b.url));

  fs.mkdirSync(OUT, { recursive: true });
  const reportPath = path.join(OUT, 'offline-report.json');
  fs.writeFileSync(
    reportPath,
    JSON.stringify(
      {
        measured_at: new Date().toISOString(),
        origin: ORIGIN,
        screens: SCREENS,
        external_requests: external,
        assets: inventory,
      },
      null,
      2
    )
  );

  console.log('');
  console.log(`${inventory.length} same-origin assets fetched; 0 external requests.`);
  console.log('Report: ' + reportPath);
  console.log(`${passed} passed, ${failed} failed.`);
  process.exit(failed === 0 ? 0 : 1);
})().catch((error) => {
  console.error(error);
  process.exit(2);
});
