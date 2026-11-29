/**
 * Visual and authorization QA for the Workstream A workspaces.
 *
 *   node tools/dev/qa-visual.js --base=http://127.0.0.1:8099 --password=QaPass!2026
 *
 * It signs in through the normal login form (no session injection), then:
 *  - renders every workspace in Arabic RTL and English LTR at 1366, 1024,
 *    768, 390 and 360 CSS pixels, saving a full-page screenshot for each;
 *  - records horizontal overflow, console errors, page errors and failed
 *    requests per render;
 *  - checks that a guardian cannot open another family's child, that a
 *    teacher cannot switch to another teacher's workspace without
 *    `users.manage`, and that office-only data does not reach a portal.
 *
 * Exit code is 1 when a check fails, so this is a real gate, not a report.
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

const BASE = args.base || 'http://127.0.0.1:8099';
const PASSWORD = args.password || 'QaPass!2026';
const OUT = path.resolve(__dirname, '../../storage/qa/shots');
const WIDTHS = [1366, 1024, 768, 390, 360];
const LOCALES = ['ar', 'en'];
const ONLY = String(args.only || '').split(',').map((s) => s.trim()).filter(Boolean);

const WORKSPACES = [
  { path: '/portal', name: 'workspace-hub' },
  { path: '/portal/teacher', name: 'teacher-portal' },
  { path: '/portal/family', name: 'family-portal' },
  { path: '/portal/student?student_id=1', name: 'student-portal' },
  { path: '/student-affairs', name: 'student-affairs' },
  { path: '/exams/administration', name: 'exam-administration' },
  // Curriculum: the seeded QA plan (id 1) has one unit, one lesson and a
  // recorded lesson, so this screenshots real coverage rather than an empty
  // state. Both the list and the detail are checked.
  { path: '/curriculum', name: 'curriculum' },
  { path: '/curriculum/1', name: 'curriculum-plan' },
  // The rest of the administrative surface, at the two widths that actually
  // catch defects: desktop and a phone. Each is a real screen a member of
  // staff opens, not a placeholder.
  { path: '/students', name: 'students' },
  { path: '/students/create', name: 'student-create' },
  { path: '/admissions', name: 'admissions' },
  { path: '/attendance', name: 'attendance' },
  { path: '/timetable', name: 'timetable' },
  { path: '/homework', name: 'homework' },
  { path: '/projects', name: 'projects' },
  { path: '/exams', name: 'exams' },
  { path: '/finance', name: 'finance' },
  { path: '/reports', name: 'reports' },
  { path: '/calendar', name: 'calendar' },
  { path: '/notifications', name: 'notifications' },
  // The detail screens that the earlier sweeps left unswept (REQ-20.5): a real
  // learner profile, an exam score sheet with the correction card, the settings
  // screens, and the front office register / detail / visitor log.
  { path: '/students/1', name: 'student-profile' },
  { path: '/exams/1/scores', name: 'exam-scores' },
  { path: '/settings/profile', name: 'settings-profile' },
  { path: '/settings/roles', name: 'settings-roles' },
  { path: '/front-office', name: 'front-office' },
  { path: '/front-office/requests/1', name: 'front-office-detail' },
  { path: '/front-office/visitors', name: 'front-office-visitors' },
  { path: '/gate', name: 'gate-board' },
  { path: '/gate/students/1', name: 'gate-student' },
];

// The Baccalaureate screens added in the second pass. Their ids come from the
// disposable QA fixture (storage/qa/seed-bac-visual.php), so the sweep covers
// the real screens with real data instead of an empty state or a skipped URL.
try {
  const bac = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../storage/qa/bac-visual.json'), 'utf8'));
  if (bac.student) {
    WORKSPACES.push(
      { path: '/baccalaureate', name: 'baccalaureate' },
      { path: '/baccalaureate/' + bac.student, name: 'baccalaureate-detail' },
      { path: '/students/' + bac.student + '/track-change', name: 'baccalaureate-track-change' },
      { path: '/students/' + bac.student + '/exceptions', name: 'baccalaureate-exceptions' }
    );
  }
} catch (err) {
  console.log('Baccalaureate visual fixture not found; those screens are skipped');
}

const CONFIDENTIAL = 'QA CONFIDENTIAL';
const OTHER_CHILD = 'QA Learner Five';
const WITHHELD_EXAM = 'QA Term 1 Draft';

let failures = 0;
function check(condition, label, detail = '') {
  if (condition) {
    console.log('  ok    ' + label);
    return;
  }
  failures++;
  console.log('  FAIL  ' + label + (detail ? ' — ' + detail : ''));
}

async function login(context, username) {
  const page = await context.newPage();
  await page.goto(BASE + '/login', { waitUntil: 'load' });
  await page.fill('#username', username);
  await page.fill('#password', PASSWORD);
  await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.press('#password', 'Enter')]);
  if (!page.url().includes('/dashboard')) {
    throw new Error('Login failed for ' + username + ': ' + page.url());
  }
  return page;
}

async function setLocale(page, locale) {
  await page.goto(BASE + '/lang?to=' + locale, { waitUntil: 'load' });
}

/**
 * Horizontal overflow that the reader can actually reach: elements outside the
 * viewport whose ancestors do not clip or scroll them. A table inside
 * .table-responsive is intentionally scrollable, so it is not a defect.
 */
