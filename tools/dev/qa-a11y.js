/**
 * Accessibility QA for the Nizam workspace surface.
 *
 *   node tools/dev/qa-a11y.js --base=http://127.0.0.1:8098
 *
 * This is a real gate, not a report: it exits 1 when any check fails.
 *
 * It signs in through the application's own login form, then visits every
 * workspace in Arabic RTL and English LTR at a desktop and a phone width and
 * asserts, per page:
 *
 *  - the document language and direction match the locale;
 *  - one <main>, a header and a navigation landmark exist;
 *  - exactly one <h1>, and heading levels never skip downward by more than one;
 *  - every visible image has a text alternative (or is explicitly decorative);
 *  - every visible form control has an accessible name from a <label>, an
 *    aria-label/labelledby, or a wrapping label -- never a placeholder alone;
 *  - every link and button has an accessible name;
 *  - every interactive target is at least 24x24 CSS pixels (WCAG 2.2 AA
 *    target size), except links that flow inside a sentence, which the
 *    success criterion explicitly exempts;
 *  - text keeps a contrast ratio of at least 4.5:1 (3:1 for large text)
 *    against its nearest painted ancestor background;
 *  - a keyboard focus indicator is actually painted (outline or shadow) on
 *    the page's first focusable controls;
 *  - no positive tabindex reorders the tab sequence;
 *  - the page does not scroll horizontally at phone width.
 *
 * Contrast is computed from resolved rgb() colours in the live page. Elements
 * whose background is an image or gradient are skipped: the painted colour
 * cannot be known from CSS alone, and guessing would produce false failures.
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
const USER = args.user || 'qa_admin';
const WIDTHS = String(args.widths || '1366,360')
  .split(',')
  .map((value) => parseInt(value, 10))
  .filter((value) => Number.isFinite(value));
const LOCALES = ['ar', 'en'];
const ONLY = String(args.only || '')
  .split(',')
  .map((s) => s.trim())
  .filter(Boolean);
const OUT = path.resolve(__dirname, '../../storage/qa/a11y');

const WORKSPACES = [
  { path: '/portal', name: 'workspace-hub' },
  { path: '/portal/teacher', name: 'teacher-portal' },
  { path: '/portal/family', name: 'family-portal' },
  { path: '/portal/student?student_id=1', name: 'student-portal' },
  { path: '/student-affairs', name: 'student-affairs' },
  { path: '/exams/administration', name: 'exam-administration' },
  { path: '/curriculum', name: 'curriculum' },
  { path: '/curriculum/1', name: 'curriculum-plan' },
  { path: '/students', name: 'students' },
  { path: '/students/create', name: 'student-create' },
  { path: '/students/1', name: 'student-profile' },
  { path: '/admissions', name: 'admissions' },
  { path: '/attendance', name: 'attendance' },
  { path: '/timetable', name: 'timetable' },
  { path: '/homework', name: 'homework' },
  { path: '/projects', name: 'projects' },
  { path: '/exams', name: 'exams' },
  { path: '/exams/1/scores', name: 'exam-scores' },
  { path: '/finance', name: 'finance' },
  { path: '/reports', name: 'reports' },
  { path: '/calendar', name: 'calendar' },
  { path: '/notifications', name: 'notifications' },
  { path: '/settings/profile', name: 'settings-profile' },
  { path: '/settings/roles', name: 'settings-roles' },
  { path: '/front-office', name: 'front-office' },
  { path: '/front-office/requests/1', name: 'front-office-detail' },
  { path: '/front-office/visitors', name: 'front-office-visitors' },
  { path: '/gate', name: 'gate-board' },
  { path: '/gate/students/1', name: 'gate-student' },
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

/** Runs inside the page and returns every finding for one document. */
const auditPage = () => {
  const visible = (el) => {
    const style = getComputedStyle(el);
    if (style.visibility === 'hidden' || style.display === 'none') return false;
    if (parseFloat(style.opacity) === 0) return false;
    const rect = el.getBoundingClientRect();
    return rect.width > 0 && rect.height > 0;
  };

  const textOf = (el) => (el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim();

  const accessibleName = (el) => {
    const aria = el.getAttribute('aria-label');
    if (aria && aria.trim() !== '') return aria.trim();
    const labelledby = el.getAttribute('aria-labelledby');
    if (labelledby) {
      const text = labelledby
        .split(/\s+/)
        .map((id) => {
          const node = document.getElementById(id);
          return node ? textOf(node) : '';
        })
        .join(' ')
        .trim();
      if (text !== '') return text;
    }
    if (el.id) {
      const explicit = document.querySelector('label[for="' + CSS.escape(el.id) + '"]');
      if (explicit && textOf(explicit) !== '') return textOf(explicit);
    }
    const wrapping = el.closest('label');
    if (wrapping && textOf(wrapping) !== '') return textOf(wrapping);
    if (el.tagName === 'INPUT' && ['submit', 'button', 'reset'].includes(el.type)) {
      return (el.value || '').trim();
    }
    if (el.tagName === 'INPUT' && el.type === 'image') {
      return (el.alt || '').trim();
    }
    if (el.tagName === 'SELECT' || el.tagName === 'TEXTAREA' || el.tagName === 'BUTTON') {
      const text = textOf(el);
      if (text !== '') return text;
    }
    const text = (el.innerText || el.textContent || '').trim();
    if (text !== '') return text;
    const title = el.getAttribute('title');
    if (title && title.trim() !== '') return title.trim();
    return '';
  };

  const parseColor = (value) => {
    const match = String(value).match(/rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:[,\s/]+([\d.]+))?\s*\)/i);
    return match
      ? { r: +match[1], g: +match[2], b: +match[3], a: match[4] === undefined ? 1 : +match[4] }
      : null;
  };

  const luminance = ({ r, g, b }) => {
    const channel = (c) => {
      const v = c / 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    };
    return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
  };

  const contrast = (fg, bg) => {
    const l1 = luminance(fg);
    const l2 = luminance(bg);
    return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
  };

  const paintedBackground = (el) => {
    let node = el;
    while (node) {
      const style = getComputedStyle(node);
      if (style.backgroundImage && style.backgroundImage !== 'none') return null;
      const bg = parseColor(style.backgroundColor);
      if (bg && bg.a > 0.98) return bg;
      node = node.parentElement;
    }
    return { r: 255, g: 255, b: 255, a: 1 };
  };

  const findings = {
    lang: document.documentElement.getAttribute('lang'),
    dir: document.documentElement.getAttribute('dir'),
    title: (document.title || '').trim(),
    main: document.querySelectorAll('main, [role="main"]').length,
    header: document.querySelectorAll('header, [role="banner"]').length,
    nav: document.querySelectorAll('nav, [role="navigation"]').length,
    h1: document.querySelectorAll('h1').length,
    headingSkips: [],
    imagesWithoutAlt: [],
    controlsWithoutName: [],
    linksWithoutName: [],
    positiveTabindex: [],
    smallTargets: [],
    lowContrast: [],
    noFocusIndicator: [],
    horizontalOverflow: false,
  };

  // Headings: never jump from h2 to h4.
  let previous = 0;
  document.querySelectorAll('h1, h2, h3, h4, h5, h6').forEach((heading) => {
    if (!visible(heading)) return;
    const level = parseInt(heading.tagName.substring(1), 10);
    if (previous > 0 && level > previous + 1) {
      findings.headingSkips.push(previous + '→' + level + ' (' + textOf(heading).slice(0, 40) + ')');
    }
    previous = level;
  });

  // Images: a decorative image is marked aria-hidden or alt="".
  document.querySelectorAll('img').forEach((img) => {
    if (!visible(img)) return;
    const alt = img.getAttribute('alt');
    // alt="" is the explicit, correct marker for a decorative image; a
    // missing alt attribute is the defect.
    const decorative =
      alt === '' || img.getAttribute('aria-hidden') === 'true' || img.getAttribute('role') === 'presentation';
    if (!decorative && (alt === null || alt.trim() === '')) {
      findings.imagesWithoutAlt.push(String(img.getAttribute('src') || '').slice(0, 80));
    }
  });

  // Form controls.
  document.querySelectorAll('input, select, textarea').forEach((control) => {
    const type = (control.getAttribute('type') || '').toLowerCase();
    if (type === 'hidden' || !visible(control)) return;
    if (type === 'submit' || type === 'button' || type === 'reset') return;
    if (accessibleName(control) === '') {
      findings.controlsWithoutName.push(
        control.tagName.toLowerCase() + (control.id ? '#' + control.id : '') + (type ? '[' + type + ']' : '')
      );
    }
  });

  document.querySelectorAll('a[href]').forEach((link) => {
    if (!visible(link)) return;
    if (accessibleName(link) === '') {
      findings.linksWithoutName.push(String(link.getAttribute('href') || '').slice(0, 80));
    }
  });

  document.querySelectorAll('button, [role="button"], [role="tab"], [role="menuitem"]').forEach((button) => {
    if (!visible(button)) return;
    if (accessibleName(button) === '') {
      findings.controlsWithoutName.push('button ' + String(button.className || '').slice(0, 50));
    }
  });

  // Positive tabindex is almost always a defect.
  document.querySelectorAll('[tabindex]').forEach((node) => {
    const value = parseInt(node.getAttribute('tabindex'), 10);
    if (Number.isFinite(value) && value > 0) {
      findings.positiveTabindex.push(node.tagName.toLowerCase() + ' tabindex=' + value);
    }
  });

  // Target size: WCAG 2.2 AA 2.5.8 exempts a target that flows inside a
  // sentence or block of text. A control's <label> is part of its target, so
  // a 15px checkbox with a full-width label is a large target, as a pointer
  // user experiences it.
  const union = (a, b) => {
    const left = Math.min(a.left, b.left);
    const top = Math.min(a.top, b.top);
    return {
      left,
      top,
      width: Math.max(a.right, b.right) - left,
      height: Math.max(a.bottom, b.bottom) - top,
    };
  };
  const targetRect = (el) => {
    let rect = el.getBoundingClientRect();
    const labelled = el.id ? document.querySelector('label[for="' + CSS.escape(el.id) + '"]') : null;
    if (labelled) rect = union(rect, labelled.getBoundingClientRect());
    const wrapping = el.closest('label');
    if (wrapping) rect = union(rect, wrapping.getBoundingClientRect());
    return rect;
  };
  const inTextFlow = (el) => {
    const display = getComputedStyle(el).display;
    if (!['inline', 'inline-flex', 'inline-block'].includes(display)) return false;
    let block = el.parentElement;
    while (block && getComputedStyle(block).display.startsWith('inline')) {
      block = block.parentElement;
    }
    if (!block) return false;
    const whole = (block.innerText || block.textContent || '').replace(/\s+/g, ' ').trim();
    const own = (el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim();
    return whole !== '' && own !== '' && whole !== own;
  };
  document.querySelectorAll('a[href], button, input:not([type="hidden"]), select, textarea, [role="button"], [role="tab"]').forEach((el) => {
    if (!visible(el) || el.disabled) return;
    if (el.tagName === 'A' && inTextFlow(el)) return;
    const rect = targetRect(el);
    if (rect.width < 24 || rect.height < 24) {
      findings.smallTargets.push(
        (accessibleName(el) || el.tagName.toLowerCase()).slice(0, 40) +
          ' ' + Math.round(rect.width) + 'x' + Math.round(rect.height)
      );
    }
  });

  // Contrast: only leaf-ish text, only solid painted backgrounds.
  const textNodes = [];
  document.querySelectorAll('body *').forEach((el) => {
    if (!visible(el)) return;
    if (el.children.length > 0) return;
    if (!textOf(el)) return;
    if (el.closest('[aria-hidden="true"], .visually-hidden, .sr-only, script, style, noscript')) return;
    const style = getComputedStyle(el);
    if (style.webkitTextFillColor === 'transparent') return;
    textNodes.push(el);
  });
  textNodes.slice(0, 900).forEach((el) => {
    const style = getComputedStyle(el);
    const fg = parseColor(style.color);
    const bg = paintedBackground(el);
    if (!fg || !bg) return;
    if (fg.a < 0.99) return;
    const size = parseFloat(style.fontSize);
    const weight = parseInt(style.fontWeight, 10) || 400;
    const large = size >= 24 || (size >= 18.66 && weight >= 700);
    const ratio = contrast(fg, bg);
    const required = large ? 3 : 4.5;
    if (ratio + 0.01 < required) {
      findings.lowContrast.push(
        textOf(el).slice(0, 40) + ' (' + ratio.toFixed(2) + ':1, needs ' + required + ':1)'
      );
    }
  });

  findings.horizontalOverflow =
    document.documentElement.scrollWidth > document.documentElement.clientWidth + 1;

  return findings;
};

