<?php
/** @var array $tasks @var int $total @var int $page @var int $pages @var array $filters @var array $departments @var array $members @var bool $isManager */
$pageTitle = __('executive.tasks.title');
$activeNav = 'executive-tasks';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.tasks.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?>
<?php if ($isManager): ?><a class="btn btn-primary" href="/executive/tasks/create"><?= icon('plus') ?><?= e(__('executive.tasks.new')) ?></a><?php endif; ?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php';
$badgeFor = static function (string $status): string {
    return match ($status) {
        'new' => 'secondary', 'assigned' => 'info', 'acknowledged' => 'info',
        'in_progress' => 'primary', 'awaiting_review' => 'warning', 'returned' => 'danger',
        'completed' => 'success', 'cancelled' => 'secondary', 'on_hold' => 'secondary',
        default => 'secondary',
    };
};
$priorityBadge = static fn (string $p): string => match ($p) {
    'critical' => 'danger', 'urgent' => 'warning', 'high' => 'info', default => 'secondary',
};
?>

<form class="n-filter-bar card card-body mb-3" method="get" action="/executive/tasks">
  <div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label" for="q"><?= e(__('executive.search')) ?></label><input class="form-control" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(__('executive.tasks.search_placeholder')) ?>"></div>
    <div class="col-md-2"><label class="form-label" for="status"><?= e(__('executive.status')) ?></label><select class="form-select" id="status" name="status"><option value=""><?= e(__('executive.all')) ?></option><?php foreach (['new','assigned','acknowledged','in_progress','awaiting_review','returned','completed','cancelled','on_hold'] as $st): ?><option value="<?= e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= e(__('executive.task_status.' . $st)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label" for="priority"><?= e(__('executive.priority')) ?></label><select class="form-select" id="priority" name="priority"><option value=""><?= e(__('executive.all')) ?></option><?php foreach (['critical','urgent','high','normal','low'] as $p): ?><option value="<?= e($p) ?>" <?= $filters['priority'] === $p ? 'selected' : '' ?>><?= e(__('executive.priority.' . $p)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label" for="department"><?= e(__('executive.department')) ?></label><select class="form-select" id="department" name="department"><option value=""><?= e(__('executive.all')) ?></option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $filters['department'] === (int) $d['id'] ? 'selected' : '' ?>><?= e(currentLocale() === 'ar' ? $d['name_ar'] : $d['name_en']) ?></option><?php endforeach; ?></select></div>
    <?php if ($isManager): ?><div class="col-md-2"><label class="form-label" for="assignee"><?= e(__('executive.assignee')) ?></label><select class="form-select" id="assignee" name="assignee"><option value=""><?= e(__('executive.all')) ?></option><?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $filters['assignee'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['person_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div class="col-md-1 d-grid"><button class="btn btn-primary" type="submit"><?= icon('search') ?><span class="visually-hidden"><?= e(__('executive.filter')) ?></span></button></div>
  </div>
  <div class="d-flex gap-2 mt-2">
    <a class="btn btn-sm btn-ghost <?= $filters['due'] === 'overdue' ? 'active' : '' ?>" href="/executive/tasks?due=overdue"><?= e(__('executive.tasks.overdue_only')) ?></a>
    <a class="btn btn-sm btn-ghost <?= $filters['due'] === 'week' ? 'active' : '' ?>" href="/executive/tasks?due=week"><?= e(__('executive.tasks.due_week')) ?></a>
    <a class="btn btn-sm btn-ghost" href="/executive/tasks"><?= e(__('executive.clear_filters')) ?></a>
    <span class="ms-auto text-muted small"><?= e(__('executive.results', ['count' => (string) $total])) ?></span>
  </div>
</form>

<?php if ($tasks === []): ?>
  <div class="n-empty-state"><div class="n-empty-icon"><?= icon('clipboard-list') ?></div><h2 class="n-empty-title"><?= e(__('executive.tasks.empty_title')) ?></h2><p class="n-empty-description"><?= e(__('executive.tasks.empty_description')) ?></p><?php if ($isManager): ?><a class="btn btn-primary" href="/executive/tasks/create"><?= icon('plus') ?><?= e(__('executive.tasks.new')) ?></a><?php endif; ?></div>
<?php else: ?>
  <div class="n-data-panel">
    <div class="table-responsive"><table class="table table-hover align-middle n-table-stack mb-0">
      <thead><tr><th><?= e(__('executive.tasks.title')) ?></th><th><?= e(__('executive.assignee')) ?></th><th><?= e(__('executive.priority')) ?></th><th><?= e(__('executive.status')) ?></th><th><?= e(__('executive.due')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($tasks as $task): ?>
        <tr>
          <td data-label="<?= e(__('executive.tasks.title')) ?>"><a href="/executive/tasks/<?= (int) $task['id'] ?>"><strong><?= e($task['title']) ?></strong></a><small class="d-block text-muted" dir="ltr"><?= e($task['reference']) ?></small></td>
          <td data-label="<?= e(__('executive.assignee')) ?>"><?= e($task['assignee_name'] ?? __('executive.unassigned')) ?><?php if (!empty($task['department_name_en'])): ?><small class="d-block text-muted"><?= e(currentLocale() === 'ar' ? $task['department_name_ar'] : $task['department_name_en']) ?></small><?php endif; ?></td>
          <td data-label="<?= e(__('executive.priority')) ?>"><span class="badge text-bg-<?= e($priorityBadge($task['priority'])) ?>"><?= e(__('executive.priority.' . $task['priority'])) ?></span></td>
          <td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-<?= e($badgeFor($task['status'])) ?>"><?= e(__('executive.task_status.' . $task['status'])) ?></span><?php if ((int) $task['progress'] > 0): ?><small class="d-block text-muted" dir="ltr"><?= (int) $task['progress'] ?>%</small><?php endif; ?></td>
          <td data-label="<?= e(__('executive.due')) ?>"><span dir="ltr" class="<?= e($task['due_on'] !== null && $task['due_on'] < date('Y-m-d') && !in_array($task['status'], ['completed','cancelled'], true) ? 'text-danger fw-semibold' : '') ?>"><?= e($task['due_on'] ?? '—') ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <?php if ($pages > 1): ?>
    <nav class="mt-3" aria-label="<?= e(__('executive.pagination')) ?>"><ul class="pagination justify-content-center">
      <?php for ($i = 1; $i <= $pages; $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="/executive/tasks?<?= e(http_build_query(array_filter($filters, static fn ($v): bool => $v !== '' && $v !== 0) + ['page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?>
    </ul></nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
