<?php
/**
 * Executive approval centre.
 *
 * One queue for every matter waiting for a decision this member can make.
 * Sections are only rendered when the member holds the permission that owns
 * the action, so nothing here is a dead end.
 *
 * @var list<array<string,mixed>> $decisions
 * @var list<array<string,mixed>> $requests
 * @var list<array<string,mixed>> $tasks
 * @var list<array<string,mixed>> $minutes
 * @var int $total
 * @var array{decisions:bool,requests:bool,tasks:bool,minutes:bool} $can
 */
$pageTitle = __('executive.approvals.title');
$activeNav = 'executive-approvals';
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('executive.approvals.description')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$sections = [
    [
        'key' => 'decisions',
        'allowed' => $can['decisions'],
        'rows' => $decisions,
        'label' => 'executive.approvals.decisions',
        'status_key' => 'decision_status.',
        'href' => '/executive/decisions/',
        'anchor' => '',
        'icon' => 'shield-check',
        'owner_label' => 'executive.owner',
    ],
    [
        'key' => 'requests',
        'allowed' => $can['requests'],
        'rows' => $requests,
        'label' => 'executive.approvals.requests',
        'status_key' => 'request_status.',
        'href' => '/executive/requests/',
        'anchor' => '',
        'icon' => 'inbox',
        'owner_label' => 'executive.requests.requester',
    ],
    [
        'key' => 'tasks',
        'allowed' => $can['tasks'],
        'rows' => $tasks,
        'label' => 'executive.approvals.tasks',
        'status_key' => 'task_status.',
        'href' => '/executive/tasks/',
        'anchor' => '',
        'icon' => 'clipboard-list',
        'owner_label' => 'executive.assignee',
    ],
    [
        'key' => 'minutes',
        'allowed' => $can['minutes'],
        'rows' => $minutes,
        'label' => 'executive.approvals.minutes',
        'status_key' => '',
        'href' => '/executive/meetings/',
        'anchor' => '#minutes',
        'icon' => 'file-text',
        'owner_label' => 'executive.meetings.organizer',
    ],
];
?>

<div class="n-exec-queue-summary mb-3">
  <span class="n-exec-queue-count"><?= (int) $total ?></span>
  <span><?= e(__('executive.approvals.total')) ?></span>
</div>

<?php if ($total === 0): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('check-circle', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('executive.approvals.empty')) ?></h2>
    <p class="mb-0 text-muted"><?= e(__('executive.approvals.empty_hint')) ?></p>
  </div>
<?php endif; ?>

<?php if ($total > 0): ?>
<?php foreach ($sections as $section): ?>
  <?php if (!$section['allowed']) { continue; } ?>
  <section class="card mb-3" aria-labelledby="approvals-<?= e($section['key']) ?>-title">
    <div class="card-header">
      <?= icon($section['icon']) ?>
      <span id="approvals-<?= e($section['key']) ?>-title"><?= e(__($section['label'])) ?></span>
      <span class="badge text-bg-<?= $section['rows'] === [] ? 'secondary' : 'warning' ?> ms-auto"><?= count($section['rows']) ?></span>
    </div>
    <?php if ($section['rows'] === []): ?>
      <div class="card-body text-muted small"><?= e(__('executive.approvals.section_empty')) ?></div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 n-table-stack">
          <thead>
            <tr>
              <th><?= e(__('executive.approvals.matter')) ?></th>
              <th><?= e(__('executive.department')) ?></th>
              <th><?= e(__($section['owner_label'])) ?></th>
              <th><?= e(__('executive.status')) ?></th>
              <th><?= e(__('executive.due')) ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($section['rows'] as $row): ?>
            <?php
            $department = currentLocale() === 'ar'
                ? ($row['department_name_ar'] ?? null)
                : ($row['department_name_en'] ?? null);
            $status = (string) ($row['status'] ?? '');
            $statusLabel = $section['status_key'] !== ''
                ? __('executive.' . $section['status_key'] . $status)
                : __('executive.approvals.minutes_pending');
            $link = $section['href'] . (int) $row['id'] . $section['anchor'];
            ?>
            <tr>
              <td data-label="<?= e(__('executive.approvals.matter')) ?>">
                <a href="<?= e($link) ?>"><strong><?= e((string) $row['title']) ?></strong></a>
                <small class="d-block text-muted" dir="ltr"><?= e((string) ($row['reference'] ?? '')) ?></small>
              </td>
              <td data-label="<?= e(__('executive.department')) ?>"><?= e(trim((string) ($department ?? '')) !== '' ? (string) $department : '—') ?></td>
              <td data-label="<?= e(__($section['owner_label'])) ?>"><?= e((string) ($row['owner_name'] ?? '—')) ?></td>
              <td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-warning"><?= e($statusLabel) ?></span></td>
              <td data-label="<?= e(__('executive.due')) ?>" dir="ltr"><?= e((string) ($row['due_on'] ?? '—')) ?></td>
              <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e($link) ?>"><?= e(__('executive.approvals.review')) ?></a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
