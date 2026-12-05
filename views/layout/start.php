<?php
/**
 * Authenticated Nizam application shell.
 *
 * @var string $pageTitle
 * @var bool|null $suppressPageTitle
 */
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Middleware\CsrfMiddleware;
use App\Repositories\SchoolRepository;

// Named for the layout, not "$school": this file runs inside the view's own
// scope, and a platform screen already passes its selected school as $school.
$layoutSchool = (new SchoolRepository())->full();
$schoolName = $layoutSchool === null
    ? __('app.name')
    : (currentLocale() === 'ar' ? $layoutSchool['name_ar'] : $layoutSchool['name']);
$logoUrl = !empty($layoutSchool['logo_path']) ? '/logo' : '/assets/img/hadaba-logo.png';

$allAcademicYears = hasPermission('academic_years.manage')
    ? (new \App\Repositories\AcademicYearRepository())->all()
    : [];

$navItemsList = navItems();
$navGroups = [
    'main' => 'nav.group.main',
    'executive' => 'nav.group.executive',
    'academic' => 'nav.group.academic',
    'people' => 'nav.group.people',
    'operations' => 'nav.group.operations',
    'welfare' => 'nav.group.welfare',
    'business' => 'nav.group.business',
    'portals' => 'nav.group.portals',
    'reports' => 'nav.group.reports',
    'system' => 'nav.group.system',
];
$visibleNavGroups = [];
foreach ($navItemsList as $item) {
    // A navigation entry may name one permission or several. Several means
    // "any of these": the workspace hub is for every portal identity, and
    // spelling that as four separate entries would put four doors in the
    // sidebar where there is one.
    $navItemPermission = $item['permission'];
    $navItemAllowed = $navItemPermission === null;
    foreach ((array) $navItemPermission as $code) {
        if (hasPermission((string) $code)) {
            $navItemAllowed = true;
            break;
        }
    }
    if ($navItemAllowed) {
        $visibleNavGroups[$item['group']][] = $item;
    }
}

$navIconByKey = array_column($navItemsList, 'icon', 'key');
// The Executive Office owns one sidebar entry; all of its screens map back to
// that entry so the subnav, not the platform sidebar, carries the module.
$sidebarActiveNav = str_starts_with((string) ($activeNav ?? ''), 'executive') ? 'executive' : (string) ($activeNav ?? '');
$pageIcon = $navIconByKey[$sidebarActiveNav] ?? 'dashboard';
$activeNavItem = null;
foreach ($navItemsList as $item) {
    if ($sidebarActiveNav === $item['key']) {
        $activeNavItem = $item;
        break;
    }
}

// The top bar names the workspace the page belongs to. Main-group screens are
// already identified by the product itself, so their breadcrumb stops at the
// page instead of repeating a generic group label.
$pageGroup = null;
if ($activeNavItem !== null && $activeNavItem['group'] !== 'main' && isset($navGroups[$activeNavItem['group']])) {
    $pageGroup = __($navGroups[$activeNavItem['group']]);
}

// Role codes are stable database keys; the shell shows the reader-facing name
// in the active locale and falls back to the code only when no key exists.
$roleLabel = static function (string $code): string {
    $key = 'roles.' . $code;
    $translated = __($key);
    return $translated === $key ? ucfirst($code) : $translated;
};

$quickActions = [];
if (hasPermission('students.create')) {
    $quickActions[] = ['href' => '/students/create', 'label' => __('students.add'), 'icon' => 'users'];
}
if (hasPermission('teachers.create')) {
    $quickActions[] = ['href' => '/teachers/create', 'label' => __('teachers.add'), 'icon' => 'graduation-cap'];
}
if (hasPermission('attendance.manage')) {
    $quickActions[] = ['href' => '/attendance', 'label' => __('attendance.mark_title'), 'icon' => 'check-circle'];
}
if (hasPermission('exams.manage')) {
    $quickActions[] = ['href' => '/exams', 'label' => __('exams.add'), 'icon' => 'star'];
}
if (hasPermission('reports.view')) {
    $quickActions[] = ['href' => '/reports', 'label' => __('reports.title'), 'icon' => 'chart'];
}

