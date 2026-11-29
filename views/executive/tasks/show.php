<?php
/** @var array $task @var array $updates @var array $members @var array $departments @var bool $isManager @var bool $canManage @var bool $canReview @var bool $isAssignee @var array $documents */
use App\Middleware\CsrfMiddleware;
$pageTitle = $task['title'];
$activeNav = 'executive-tasks';
$statusBadge = static fn (string $s): string => match ($s) {
    'in_progress' => 'primary', 'awaiting_review' => 'warning', 'returned' => 'danger',
    'completed' => 'success', 'new', 'assigned', 'acknowledged' => 'info', default => 'secondary',
};
$priorityBadge = static fn (string $p): string => match ($p) {
    'critical' => 'danger', 'urgent' => 'warning', 'high' => 'info', default => 'secondary',
};
$targets = [
    'new' => ['acknowledged', 'in_progress', 'on_hold', 'cancelled'],
    'assigned' => ['acknowledged', 'in_progress', 'on_hold', 'cancelled'],
    'acknowledged' => ['in_progress', 'on_hold', 'cancelled'],
    'in_progress' => ['awaiting_review', 'on_hold', 'cancelled'],
    'returned' => ['in_progress', 'awaiting_review', 'cancelled'],
    'awaiting_review' => ['returned'],
    'on_hold' => ['in_progress', 'cancelled'],
    'completed' => [], 'cancelled' => [],
];
$allowed = $canManage
    ? ($targets[$task['status']] ?? [])
    : array_values(array_intersect($targets[$task['status']] ?? [], ['acknowledged', 'in_progress', 'awaiting_review']));
