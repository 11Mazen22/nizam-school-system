<?php
/** @var array $stats @var array $openTasks @var array $upcomingMeetings @var array $recentDecisions @var array $recentRequests @var array $activity @var ?array $membership @var bool $isManager */
$pageTitle = __('executive.title');
$activeNav = 'executive';
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('executive.description')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?>
<?php if ($isManager): ?>
  <a class="btn btn-outline-secondary" href="/executive/requests/create"><?= icon('inbox') ?><?= e(__('executive.requests.new')) ?></a>
  <a class="btn btn-outline-secondary" href="/executive/meetings/create"><?= icon('calendar') ?><?= e(__('executive.meetings.new')) ?></a>
  <a class="btn btn-primary" href="/executive/tasks/create"><?= icon('plus') ?><?= e(__('executive.tasks.new')) ?></a>
<?php else: ?>
  <a class="btn btn-primary" href="/executive/requests/create"><?= icon('plus') ?><?= e(__('executive.requests.new')) ?></a>
<?php endif; ?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php'; ?>

<?php if ($membership !== null): ?>
  <div class="n-context-strip mb-3">
    <span class="n-context-chip"><?= icon('briefcase') ?><span><?= e(currentLocale() === 'ar' ? $membership['position_name_ar'] : $membership['position_name_en']) ?></span></span>
    <span class="n-context-chip"><?= icon('calendar') ?><span><?= e(__('executive.member_since')) ?> <?= e((string) $membership['starts_on']) ?></span></span>
  </div>
<?php elseif (!$isManager): ?>
  <div class="alert alert-info"><?= icon('info') ?><span><?= e(__('executive.no_membership_hint')) ?></span></div>
<?php endif; ?>

<?php if (is_array($setup ?? null) && ($setup['completed_at'] ?? null) === null): ?>
  <div class="alert alert-info d-flex flex-wrap align-items-center gap-2">
    <?= icon('check-circle', 'flex-shrink-0') ?>
    <div class="flex-grow-1">
      <strong><?= e(__('executive.setup.callout_title')) ?></strong>
      <p class="mb-0 small"><?= e(__('executive.setup.callout_hint', ['passed' => (string) (count($setup['gates']) - count($setup['blocking'])), 'total' => (string) count($setup['gates'])])) ?></p>
    </div>
    <a class="btn btn-sm btn-primary" href="/executive/setup"><?= e(__('executive.setup.callout_action')) ?></a>
  </div>
<?php endif; ?>