$renderNavGroups = static function (array $groups, array $labels, string $active): void {
    foreach ($labels as $groupKey => $groupLabel) {
        if (empty($groups[$groupKey])) {
            continue;
        }
        $hasActive = false;
        foreach ($groups[$groupKey] as $it) {
            if ($active === $it['key']) {
                $hasActive = true;
                break;
            }
        }
        $itemCount = count($groups[$groupKey]);
        ?>
        <div class="n-nav-group<?= $hasActive ? ' n-group-has-active' : '' ?>" data-group="<?= e($groupKey) ?>">
          <button type="button" class="n-nav-group-header" aria-expanded="true"
                  title="<?= e(__('shell.collapse_group')) ?>"
                  data-label-collapse="<?= e(__('shell.collapse_group')) ?>"
                  data-label-expand="<?= e(__('shell.expand_group')) ?>">
            <span class="n-nav-group-title"><?= e(__($groupLabel)) ?></span>
            <span class="n-nav-group-meta">
              <span class="n-nav-group-count"><?= $itemCount ?></span>
              <span class="n-nav-group-chevron" aria-hidden="true"><?= icon('chevron-down') ?></span>
            </span>
          </button>
          <ul class="nav flex-column n-nav-group-list">
            <?php foreach ($groups[$groupKey] as $item): ?>
              <li class="nav-item">
                <a class="nav-link<?= $active === $item['key'] ? ' active' : '' ?>"
                   href="<?= e($item['href']) ?>"
                   title="<?= e(__($item['label'])) ?>"
                   data-nav-search="<?= e(mb_strtolower(__($item['label']))) ?>"
                   <?= $active === $item['key'] ? 'aria-current="page"' : '' ?>>
                  <span class="n-nav-icon"><?= icon($item['icon']) ?></span>
                  <span class="n-nav-text"><?= e(__($item['label'])) ?></span>
                  <?php if ($active === $item['key']): ?>
                    <span class="n-nav-active-pip" aria-hidden="true"></span>
                  <?php endif; ?>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php
    }
};
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <meta name="description" content="<?= e($pageTitle) ?> — <?= e($schoolName) ?>">
  <meta name="theme-color" content="#0d5c4a">
  <link rel="manifest" href="/manifest.json">
  <link rel="icon" href="/favicon.ico" sizes="any">
  <link rel="icon" type="image/png" href="/assets/img/favicon-32.png">
  <link rel="apple-touch-icon" href="/assets/img/favicon-180.png">
  <title><?= e($pageTitle) ?> — <?= e($schoolName) ?></title>
  <?php if (currentDirection() === 'rtl'): ?>
    <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.rtl.min.css">
  <?php else: ?>
    <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.min.css">
  <?php endif; ?>
  <link rel="stylesheet" href="<?= e(assetUrl('/assets/css/fonts.css')) ?>">
  <link rel="stylesheet" href="<?= e(assetUrl('/assets/css/app.css')) ?>">
  <link rel="stylesheet" href="<?= e(assetUrl('/assets/css/theme.css')) ?>">
  <link rel="stylesheet" href="<?= e(assetUrl('/assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(assetUrl('/assets/css/documents-ui.css')) ?>">
  <link rel="stylesheet" href="<?= e(assetUrl('/assets/css/executive.css')) ?>">
</head>
<body class="n-app-body" data-locale="<?= e(currentLocale()) ?>" data-direction="<?= e(currentDirection()) ?>">
<a class="n-skip-link" href="#main-content"><?= e($pageTitle) ?></a>