const overflowProbe = () => {
  const vw = document.documentElement.clientWidth;
  const offenders = [];
  const clipped = (el) => {
    let node = el.parentElement;
    while (node && node !== document.body) {
      const style = getComputedStyle(node);
      if (['auto', 'scroll', 'hidden', 'clip'].includes(style.overflowX)) return true;
      node = node.parentElement;
    }
    return false;
  };
  document.querySelectorAll('body *').forEach((el) => {
    const rect = el.getBoundingClientRect();
    if (rect.width <= 0 || rect.height <= 0) return;
    if (getComputedStyle(el).position === 'fixed') return;
    if (rect.right > vw + 1 || rect.left < -1) {
      if (clipped(el)) return;
      offenders.push({
        tag: el.tagName.toLowerCase(),
        cls: String(el.className || '').slice(0, 60),
        left: Math.round(rect.left),
        right: Math.round(rect.right),
        width: Math.round(rect.width),
      });
    }
  });
  return {
    viewport: vw,
    documentWidth: document.documentElement.scrollWidth,
    dir: document.documentElement.getAttribute('dir'),
    offenders: offenders.slice(0, 6),
  };
};

(async () => {
  if (!fs.existsSync(OUT)) fs.mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch();
  const report = { renders: [], authorization: [] };

  console.log('Visual QA — signed in through the application login form');
  console.log('='.repeat(60));

  for (const locale of LOCALES) {
    for (const width of WIDTHS) {
      const context = await browser.newContext({ viewport: { width, height: 900 } });
      const page = await login(context, 'qa_admin');
      await setLocale(page, locale);

      for (const workspace of WORKSPACES) {
        if (ONLY.length > 0 && !ONLY.includes(workspace.name)) continue;
        if ((workspace.widths || WIDTHS).indexOf(width) === -1) continue;
        const errors = [];
        const pageErrors = [];
        const failedRequests = [];
        const onConsole = (message) => {
          if (message.type() === 'error') errors.push(message.text().slice(0, 200));
        };
        const onPageError = (error) => pageErrors.push(String(error).slice(0, 200));
        const onFailed = (request) => failedRequests.push(request.url().slice(0, 200));
        page.on('console', onConsole);
        page.on('pageerror', onPageError);
        page.on('requestfailed', onFailed);

        const response = await page.goto(BASE + workspace.path, { waitUntil: 'load' });
        await page.waitForTimeout(250);
        const probe = await page.evaluate(overflowProbe);
        const file = path.join(OUT, `${workspace.name}-${locale}-${width}.png`);
        await page.screenshot({ path: file, fullPage: true });

        const status = response ? response.status() : 0;
        const label = `${workspace.name} ${locale} ${width}px`;
        check(status === 200, `${label}: renders 200`, 'status ' + status);
        check(probe.dir === (locale === 'ar' ? 'rtl' : 'ltr'), `${label}: document direction`, 'dir=' + probe.dir);
        check(
          probe.documentWidth <= probe.viewport + 1 && probe.offenders.length === 0,
          `${label}: no horizontal overflow`,
          JSON.stringify(probe.offenders)
        );
        check(errors.length === 0, `${label}: no console errors`, errors.join(' | '));
        check(pageErrors.length === 0, `${label}: no page errors`, pageErrors.join(' | '));
        check(failedRequests.length === 0, `${label}: no failed requests`, failedRequests.join(' | '));

        report.renders.push({
          workspace: workspace.name,
          locale,
          width,
          status,
          file: path.relative(path.resolve(__dirname, '../..'), file).replace(/\\/g, '/'),
          ...probe,
          errors,
          pageErrors,
          failedRequests,
        });

        page.off('console', onConsole);
        page.off('pageerror', onPageError);
        page.off('requestfailed', onFailed);
      }

      await context.close();
    }
  }

  // ── authorization ────────────────────────────────────────────────────────
  console.log('');
  console.log('Authorization and cross-student isolation');
  console.log('='.repeat(60));

  const accounts = [
    {
      user: 'qa_parent',
      label: 'guardian',
      expect: [
        ['/portal/family', 200],
        ['/portal/family?student_id=5', 200],
        ['/portal/student', 403],
        ['/student-affairs', 403],
        ['/exams/administration', 403],
      ],
      forbid: [CONFIDENTIAL, WITHHELD_EXAM],
    },
    {
      user: 'TQA001',
      label: 'teacher',
      expect: [
        ['/portal/teacher', 200],
        ['/portal/teacher?teacher_id=2', 200],
        ['/student-affairs', 403],
        ['/exams/administration', 200],
      ],
      forbid: ['QA Teacher Two'],
    },
    {
      user: 'SQA001',
      label: 'student',
      expect: [
        ['/portal/student', 200],
        ['/portal/family', 403],
        ['/student-affairs', 403],
      ],
      forbid: [CONFIDENTIAL, WITHHELD_EXAM, 'QA Learner Two'],
    },
    {
      user: 'qa_affairs',
      label: 'student affairs officer',
      expect: [
        ['/student-affairs', 200],
        ['/portal/family', 403],
      ],
      forbid: [],
    },
    {
      user: 'qa_admin',
      label: 'administrator',
      expect: [
        ['/portal/teacher', 200],
        ['/portal/family', 200],
        ['/portal/student', 200],
        ['/student-affairs', 200],
        ['/exams/administration', 200],
      ],
      forbid: [],
    },
  ];

  for (const account of accounts) {
    const context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
    const page = await login(context, account.user);
    for (const [target, expected] of account.expect) {
      const response = await page.goto(BASE + target, { waitUntil: 'load' });
      const status = response ? response.status() : 0;
      check(status === expected, `${account.label}: ${target} → ${expected}`, 'got ' + status);
      const body = await page.locator('body').innerText();
      for (const forbidden of account.forbid) {
        check(
          !body.includes(forbidden),
          `${account.label}: ${target} does not expose "${forbidden}"`
        );
      }
      report.authorization.push({ account: account.user, target, status });
    }

    // The guardian page must list only the guardian's own children.
    if (account.user === 'qa_parent') {
      const response = await page.goto(BASE + '/portal/family?student_id=5', { waitUntil: 'load' });
      const body = await page.locator('body').innerText();
      check(response.status() === 200, 'guardian: foreign child id still renders the allowed child');
      check(!body.includes(OTHER_CHILD), 'guardian: another family\'s child is not shown');
      const childLinks = await page.locator('a[href*="student_id="]').count();
      check(childLinks >= 3, 'guardian: own children remain selectable', 'links=' + childLinks);
    }

    await context.close();
  }

  await browser.close();
  const reportPath = path.join(OUT, 'visual-report.json');
  fs.writeFileSync(reportPath, JSON.stringify(report, null, 2));
  console.log('');
  console.log('Screenshots: ' + OUT);
  console.log('Report: ' + reportPath);
  console.log(failures === 0 ? 'PASS: visual and authorization checks' : `FAIL: ${failures} check(s)`);
  process.exit(failures === 0 ? 0 : 1);
})().catch((error) => {
  console.error(error);
  process.exit(2);
});