<section class="mb-4" aria-labelledby="executive-stats-title">
  <h2 class="visually-hidden" id="executive-stats-title"><?= e(__('executive.indicators')) ?></h2>
  <div class="row row-cols-2 row-cols-md-4 g-3 n-reveal-group">
    <?php
    $cards = [
        ['executive.stats.open_tasks', $stats['open_tasks'], 'clipboard-list', 'stat-indigo', '/executive/tasks?status=in_progress'],
        ['executive.stats.overdue', $stats['overdue_tasks'], 'alert-triangle', 'stat-amber', '/executive/follow-up'],
        ['executive.stats.awaiting_review', $stats['awaiting_review'], 'check-circle', 'stat-teal', '/executive/tasks?status=awaiting_review'],
        ['executive.stats.open_requests', $stats['open_requests'], 'inbox', 'stat-blue', '/executive/requests'],
        ['executive.stats.open_decisions', $stats['open_decisions'], 'shield-check', 'stat-violet', '/executive/decisions'],
        ['executive.stats.upcoming_meetings', $stats['upcoming_meetings'], 'calendar', 'stat-teal', '/executive/meetings'],
        ['executive.stats.active_members', $stats['active_members'], 'users-group', 'stat-blue', '/executive/configuration#members'],
        ['executive.stats.departments', $stats['active_departments'], 'layers', 'stat-indigo', '/executive/configuration#departments'],
    ];
    foreach ($cards as [$label, $value, $icon, $accent, $href]):
      if (!$isManager && in_array($label, ['executive.stats.active_members', 'executive.stats.departments', 'executive.stats.open_decisions'], true)) {
          continue;
      }
    ?>
      <div class="col">
        <a class="card stat-card h-100 text-decoration-none <?= e($accent) ?>" href="<?= e($href) ?>">
          <div class="card-body">
            <div><div class="stat-value"><?= (int) $value ?></div><div class="stat-label"><?= e(__($label)) ?></div></div>
            <div class="stat-icon"><?= icon($icon) ?></div>
          </div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<div class="row g-3">
  <div class="col-xl-7">
    <section class="card h-100" aria-labelledby="my-tasks-title">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('clipboard-list') ?><span id="my-tasks-title"><?= e(__('executive.overview.my_tasks')) ?></span>
        <a class="btn btn-sm btn-ghost ms-auto" href="/executive/tasks"><?= e(__('executive.view_all')) ?></a>
      </div>
      <?php if ($openTasks === []): ?>
        <div class="n-empty border-0 py-4"><div class="n-empty-icon"><?= icon('check-circle') ?></div><p class="mb-0"><?= e(__('executive.overview.no_tasks')) ?></p></div>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
          <thead><tr><th><?= e(__('executive.tasks.title')) ?></th><th><?= e(__('executive.status')) ?></th><th><?= e(__('executive.due')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($openTasks as $task): ?>
            <tr>
              <td data-label="<?= e(__('executive.tasks.title')) ?>"><a href="/executive/tasks/<?= (int) $task['id'] ?>"><strong><?= e($task['title']) ?></strong></a><small class="d-block text-muted" dir="ltr"><?= e($task['reference']) ?></small></td>
              <td data-label="<?= e(__('executive.status')) ?>"><span class="badge <?= e($badge = 'text-bg-' . ($task['status'] === 'awaiting_review' ? 'info' : ($task['status'] === 'on_hold' ? 'secondary' : 'primary'))) ?>"><?= e(__('executive.task_status.' . $task['status'])) ?></span></td>
              <td data-label="<?= e(__('executive.due')) ?>"><span class="<?= e($task['due_on'] !== null && $task['due_on'] < date('Y-m-d') ? 'text-danger fw-semibold' : '') ?>" dir="ltr"><?= e($task['due_on'] ?? '—') ?></span></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-xl-5">
    <section class="card h-100" aria-labelledby="upcoming-meetings-title">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('calendar') ?><span id="upcoming-meetings-title"><?= e(__('executive.overview.upcoming_meetings')) ?></span>
        <?php if ($isManager): ?><a class="btn btn-sm btn-ghost ms-auto" href="/executive/meetings"><?= e(__('executive.view_all')) ?></a><?php endif; ?>
      </div>
      <?php if ($upcomingMeetings === []): ?>
        <div class="n-empty border-0 py-4"><div class="n-empty-icon"><?= icon('calendar') ?></div><p class="mb-0"><?= e(__('executive.meetings.none_upcoming')) ?></p></div>
      <?php else: ?>
        <ul class="list-group list-group-flush">
          <?php foreach ($upcomingMeetings as $meeting): ?>
            <li class="list-group-item d-flex justify-content-between align-items-start gap-2">
              <div>
                <a href="/executive/meetings/<?= (int) $meeting['id'] ?>"><strong><?= e($meeting['title']) ?></strong></a>
                <small class="d-block text-muted"><?= e($meeting['location'] ?: __('executive.meetings.no_location')) ?></small>
              </div>
              <time class="text-muted small text-nowrap" dir="ltr" datetime="<?= e((string) $meeting['scheduled_at']) ?>"><?= e(date('Y-m-d H:i', strtotime((string) $meeting['scheduled_at']))) ?></time>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
</div>

<div class="row g-3 mt-1">
  <?php if ($isManager && $recentDecisions !== []): ?>
  <div class="col-xl-6">
    <section class="card h-100" aria-labelledby="recent-decisions-title">
      <div class="card-header d-flex gap-2 align-items-center"><?= icon('shield-check') ?><span id="recent-decisions-title"><?= e(__('executive.overview.recent_decisions')) ?></span><a class="btn btn-sm btn-ghost ms-auto" href="/executive/decisions"><?= e(__('executive.view_all')) ?></a></div>
      <ul class="list-group list-group-flush">
        <?php foreach ($recentDecisions as $decision): ?>
          <li class="list-group-item d-flex justify-content-between gap-2"><a href="/executive/decisions/<?= (int) $decision['id'] ?>"><?= e($decision['subject']) ?></a><span class="badge text-bg-secondary"><?= e(__('executive.decision_status.' . $decision['status'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </section>
  </div>
  <?php endif; ?>

  <div class="col-xl-<?= $isManager && $recentDecisions !== [] ? '6' : '12' ?>">
    <section class="card h-100" aria-labelledby="recent-requests-title">
      <div class="card-header d-flex gap-2 align-items-center"><?= icon('inbox') ?><span id="recent-requests-title"><?= e(__('executive.overview.recent_requests')) ?></span><a class="btn btn-sm btn-ghost ms-auto" href="/executive/requests"><?= e(__('executive.view_all')) ?></a></div>
      <?php if ($recentRequests === []): ?>
        <div class="n-empty border-0 py-4"><p class="mb-0"><?= e(__('executive.requests.none')) ?></p></div>
      <?php else: ?>
        <ul class="list-group list-group-flush">
          <?php foreach ($recentRequests as $requestRecord): ?>
            <li class="list-group-item d-flex justify-content-between gap-2"><a href="/executive/requests/<?= (int) $requestRecord['id'] ?>"><?= e($requestRecord['subject']) ?></a><span class="badge text-bg-secondary"><?= e(__('executive.request_status.' . $requestRecord['status'])) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php if ($isManager && $activity !== []): ?>
<section class="card mt-3" aria-labelledby="executive-activity-title">
  <div class="card-header"><?= icon('activity') ?><span id="executive-activity-title"><?= e(__('executive.overview.activity')) ?></span></div>
  <div class="card-body">
    <ul class="n-activity-timeline">
      <?php foreach ($activity as $entry): ?>
        <li>
          <span class="n-activity-dot" aria-hidden="true"></span>
          <div><strong><?= e($entry['actor'] ?? __('executive.system_actor')) ?></strong> <?= e($entry['description'] ?? $entry['action']) ?><small class="d-block text-muted" dir="ltr"><?= e(date('Y-m-d H:i', strtotime((string) $entry['created_at']))) ?></small></div>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