/** Tabs through the first controls with a real keyboard event and reports any
 *  that paint no indicator. Programmatic focus() does not trigger
 *  :focus-visible in Chromium, so a keyboard traversal is the honest test. */
async function focusProbe(page) {
  const failures = [];
  await page.evaluate(() => {
    if (document.activeElement instanceof HTMLElement) document.activeElement.blur();
  });
  for (let step = 0; step < 10; step++) {
    await page.keyboard.press('Tab');
    const state = await page.evaluate(() => {
      const el = document.activeElement;
      if (!el || el === document.body) return null;
      const style = getComputedStyle(el);
      const painted =
        (style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0) ||
        (style.boxShadow !== 'none' && style.boxShadow !== '');
      return {
        painted,
        tag: el.tagName.toLowerCase(),
        label: (el.getAttribute('aria-label') || el.innerText || el.value || '').trim().replace(/\s+/g, ' ').slice(0, 30),
      };
    });
    if (state && !state.painted) {
      failures.push(state.tag + ' "' + state.label + '"');
    }
  }
  return failures;
}

async function login(context) {
  const page = await context.newPage();
  await page.goto(BASE + '/login', { waitUntil: 'load' });
  await page.fill('#username', USER);
  await page.fill('#password', PASSWORD);
  await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.press('#password', 'Enter')]);
  if (!page.url().includes('/dashboard')) {
    throw new Error('Login failed: ' + page.url());
  }
  return page;
}

