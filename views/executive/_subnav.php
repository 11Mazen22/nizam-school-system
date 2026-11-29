<?php
/**
 * Executive Office navigation: stable work areas first, contextual screens
 * second. Fifteen unrelated links in one rail made the module read like one
 * giant section; this keeps the full capability without presenting it as a
 * flat wall.
 */
use App\Services\ExecutiveAuthorityService;

$executiveAuthority = new ExecutiveAuthorityService();
$rawExecutiveNav = (string) ($activeExecutiveNav ?? $activeNav ?? 'executive');
$currentExecutiveNav = $rawExecutiveNav === 'executive'
    ? 'overview'
    : (str_starts_with($rawExecutiveNav, 'executive-') ? substr($rawExecutiveNav, 10) : $rawExecutiveNav);

$executiveGroups = [
    'command' => [
        'label' => 'nav.executive_group.command', 'icon' => 'briefcase',
        'tabs' => [
            ['key' => 'overview', 'href' => '/executive', 'label' => 'nav.executive_overview', 'icon' => 'dashboard', 'permission' => 'executive.view'],
            ['key' => 'approvals', 'href' => '/executive/approvals', 'label' => 'nav.executive_approvals', 'icon' => 'shield-check', 'permission' => 'executive.view'],
        ],
    ],
    'work' => [
        'label' => 'nav.executive_group.work', 'icon' => 'clipboard-list',
        'tabs' => [
            ['key' => 'tasks', 'href' => '/executive/tasks', 'label' => 'nav.executive_tasks', 'icon' => 'clipboard-list', 'permission' => 'executive.view'],
            ['key' => 'follow-up', 'href' => '/executive/follow-up', 'label' => 'nav.executive_follow_up', 'icon' => 'activity', 'permission' => 'executive.view'],
            ['key' => 'calendar', 'href' => '/executive/calendar', 'label' => 'nav.executive_calendar', 'icon' => 'calendar', 'permission' => 'executive.view'],
            ['key' => 'requests', 'href' => '/executive/requests', 'label' => 'nav.executive_requests', 'icon' => 'inbox', 'permission' => 'executive.view'],
        ],
    ],
    'governance' => [
        'label' => 'nav.executive_group.governance', 'icon' => 'shield-check',
        'tabs' => [
            ['key' => 'decisions', 'href' => '/executive/decisions', 'label' => 'nav.executive_decisions', 'icon' => 'check-circle', 'permission' => 'executive.decisions.view'],
            ['key' => 'meetings', 'href' => '/executive/meetings', 'label' => 'nav.executive_meetings', 'icon' => 'calendar', 'permission' => 'executive.meetings.view'],
            ['key' => 'correspondence', 'href' => '/executive/correspondence', 'label' => 'nav.executive_correspondence', 'icon' => 'mail', 'permission' => 'executive.correspondence.view'],
            ['key' => 'delegations', 'href' => '/executive/delegations', 'label' => 'nav.executive_delegations', 'icon' => 'users', 'permission' => 'executive.delegations.view'],
        ],
    ],
    'records' => [
        'label' => 'nav.executive_group.records', 'icon' => 'archive',
        'tabs' => [
            ['key' => 'documents', 'href' => '/executive/documents', 'label' => 'nav.executive_documents', 'icon' => 'file-text', 'permission' => 'executive.documents.view'],
            ['key' => 'reports', 'href' => '/executive/reports', 'label' => 'nav.executive_reports', 'icon' => 'chart', 'permission' => 'executive.reports.view'],
            ['key' => 'audit', 'href' => '/executive/audit', 'label' => 'nav.executive_audit', 'icon' => 'activity', 'permission' => 'executive.manage'],
        ],
    ],
    'administration' => [
        'label' => 'nav.executive_group.administration', 'icon' => 'settings',
        'tabs' => [
            ['key' => 'setup', 'href' => '/executive/setup', 'label' => 'nav.executive_setup', 'icon' => 'check-circle', 'permission' => 'executive.configure'],
            ['key' => 'configuration', 'href' => '/executive/configuration', 'label' => 'nav.executive_configuration', 'icon' => 'settings', 'permission' => 'executive.configure'],
        ],
    ],
];

$visibleGroups = [];
$activeGroup = null;
foreach ($executiveGroups as $groupKey => $group) {
    $tabs = array_values(array_filter(
        $group['tabs'],
        static fn (array $tab): bool => $executiveAuthority->can($tab['permission'])
    ));
    if ($tabs === []) {
        continue;
    }
    $group['tabs'] = $tabs;
    $visibleGroups[$groupKey] = $group;
    foreach ($tabs as $tab) {
        if ($tab['key'] === $currentExecutiveNav) {
            $activeGroup = $groupKey;
        }
    }
}
$activeGroup ??= array_key_first($visibleGroups);
$activeTabs = $activeGroup === null ? [] : $visibleGroups[$activeGroup]['tabs'];
?>
<nav class="n-exec-subnav" aria-label="<?= e(__('nav.group.executive')) ?>">
  <div class="n-exec-nav-groups" aria-label="<?= e(__('nav.executive_areas')) ?>">
    <?php foreach ($visibleGroups as $groupKey => $group): ?>
      <?php $landing = $group['tabs'][0]; ?>
      <a class="n-exec-group<?= $activeGroup === $groupKey ? ' active' : '' ?>" href="<?= e($landing['href']) ?>"
         <?= $activeGroup === $groupKey ? 'aria-current="true"' : '' ?>>
        <?= icon($group['icon']) ?><span><?= e(__($group['label'])) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if ($activeTabs !== []): ?>
    <div class="n-exec-context-row">
      <span class="n-exec-context-label"><?= e(__($visibleGroups[$activeGroup]['label'])) ?></span>
      <div class="n-exec-subnav-track">
        <?php foreach ($activeTabs as $tab): ?>
          <a class="n-exec-tab<?= $currentExecutiveNav === $tab['key'] ? ' active' : '' ?>"
             href="<?= e($tab['href']) ?>" <?= $currentExecutiveNav === $tab['key'] ? 'aria-current="page"' : '' ?>>
            <?= icon($tab['icon']) ?><span><?= e(__($tab['label'])) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</nav>