<div class="nizam-shell" id="nizamShell">
  <aside class="nizam-sidebar d-none d-lg-flex" id="nizamSidebar" aria-label="<?= e(__('nav.menu')) ?>">
    <div class="n-sidebar-brand-box">
      <a class="nizam-brand" href="/dashboard" aria-label="<?= e($schoolName) ?> Nizam">
        <span class="school-brand-mark school-brand-mark-logo"><img src="<?= e($logoUrl) ?>" alt=""></span>
        <span class="nizam-brand-copy">
          <span class="nizam-brand-name"><?= e($schoolName) ?></span>
          <span class="nizam-brand-product">Nizam</span>
        </span>
      </a>
      <button class="btn btn-icon btn-ghost n-sidebar-collapse-btn" type="button"
              id="sidebarCollapseBtn" aria-controls="nizamSidebar" aria-expanded="true"
              aria-label="<?= e(__('shell.collapse_sidebar')) ?>"
              title="<?= e(__('shell.collapse_sidebar')) ?>">
        <?= icon('chevron-left', 'n-flip-rtl') ?>
      </button>
    </div>

    <?php if (AcademicYearContext::activeYearId() !== null): ?>
      <div class="n-sidebar-session-bar" title="<?= e(__('shell.active_session')) ?>">
        <span class="n-session-badge">
          <span class="n-pulse-dot" aria-hidden="true"></span>
          <span class="n-session-status"><?= e(__('shell.live')) ?></span>
        </span>
        <span class="n-session-label" dir="ltr"><?= e(AcademicYearContext::label() ?? '') ?></span>
      </div>
    <?php endif; ?>

    <div class="n-sidebar-search-box">
      <div class="n-sidebar-search">
        <span class="n-search-icon" aria-hidden="true"><?= icon('search') ?></span>
        <input type="search" id="sidebarNavFilter" class="n-filter-input"
               placeholder="<?= e(__('shell.filter_menu')) ?>"
               aria-label="<?= e(__('shell.filter_menu')) ?>" autocomplete="off" spellcheck="false">
        <kbd class="n-filter-kbd" aria-hidden="true">/</kbd>
        <button type="button" class="n-filter-clear" id="sidebarFilterClear" aria-label="<?= e(__('common.close')) ?>" hidden>
          <?= icon('x') ?>
        </button>
      </div>
    </div>

    <nav class="n-sidebar-nav" id="sidebarNavScroll">
      <div class="n-sidebar-empty-filter" id="sidebarFilterEmpty" hidden>
        <?= icon('search', 'n-icon-lg') ?>
        <span><?= e(__('shell.command_empty')) ?></span>
      </div>
      <?php $renderNavGroups($visibleNavGroups, $navGroups, $sidebarActiveNav); ?>
    </nav>

    <div class="n-sidebar-user-card">
      <div class="n-user-avatar-badge" aria-hidden="true">
        <?= e(mb_substr($_SESSION['full_name'] ?? '?', 0, 1)) ?>
      </div>
      <div class="n-user-card-info">
        <span class="n-user-card-name"><?= e($_SESSION['full_name'] ?? '') ?></span>
        <span class="n-user-card-role"><?= e(ucfirst((string) ($_SESSION['role_code'] ?? ''))) ?></span>
      </div>
      <div class="n-user-card-actions">
        <?php if (hasPermission('settings.manage')): ?>
          <a href="/settings/profile" class="btn btn-icon btn-ghost btn-sm"
             title="<?= e(__('nav.settings')) ?>" aria-label="<?= e(__('nav.settings')) ?>">
            <?= icon('settings') ?>
          </a>
        <?php endif; ?>
        <button type="button" class="btn btn-icon btn-ghost btn-sm text-danger"
                data-bs-toggle="modal" data-bs-target="#logoutConfirm"
                title="<?= e(__('auth.logout.submit')) ?>" aria-label="<?= e(__('auth.logout.submit')) ?>">
          <?= icon('logout') ?>
        </button>
      </div>
    </div>
  </aside>

  <div class="nizam-main">
    <header class="nizam-topbar">
      <div class="n-topbar-start">
        <button class="btn btn-icon btn-ghost d-lg-none" type="button"
                data-bs-toggle="offcanvas" data-bs-target="#nizamMobileNav"
                aria-label="<?= e(__('nav.menu')) ?>">
          <?= icon('menu') ?>
        </button>
        <button class="btn btn-icon btn-ghost d-none d-lg-inline-flex" type="button"
                id="sidebarToggle" aria-controls="nizamSidebar" aria-expanded="true"
                aria-label="<?= e(__('shell.collapse_sidebar')) ?>"
                data-label-collapse="<?= e(__('shell.collapse_sidebar')) ?>"
                data-label-expand="<?= e(__('shell.expand_sidebar')) ?>">
          <?= icon('menu') ?>
        </button>
        <span class="n-topbar-glyph" aria-hidden="true"><?= icon($pageIcon) ?></span>
        <div class="n-topbar-context">
          <?php if ($pageGroup !== null): ?>
            <nav class="n-breadcrumb" aria-label="<?= e(__('shell.breadcrumb')) ?>">
              <a class="n-breadcrumb-home" href="/dashboard">
                <?= icon('home') ?><span><?= e(__('shell.home')) ?></span>
              </a>
              <span class="n-breadcrumb-sep" aria-hidden="true"><?= icon('chevron-right', 'n-flip-rtl') ?></span>
              <span class="n-breadcrumb-group"><?= e($pageGroup) ?></span>
            </nav>
          <?php endif; ?>
          <div class="n-topbar-title" aria-current="page"><?= e($pageTitle) ?></div>
        </div>
      </div>

      <div class="n-topbar-search">
        <button type="button" class="n-command-trigger d-none d-xl-flex" data-command-open
                aria-label="<?= e(__('shell.search_shortcut')) ?>">
          <span class="n-command-icon" aria-hidden="true"><?= icon('search') ?></span>
          <span class="n-command-text"><?= e(__('shell.search_placeholder')) ?></span>
          <kbd class="n-command-kbd">Ctrl K</kbd>
        </button>
      </div>

      <div class="n-topbar-actions">
        <button type="button" class="btn btn-icon btn-ghost n-topbar-search-btn d-xl-none" data-command-open
                aria-label="<?= e(__('shell.search_shortcut')) ?>" title="<?= e(__('common.search')) ?>">
          <?= icon('search') ?>
        </button>

        <?php $hasTopbarContext = AcademicYearContext::activeYearId() !== null || $quickActions !== []; ?>
        <?php if ($hasTopbarContext): ?>
          <div class="n-topbar-cluster n-topbar-cluster--context">
            <?php if (AcademicYearContext::activeYearId() !== null): ?>
              <?php if ($allAcademicYears !== []): ?>
                <div class="dropdown n-topbar-year">
                  <button class="n-year-pill" type="button" data-bs-toggle="dropdown"
                          aria-expanded="false" aria-haspopup="menu"
                          title="<?= e(__('shell.current_year')) ?>: <?= e(AcademicYearContext::label() ?? '') ?>"
                          aria-label="<?= e(__('shell.current_year')) ?>: <?= e(AcademicYearContext::label() ?? '') ?>">
                    <span class="n-year-pill-icon" aria-hidden="true">
                      <?= icon('calendar') ?>
                      <span class="n-year-pill-dot"></span>
                    </span>
                    <span class="n-year-pill-text" dir="ltr"><?= e(AcademicYearContext::label() ?? '') ?></span>
                    <?= icon('chevron-down', 'n-icon-xs n-year-pill-caret') ?>
                  </button>
                  <ul class="dropdown-menu dropdown-menu-end n-year-menu">
                    <li><h6 class="dropdown-header"><?= e(__('shell.switch_year')) ?></h6></li>
                    <?php foreach ($allAcademicYears as $year): ?>
                      <li>
                        <form method="post" action="/academic-years/<?= (int) $year['id'] ?>/activate">
                          <?= CsrfMiddleware::field() ?>
                          <button type="submit" class="dropdown-item <?= (int) $year['id'] === AcademicYearContext::activeYearId() ? 'active' : '' ?>">
                            <span dir="ltr"><?= e($year['label']) ?></span>
                            <?php if (!empty($year['is_closed'])): ?><span class="badge text-bg-light ms-1"><?= e(__('academic_years.closed')) ?></span><?php endif; ?>
                          </button>
                        </form>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              <?php else: ?>
                <span class="n-year-pill n-topbar-year" title="<?= e(__('shell.current_year')) ?>: <?= e(AcademicYearContext::label() ?? '') ?>">
                  <span class="n-year-pill-icon" aria-hidden="true">
                    <?= icon('calendar') ?>
                    <span class="n-year-pill-dot"></span>
                  </span>
                  <span class="n-year-pill-text" dir="ltr"><?= e(AcademicYearContext::label() ?? '') ?></span>
                </span>
              <?php endif; ?>
            <?php endif; ?>

            <?php if ($quickActions !== []): ?>
              <div class="dropdown d-none d-sm-block">
                <button class="btn btn-primary n-quick-trigger" type="button" data-bs-toggle="dropdown"
                        aria-expanded="false" aria-label="<?= e(__('shell.quick_actions')) ?>" title="<?= e(__('shell.quick_actions')) ?>">
                  <span class="n-quick-trigger-icon" aria-hidden="true"><?= icon('plus') ?></span>
                  <span class="n-quick-trigger-label"><?= e(__('shell.quick_actions')) ?></span>
                  <?= icon('chevron-down', 'n-icon-xs n-quick-trigger-caret') ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end n-quick-menu">
                  <div class="dropdown-header"><?= e(__('shell.quick_actions')) ?></div>
                  <?php foreach ($quickActions as $action): ?>
                    <a class="dropdown-item" href="<?= e($action['href']) ?>">
                      <?= icon($action['icon']) ?><span><?= e($action['label']) ?></span>
                    </a>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>
          </div>
          <span class="n-topbar-divider" aria-hidden="true"></span>
        <?php endif; ?>

        <div class="n-topbar-cluster n-topbar-cluster--tools">
          <div class="n-lang-switch" role="group" aria-label="<?= e(__('nav.language')) ?>">
            <a class="<?= currentLocale() === 'ar' ? 'active' : '' ?>" href="/lang?to=ar" lang="ar"
               title="<?= e(__('common.language_ar')) ?>" <?= currentLocale() === 'ar' ? 'aria-current="true"' : '' ?>>ع</a>
            <a class="<?= currentLocale() === 'en' ? 'active' : '' ?>" href="/lang?to=en" lang="en"
               title="<?= e(__('common.language_en')) ?>" <?= currentLocale() === 'en' ? 'aria-current="true"' : '' ?>>EN</a>
          </div>

          <?php if (!empty($_SESSION['user_id'])): ?>
            <span class="n-tools-sep" aria-hidden="true"></span>
            <div class="dropdown" id="notif-bell-wrapper"
                 data-empty-label="<?= e(__('notifications.empty')) ?>"
                 data-new-label="<?= e(__('notifications.new')) ?>"
                 data-priority-label="<?= e(__('notifications.priority_high')) ?>"
                 data-just-now="<?= e(__('common.just_now')) ?>"
                 data-minutes-ago="<?= e(__('common.minutes_ago')) ?>"
                 data-hours-ago="<?= e(__('common.hours_ago')) ?>"
                 data-days-ago="<?= e(__('common.days_ago')) ?>"
                 data-locale="<?= e(currentLocale()) ?>">
              <button class="btn btn-icon btn-ghost position-relative" id="notifBellBtn"
                      data-bs-toggle="dropdown" aria-expanded="false"
                      aria-label="<?= e(__('notifications.title')) ?>">
                <?= icon('bell') ?>
                <span id="notif-badge" class="n-notification-count" hidden>0</span>
              </button>
              <div class="dropdown-menu dropdown-menu-end n-notification-menu" aria-labelledby="notifBellBtn">
                <div class="n-notification-menu-head">
                  <strong><?= e(__('notifications.title')) ?></strong>
                  <button type="button" class="btn btn-link btn-sm" id="notif-markall-link"><?= e(__('notifications.mark_all_read')) ?></button>
                </div>
                <ul id="notif-list" class="n-notification-menu-list" aria-live="polite">
                  <li class="n-notification-menu-empty"><?= e(__('notifications.empty')) ?></li>
                </ul>
                <a class="n-notification-menu-footer" href="/notifications"><?= e(__('notifications.view_all')) ?></a>
              </div>
            </div>
          <?php endif; ?>
        </div>

        <span class="n-topbar-divider" aria-hidden="true"></span>

        <div class="dropdown n-topbar-account">
          <button class="n-user-trigger" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-haspopup="true">
            <span class="visually-hidden"><?= e(__('shell.user_profile')) ?>: <?= e($_SESSION['full_name'] ?? '') ?></span>
            <span class="n-avatar" aria-hidden="true"><?= e(mb_substr($_SESSION['full_name'] ?? '?', 0, 1)) ?></span>
            <span class="n-user-trigger-copy">
              <strong><?= e($_SESSION['full_name'] ?? '') ?></strong>
              <small><?= e($roleLabel((string) ($_SESSION['role_code'] ?? ''))) ?></small>
            </span>
            <?= icon('chevron-down', 'n-icon-xs n-user-trigger-caret') ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end n-account-menu">
            <div class="n-account-summary">
              <span class="n-avatar"><?= e(mb_substr($_SESSION['full_name'] ?? '?', 0, 1)) ?></span>
              <span><strong><?= e($_SESSION['full_name'] ?? '') ?></strong><small><?= e($roleLabel((string) ($_SESSION['role_code'] ?? ''))) ?></small></span>
            </div>
            <div class="dropdown-divider"></div>
            <a class="dropdown-item" href="/security"><?= icon('shield-check') ?><span><?= e(__('security.title')) ?></span></a>
            <?php if (hasPermission('settings.manage')): ?>
              <a class="dropdown-item" href="/mfa"><?= icon('shield-check') ?><span><?= e(__('mfa.title')) ?></span></a>
              <a class="dropdown-item" href="/settings/profile"><?= icon('settings') ?><span><?= e(__('nav.settings')) ?></span></a>
            <?php endif; ?>
            <button class="dropdown-item" type="button" id="densityToggle"
                    data-comfortable="<?= e(__('shell.density_comfortable')) ?>"
                    data-compact="<?= e(__('shell.density_compact')) ?>">
              <?= icon('list') ?><span><?= e(__('shell.display_density')) ?>: <b data-density-label><?= e(__('shell.density_comfortable')) ?></b></span>
            </button>
            <div class="dropdown-divider"></div>
            <button class="dropdown-item text-danger" type="button" data-bs-toggle="modal" data-bs-target="#logoutConfirm">
              <?= icon('logout') ?><span><?= e(__('auth.logout.submit')) ?></span>
            </button>
          </div>
        </div>
      </div>
    </header>

    <div class="offcanvas offcanvas-start n-mobile-nav d-lg-none" tabindex="-1" id="nizamMobileNav" aria-labelledby="nizamMobileNavLabel">
      <div class="offcanvas-header">
        <a class="nizam-brand" href="/dashboard" id="nizamMobileNavLabel">
          <span class="school-brand-mark school-brand-mark-logo"><img src="<?= e($logoUrl) ?>" alt=""></span>
          <span class="nizam-brand-copy"><span class="nizam-brand-name"><?= e($schoolName) ?></span><span class="nizam-brand-product">Nizam</span></span>
        </a>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?= e(__('common.close')) ?>"></button>
      </div>
      <div class="offcanvas-body n-sidebar-nav">
        <?php if (AcademicYearContext::activeYearId() !== null): ?>
          <div class="n-sidebar-session-bar mb-3" title="<?= e(__('shell.active_session')) ?>">
            <span class="n-session-badge">
              <span class="n-pulse-dot" aria-hidden="true"></span>
              <span class="n-session-status"><?= e(__('shell.live')) ?></span>
            </span>
            <span class="n-session-label" dir="ltr"><?= e(AcademicYearContext::label() ?? '') ?></span>
          </div>
        <?php endif; ?>
        <button type="button" class="n-command-trigger w-100 mb-3" data-command-open data-bs-dismiss="offcanvas">
          <?= icon('search') ?><span><?= e(__('shell.search_placeholder')) ?></span>
        </button>
        <?php $renderNavGroups($visibleNavGroups, $navGroups, $sidebarActiveNav); ?>
      </div>
      <div class="n-sidebar-user-card">
        <div class="n-user-avatar-badge" aria-hidden="true">
          <?= e(mb_substr($_SESSION['full_name'] ?? '?', 0, 1)) ?>
        </div>
        <div class="n-user-card-info">
          <span class="n-user-card-name"><?= e($_SESSION['full_name'] ?? '') ?></span>
          <span class="n-user-card-role"><?= e($roleLabel((string) ($_SESSION['role_code'] ?? ''))) ?></span>
        </div>
        <div class="n-user-card-actions">
          <button type="button" class="btn btn-icon btn-ghost btn-sm text-danger"
                  data-bs-toggle="modal" data-bs-target="#logoutConfirm"
                  title="<?= e(__('auth.logout.submit')) ?>" aria-label="<?= e(__('auth.logout.submit')) ?>">
            <?= icon('logout') ?>
          </button>
        </div>
      </div>
    </div>

    <main class="nizam-content" id="main-content" tabindex="-1">
      <?php foreach (Flash::consume() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert" data-flash
             <?= $flash['type'] === 'success' ? 'data-flash-autodismiss' : '' ?>>
          <?= icon($flash['type'] === 'success' ? 'check-circle' : ($flash['type'] === 'danger' ? 'alert-circle' : 'info'), 'n-icon-lg flex-shrink-0') ?>
          <span class="flex-grow-1"><?= e($flash['message']) ?></span>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= e(__('common.close')) ?>"></button>
        </div>
      <?php endforeach; ?>

      <?php if (empty($suppressPageTitle)): ?>
        <?php
        // Shared hero. Every screen that does not build its own header gets this
        // one automatically, so a new module inherits the design system without
        // any page-specific markup. Optional: $pageSubtitle (plain text) and
        // $pageActions (trusted HTML built in the view, e.g. action buttons).
        ?>
        <section class="n-hero n-hero-compact mb-4">
          <div class="n-hero-body">
            <div class="d-flex align-items-start gap-3">
              <span class="n-page-head-icon"><?= icon($pageIcon) ?></span>
              <div>
                <?php
                $heroGroupLabel = $sidebarActiveNav === 'executive'
                    ? __('nav.group.executive')
                    : __($navGroups[$activeNavItem['group'] ?? 'main'] ?? 'nav.group.main');
                ?>
                <span class="n-hero-eyebrow"><?= e($heroGroupLabel) ?></span>
                <h1 class="n-hero-title"><?= e($pageTitle) ?></h1>
                <?php if (!empty($pageSubtitleHtml)): ?>
                  <?= $pageSubtitleHtml /* trusted markup built by the view */ ?>
                <?php elseif (!empty($pageSubtitle)): ?>
                  <p class="n-hero-sub"><?= e($pageSubtitle) ?></p>
                <?php else: ?>
                  <?php /* REQ-20.3 -- every screen states where it is and which year it operates on, even when the view adds no copy of its own. */ ?>
                  <p class="n-hero-sub text-muted small mb-0" data-screen-context>
                    <?= e(__('shell.screen_context', [
                        'group' => $heroGroupLabel,
                        'year' => AcademicYearContext::label() ?? __('shell.no_active_year'),
                    ])) ?>
                  </p>
                <?php endif; ?>
              </div>
            </div>
            <?php if (!empty($pageActions)): ?>
              <div class="n-hero-actions"><?= $pageActions ?></div>
            <?php endif; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php if ($sidebarActiveNav === 'executive'): ?>
        <?php require dirname(__DIR__) . '/executive/_subnav.php'; ?>
      <?php endif; ?>

    <!-- Shared dialogs -->
    <div class="modal fade" id="logoutConfirm" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
          <div class="modal-header"><h2 class="modal-title h6"><?= e(__('auth.logout.submit')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('common.close')) ?>"></button></div>
          <div class="modal-body"><?= e(__('auth.logout.confirm')) ?></div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= e(__('common.cancel')) ?></button>
            <form method="post" action="/logout" class="m-0"><?= CsrfMiddleware::field() ?><button type="submit" class="btn btn-primary"><?= e(__('auth.logout.submit')) ?></button></form>
          </div>
        </div>
      </div>
    </div>

    <div class="modal fade" id="nizamConfirmModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
          <div class="modal-header"><h2 class="modal-title h6"><?= e(__('common.confirm')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('common.close')) ?>"></button></div>
          <div class="modal-body" id="nizamConfirmMessage"></div>
          <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= e(__('common.cancel')) ?></button><button type="button" class="btn btn-danger" id="nizamConfirmButton"><?= e(__('common.confirm')) ?></button></div>
        </div>
      </div>
    </div>
<div class="n-command-overlay" id="nizamCommandPalette" hidden>
  <div class="n-command-dialog" role="dialog" aria-modal="true" aria-labelledby="nizamCommandTitle">
    <div class="n-command-search">
      <?= icon('search') ?>
      <input type="search" id="nizamCommandInput" autocomplete="off"
             placeholder="<?= e(__('shell.command_hint')) ?>" aria-label="<?= e(__('shell.command_hint')) ?>">
      <kbd>Esc</kbd>
    </div>
    <div class="n-command-meta"><strong id="nizamCommandTitle"><?= e(__('shell.command_title')) ?></strong><span><?= e(__('shell.search_shortcut')) ?></span></div>
    <div class="n-command-results" id="nizamCommandResults">
      <?php foreach ($visibleNavGroups as $groupKey => $groupItems): ?>
        <div class="n-command-group" data-command-group>
          <div class="n-command-group-label"><?= e(__($navGroups[$groupKey])) ?></div>
          <?php foreach ($groupItems as $groupItem): ?>
            <a href="<?= e($groupItem['href']) ?>" class="n-command-item" data-command-item data-search="<?= e(mb_strtolower(__($groupItem['label']))) ?>">
              <span class="n-command-item-icon"><?= icon($groupItem['icon']) ?></span>
              <span><?= e(__($groupItem['label'])) ?></span>
              <?= icon('arrow-forward', 'n-command-arrow n-flip-rtl') ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($quickActions !== []): ?>
        <div class="n-command-group" data-command-group>
          <div class="n-command-group-label"><?= e(__('shell.quick_actions')) ?></div>
          <?php foreach ($quickActions as $action): ?>
            <a href="<?= e($action['href']) ?>" class="n-command-item" data-command-item data-search="<?= e(mb_strtolower($action['label'])) ?>">
              <span class="n-command-item-icon"><?= icon($action['icon']) ?></span>
              <span><?= e($action['label']) ?></span>
              <?= icon('arrow-forward', 'n-command-arrow n-flip-rtl') ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="n-command-empty" id="nizamCommandEmpty" hidden><?= e(__('shell.command_empty')) ?></div>
    </div>
  </div>
</div>