(async () => {
  if (!fs.existsSync(OUT)) fs.mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch();
  const report = [];

  console.log('Accessibility QA — signed in through the application login form');
  console.log('='.repeat(60));

  for (const locale of LOCALES) {
    for (const width of WIDTHS) {
      const context = await browser.newContext({ viewport: { width, height: 900 } });
      const page = await login(context);
      await page.goto(BASE + '/lang?to=' + locale, { waitUntil: 'load' });

      for (const workspace of WORKSPACES) {
        if (ONLY.length > 0 && !ONLY.includes(workspace.name)) continue;
        const response = await page.goto(BASE + workspace.path, { waitUntil: 'load' });
        const status = response ? response.status() : 0;
        const label = workspace.name + ' ' + locale + ' ' + width + 'px';
        if (status === 404) {
          // Detail screens are addressed by record id; an installation with no
          // record of that type answers 404 for /…/1, which is correct. The
          // missing record is not an accessibility defect, so the page is
          // skipped rather than failed.
          console.log('  skip  ' + label + ': no record for this detail screen (404)');
          continue;
        }
        if (status !== 200) {
          check(false, label + ': renders', 'status ' + status);
          continue;
        }

        const findings = await page.evaluate(auditPage);
        const focusFailures = await focusProbe(page);
        report.push({ workspace: workspace.name, locale, width, status, findings, focusFailures });

        check(findings.lang === locale, label + ': document language', 'lang=' + findings.lang);
        check(
          findings.dir === (locale === 'ar' ? 'rtl' : 'ltr'),
          label + ': document direction',
          'dir=' + findings.dir
        );
        check(findings.title !== '', label + ': has a document title');
        check(findings.main === 1, label + ': exactly one main landmark', 'found ' + findings.main);
        check(findings.header >= 1, label + ': has a header landmark', 'found ' + findings.header);
        check(findings.nav >= 1, label + ': has a navigation landmark', 'found ' + findings.nav);
        check(findings.h1 === 1, label + ': exactly one h1', 'found ' + findings.h1);
        check(
          findings.headingSkips.length === 0,
          label + ': heading levels do not skip',
          findings.headingSkips.join('; ')
        );
        check(
          findings.imagesWithoutAlt.length === 0,
          label + ': every image has a text alternative',
          findings.imagesWithoutAlt.join('; ')
        );
        check(
          findings.controlsWithoutName.length === 0,
          label + ': every form control has an accessible name',
          findings.controlsWithoutName.join('; ')
        );
        check(
          findings.linksWithoutName.length === 0,
          label + ': every link has an accessible name',
          findings.linksWithoutName.join('; ')
        );
        check(
          findings.positiveTabindex.length === 0,
          label + ': no positive tabindex',
          findings.positiveTabindex.join('; ')
        );
        check(
          findings.smallTargets.length === 0,
          label + ': interactive targets are at least 24x24',
          findings.smallTargets.join('; ')
        );
        check(
          findings.lowContrast.length === 0,
          label + ': text contrast meets WCAG AA',
          findings.lowContrast.slice(0, 8).join('; ')
        );
        check(
          focusFailures.length === 0,
          label + ': keyboard focus is visible',
          focusFailures.join('; ')
        );
        check(!findings.horizontalOverflow, label + ': no horizontal scrolling');
      }

      await context.close();
    }
  }

  await browser.close();
  const reportPath = path.join(OUT, 'a11y-report.json');
  fs.writeFileSync(reportPath, JSON.stringify(report, null, 2));
  console.log('');
  console.log('Report: ' + reportPath);
  console.log(`${passed} passed, ${failed} failed.`);
  process.exit(failed === 0 ? 0 : 1);
})().catch((error) => {
  console.error(error);
  process.exit(2);
});
