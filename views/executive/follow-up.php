<?php
/** @var array $tasks @var array $decisions @var array $requests @var bool $isManager */
use App\Middleware\CsrfMiddleware;
$pageTitle = __('executive.followup.title');
$activeNav = 'executive-follow-up';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.followup.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?><?php if ($isManager): ?><form method="post" action="/executive/follow-up/reminders"><?= CsrfMiddleware::field() ?><button class="btn btn-outline-primary" type="submit"><?= icon('bell') ?><?= e(__('executive.followup.run_reminders')) ?></button></form><?php endif; ?><?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php'; ?>

<div class="alert alert-info d-flex gap-2 align-items-start"><?= icon('info', 'flex-shrink-0') ?><span><?= e(__('executive.followup.explanation')) ?></span></div>

<section class="card mb-3" aria-labelledby="followup-tasks-title">
  <div class="card-header"><?= icon('clipboard-list') ?><span id="followup-tasks-title"><?= e(__('executive.followup.tasks')) ?></span><span class="badge text-bg-warning ms-auto"><?= count($tasks) ?></span></div>
  <?php if ($tasks === []): ?><div class="card-body text-muted"><?= e(__('executive.followup.no_tasks')) ?></div><?php else: ?>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
      <thead><tr><th><?= e(__('executive.tasks.title')) ?></th><th><?= e(__('executive.assignee')) ?></th><th><?= e(__('executive.due')) ?></th><th><?= e(__('executive.followup.delay')) ?></th></tr></thead>
      <tbody><?php foreach ($tasks as $task): ?>
        <tr>
          <td data-label="<?= e(__('executive.tasks.title')) ?>"><a href="/executive/tasks/<?= (int) $task['id'] ?>"><strong><?= e($task['title']) ?></strong></a><small class="d-block text-muted" dir="ltr"><?= e($task['reference']) ?></small></td>
          <td data-label="<?= e(__('executive.assignee')) ?>"><?= e($task['assignee_name'] ?? __('executive.unassigned')) ?></td>
          <td data-label="<?= e(__('executive.due')) ?>" dir="ltr"><?= e($task['due_on'] ?? '—') ?></td>
          <td data-label="<?= e(__('executive.followup.delay')) ?>"><?php if ((int) $task['days_overdue'] > 0): ?><span class="badge text-bg-danger" dir="ltr"><?= (int) $task['days_overdue'] ?> <?= e(__('executive.days')) ?></span><?php else: ?><span class="text-muted"><?= $task['due_on'] === null ? e(__('executive.followup.unassigned')) : e(__('executive.followup.not_due')) ?></span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>

<?php if ($isManager): ?>
<section class="card mb-3" aria-labelledby="followup-decisions-title">
  <div class="card-header"><?= icon('shield-check') ?><span id="followup-decisions-title"><?= e(__('executive.followup.decisions')) ?></span><span class="badge text-bg-warning ms-auto"><?= count($decisions) ?></span></div>
  <?php if ($decisions === []): ?><div class="card-body text-muted"><?= e(__('executive.followup.no_decisions')) ?></div><?php else: ?>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
      <thead><tr><th><?= e(__('executive.decisions.subject')) ?></th><th><?= e(__('executive.owner')) ?></th><th><?= e(__('executive.status')) ?></th><th><?= e(__('executive.due')) ?></th></tr></thead>
      <tbody><?php foreach ($decisions as $decision): ?>
        <tr><td data-label="<?= e(__('executive.decisions.subject')) ?>"><a href="/executive/decisions/<?= (int) $decision['id'] ?>"><?= e($decision['subject']) ?></a></td><td data-label="<?= e(__('executive.owner')) ?>"><?= e($decision['owner_name'] ?? __('executive.unassigned')) ?></td><td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-secondary"><?= e(__('executive.decision_status.' . $decision['status'])) ?></span></td><td data-label="<?= e(__('executive.due')) ?>" dir="ltr"><?= e($decision['due_on'] ?? '—') ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="card" aria-labelledby="followup-requests-title">
  <div class="card-header"><?= icon('inbox') ?><span id="followup-requests-title"><?= e(__('executive.followup.requests')) ?></span><span class="badge text-bg-warning ms-auto"><?= count($requests) ?></span></div>
  <?php if ($requests === []): ?><div class="card-body text-muted"><?= e(__('executive.followup.no_requests')) ?></div><?php else: ?>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
      <thead><tr><th><?= e(__('executive.requests.subject')) ?></th><th><?= e(__('executive.requests.requester')) ?></th><th><?= e(__('executive.status')) ?></th><th><?= e(__('executive.due')) ?></th></tr></thead>
      <tbody><?php foreach ($requests as $requestRecord): ?>
        <tr><td data-label="<?= e(__('executive.requests.subject')) ?>"><a href="/executive/requests/<?= (int) $requestRecord['id'] ?>"><?= e($requestRecord['subject']) ?></a></td><td data-label="<?= e(__('executive.requests.requester')) ?>"><?= e($requestRecord['requester_name'] ?? '—') ?></td><td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-secondary"><?= e(__('executive.request_status.' . $requestRecord['status'])) ?></span></td><td data-label="<?= e(__('executive.due')) ?>" dir="ltr"><?= e($requestRecord['due_on'] ?? '—') ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