ob_start(); ?>
<p class="n-hero-sub"><span dir="ltr"><?= e($task['reference']) ?></span> · <?= e(__('executive.tasks.description')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <span class="badge text-bg-<?= e($statusBadge($task['status'])) ?>"><?= e(__('executive.task_status.' . $task['status'])) ?></span>
  <span class="badge text-bg-<?= e($priorityBadge($task['priority'])) ?>"><?= e(__('executive.priority.' . $task['priority'])) ?></span>
  <?php if ($task['due_on'] !== null): ?><span class="n-context-chip <?= e($task['due_on'] < date('Y-m-d') && !in_array($task['status'], ['completed','cancelled'], true) ? 'text-danger' : '') ?>"><?= icon('calendar') ?><span dir="ltr"><?= e($task['due_on']) ?></span></span><?php endif; ?>
  <a class="btn btn-sm btn-ghost ms-auto" href="/executive/tasks"><?= e(__('executive.back_to_list')) ?></a>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <section class="card mb-3" aria-labelledby="task-summary-title">
      <div class="card-header"><?= icon('clipboard-list') ?><span id="task-summary-title"><?= e(__('executive.tasks.details')) ?></span></div>
      <div class="card-body">
        <h2 class="h5" id="task-title"><?= e($task['title']) ?></h2>
        <p class="mb-3" style="white-space: pre-line"><?= e($task['description'] ?? '') ?: '<span class="text-muted">' . e(__('executive.no_description')) . '</span>' ?></p>
        <dl class="row mb-0 small">
          <dt class="col-sm-3"><?= e(__('executive.assignee')) ?></dt><dd class="col-sm-9"><?= e($task['assignee_name'] ?? __('executive.unassigned')) ?><?php if (!empty($task['position_name_en'])): ?> — <?= e(currentLocale() === 'ar' ? $task['position_name_ar'] : $task['position_name_en']) ?><?php endif; ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.department')) ?></dt><dd class="col-sm-9"><?= e($task['department_name_en'] !== null ? (currentLocale() === 'ar' ? $task['department_name_ar'] : $task['department_name_en']) : __('executive.none')) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.created_by')) ?></dt><dd class="col-sm-9"><?= e($task['creator_name'] ?? '—') ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.created_at')) ?></dt><dd class="col-sm-9" dir="ltr"><?= e((string) $task['created_at']) ?></dd>
          <?php if ($task['verified_at'] !== null): ?><dt class="col-sm-3"><?= e(__('executive.tasks.verified_by')) ?></dt><dd class="col-sm-9"><?= e($task['verifier_name'] ?? '—') ?> <span dir="ltr"><?= e((string) $task['verified_at']) ?></span><?php if (!empty($task['verified_for_name'])): ?><span class="d-block small text-muted"><?= e(__('executive.acting_for')) ?> <?= e($task['verified_for_name']) ?></span><?php endif; ?></dd><?php endif; ?>
          <?php if (!empty($task['completion_note'])): ?><dt class="col-sm-3"><?= e(__('executive.tasks.completion_note')) ?></dt><dd class="col-sm-9"><?= e($task['completion_note']) ?></dd><?php endif; ?>
        </dl>
        <div class="mt-3">
          <div class="d-flex justify-content-between small mb-1"><span><?= e(__('executive.tasks.progress')) ?></span><span dir="ltr"><?= (int) $task['progress'] ?>%</span></div>
          <div class="progress" role="progressbar" aria-valuenow="<?= (int) $task['progress'] ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e(__('executive.tasks.progress')) ?>"><div class="progress-bar" style="width: <?= (int) $task['progress'] ?>%"></div></div>
        </div>
        <?php if ($task['status'] === 'cancelled' && !empty($task['cancel_reason'])): ?><div class="alert alert-warning mt-3 mb-0"><?= e($task['cancel_reason']) ?></div><?php endif; ?>
      </div>
    </section>

    <section class="card mb-3" aria-labelledby="task-actions-title">
      <div class="card-header"><?= icon('activity') ?><span id="task-actions-title"><?= e(__('executive.tasks.actions')) ?></span></div>
      <div class="card-body">
        <?php if (!in_array($task['status'], ['completed','cancelled'], true)): ?>
          <form method="post" action="/executive/tasks/<?= (int) $task['id'] ?>/progress" class="row g-2 align-items-end mb-3">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-3"><label class="form-label" for="progress"><?= e(__('executive.tasks.progress')) ?> %</label><input class="form-control" type="number" min="0" max="100" step="5" id="progress" name="progress" value="<?= (int) $task['progress'] ?>"></div>
            <div class="col-md-6"><label class="form-label" for="progress-note"><?= e(__('executive.tasks.note')) ?></label><input class="form-control" id="progress-note" name="note" maxlength="500"></div>
            <div class="col-md-3 d-grid"><button class="btn btn-outline-primary" type="submit"><?= e(__('executive.tasks.update_progress')) ?></button></div>
          </form>
        <?php endif; ?>

        <?php if ($allowed !== []): ?>
          <form method="post" action="/executive/tasks/<?= (int) $task['id'] ?>/status" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-4"><label class="form-label" for="status"><?= e(__('executive.tasks.change_status')) ?></label><select class="form-select" id="status" name="status" required><option value=""><?= e(__('executive.select')) ?></option><?php foreach ($allowed as $target): ?><option value="<?= e($target) ?>"><?= e(__('executive.task_status.' . $target)) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-5"><label class="form-label" for="status-comment"><?= e(__('executive.comment')) ?></label><input class="form-control" id="status-comment" name="comment" maxlength="1000" placeholder="<?= e(__('executive.tasks.status_comment_hint')) ?>"></div>
            <div class="col-md-3 d-grid"><button class="btn btn-primary" type="submit"><?= e(__('executive.apply')) ?></button></div>
          </form>
        <?php else: ?>
          <p class="text-muted mb-0"><?= e(__('executive.tasks.no_actions')) ?></p>
        <?php endif; ?>

        <?php if ($task['status'] === 'awaiting_review' && $canReview): ?>
          <hr>
          <form method="post" action="/executive/tasks/<?= (int) $task['id'] ?>/verify" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-9"><label class="form-label" for="verify-note"><?= e(__('executive.tasks.verification_note')) ?></label><input class="form-control" id="verify-note" name="note" maxlength="1000"></div>
            <div class="col-md-3 d-grid"><button class="btn btn-success" type="submit"><?= icon('check') ?><?= e(__('executive.tasks.verify')) ?></button></div>
          </form>
        <?php endif; ?>
      </div>
    </section>

    <section class="card" aria-labelledby="task-timeline-title">
      <div class="card-header"><?= icon('activity') ?><span id="task-timeline-title"><?= e(__('executive.tasks.timeline')) ?></span></div>
      <div class="card-body">
        <ul class="n-activity-timeline">
          <?php foreach ($updates as $update): ?>
            <li><span class="n-activity-dot" aria-hidden="true"></span><div><strong><?= e($update['actor'] ?? __('executive.system_actor')) ?></strong><?php if (!empty($update['acting_for'])): ?> <span class="small text-muted"><?= e(__('executive.acting_for')) ?> <?= e($update['acting_for']) ?></span><?php endif; ?>
              <span class="badge text-bg-light ms-1"><?= e(__('executive.update_kind.' . $update['kind'])) ?></span>
              <?php if ($update['status_to'] !== null): ?><span class="small text-muted"><?= e(__('executive.task_status.' . $update['status_to'])) ?></span><?php endif; ?>
              <?php if ($update['progress'] !== null): ?><span class="small text-muted" dir="ltr"><?= (int) $update['progress'] ?>%</span><?php endif; ?>
              <?php if (!empty($update['body'])): ?><p class="mb-0"><?= e($update['body']) ?></p><?php endif; ?>
              <small class="d-block text-muted" dir="ltr"><?= e((string) $update['created_at']) ?></small></div></li>
          <?php endforeach; ?>
        </ul>
        <form method="post" action="/executive/tasks/<?= (int) $task['id'] ?>/comment" class="mt-3">
          <?= CsrfMiddleware::field() ?>
          <label class="form-label" for="comment"><?= e(__('executive.add_comment')) ?></label>
          <textarea class="form-control mb-2" id="comment" name="comment" rows="2" maxlength="2000" required></textarea>
          <button class="btn btn-outline-primary btn-sm" type="submit"><?= e(__('executive.post_comment')) ?></button>
        </form>
      </div>
    </section>

    <?php $documentEntityType = 'task'; $documentEntityId = (int) $task['id']; require dirname(__DIR__) . '/_linked_documents.php'; ?>
  </div>

  <div class="col-xl-4">
    <?php if ($canManage): ?>
      <section class="card mb-3" aria-labelledby="task-assign-title">
        <div class="card-header"><?= icon('users') ?><span id="task-assign-title"><?= e(__('executive.tasks.assignment')) ?></span></div>
        <div class="card-body">
          <form method="post" action="/executive/tasks/<?= (int) $task['id'] ?>/assign">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label" for="assignee"><?= e(__('executive.assignee')) ?></label>
            <select class="form-select mb-2" id="assignee" name="assignee_membership_id"><option value=""><?= e(__('executive.unassigned')) ?></option><?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $task['assignee_membership_id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['person_name']) ?> — <?= e(currentLocale() === 'ar' ? $m['position_name_ar'] : $m['position_name_en']) ?></option><?php endforeach; ?></select>
            <button class="btn btn-outline-primary w-100" type="submit"><?= e(__('executive.tasks.assign')) ?></button>
          </form>
        </div>
      </section>

      <details class="card mb-3">
        <summary class="card-header" style="cursor:pointer"><?= icon('edit') ?><?= e(__('executive.tasks.edit_details')) ?></summary>
        <div class="card-body">
          <form method="post" action="/executive/tasks/<?= (int) $task['id'] ?>">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label" for="edit-title"><?= e(__('executive.tasks.title')) ?></label><input class="form-control mb-2" id="edit-title" name="title" maxlength="200" required value="<?= e($task['title']) ?>">
            <label class="form-label" for="edit-description"><?= e(__('executive.description')) ?></label><textarea class="form-control mb-2" id="edit-description" name="description" rows="4"><?= e($task['description'] ?? '') ?></textarea>
            <label class="form-label" for="edit-priority"><?= e(__('executive.priority')) ?></label><select class="form-select mb-2" id="edit-priority" name="priority"><?php foreach (['low','normal','high','urgent','critical'] as $p): ?><option value="<?= e($p) ?>" <?= $task['priority'] === $p ? 'selected' : '' ?>><?= e(__('executive.priority.' . $p)) ?></option><?php endforeach; ?></select>
            <label class="form-label" for="edit-department"><?= e(__('executive.department')) ?></label><select class="form-select mb-2" id="edit-department" name="department_id"><option value=""><?= e(__('executive.none')) ?></option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) $task['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e(currentLocale() === 'ar' ? $d['name_ar'] : $d['name_en']) ?></option><?php endforeach; ?></select>
            <div class="row g-2 mb-2"><div class="col"><label class="form-label" for="edit-start"><?= e(__('executive.start_date')) ?></label><input class="form-control" type="date" id="edit-start" name="start_on" value="<?= e((string) ($task['start_on'] ?? '')) ?>"></div><div class="col"><label class="form-label" for="edit-due"><?= e(__('executive.due')) ?></label><input class="form-control" type="date" id="edit-due" name="due_on" value="<?= e((string) ($task['due_on'] ?? '')) ?>"></div></div>
            <button class="btn btn-primary w-100" type="submit"><?= e(__('common.save')) ?></button>
          </form>
        </div>
      </details>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
