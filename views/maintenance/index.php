<?php
/**
 * Maintenance queue: every report with its owner and promised deadline.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{q:string,status:string,priority:string,overdue:bool} $filters
 * @var array{assets_total:int,in_service:int,in_repair:int,retired:int,open_requests:int,overdue:int} $summary
 * @var list<string> $statuses @var list<string> $priorities
 * @var bool $canManage
 */
$pageTitle = __('maintenance.title');
$activeNav = 'maintenance';
$pageSubtitle = __('maintenance.subtitle');

ob_start(); ?>
<?php if ($canManage): ?>
  <a href="/maintenance/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('maintenance.report')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$statusTone = ['reported' => 'info', 'assigned' => 'warning', 'in_progress' => 'primary',
    'resolved' => 'success', 'verified' => 'success', 'cancelled' => 'secondary'];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('settings') ?></span>
      <div><div class="stat-value"><?= (int) $summary['open_requests'] ?></div><div class="text-muted small"><?= e(__('maintenance.kpi_open')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('alert-triangle') ?></span>
      <div><div class="stat-value"><?= (int) $summary['overdue'] ?></div><div class="text-muted small"><?= e(__('maintenance.kpi_overdue')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-indigo h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('archive') ?></span>
      <div><div class="stat-value"><?= (int) $summary['in_repair'] ?></div><div class="text-muted small"><?= e(__('maintenance.kpi_in_repair')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('check-circle') ?></span>
      <div><div class="stat-value"><?= (int) $summary['in_service'] ?></div><div class="text-muted small"><?= e(__('maintenance.kpi_in_service')) ?></div></div>
    </div></div>
  </div>
</div>

<?php if ($summary['overdue'] > 0): ?>
  <div class="alert alert-warning" role="status">
    <div class="d-flex align-items-start gap-2">
      <?= icon('alert-triangle', 'flex-shrink-0') ?>
      <div>
        <strong><?= e(__('maintenance.overdue_title', ['count' => (int) $summary['overdue']])) ?></strong>
        <div class="small"><?= e(__('maintenance.overdue_body')) ?></div>
      </div>
    </div>
  </div>
<?php endif; ?>

<form method="get" action="/maintenance" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-4">
      <label class="form-label" for="f-q"><?= e(__('maintenance.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(__('maintenance.search_placeholder')) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-status" name="status">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('maintenance.status.' . $status)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-priority"><?= e(__('maintenance.priority')) ?></label>
      <select class="form-select" id="f-priority" name="priority">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($priorities as $priority): ?>
          <option value="<?= e($priority) ?>" <?= $filters['priority'] === $priority ? 'selected' : '' ?>><?= e(__('maintenance.priority.' . $priority)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" id="f-overdue" name="overdue" value="1" <?= $filters['overdue'] ? 'checked' : '' ?>>
        <label class="form-check-label" for="f-overdue"><?= e(__('maintenance.only_overdue')) ?></label>
      </div>
    </div>
    <div class="col-6 col-md-2 d-flex gap-2">
      <button type="submit" class="btn btn-primary w-100"><?= e(__('common.apply')) ?></button>
      <a href="/maintenance" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('settings', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('maintenance.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('maintenance.empty_body')) ?></p>
    <?php if ($canManage): ?>
      <a href="/maintenance/create" class="btn btn-primary"><?= e(__('maintenance.report')) ?></a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="n-data-panel">
    <div class="table-responsive">
      <table class="table table-hover align-middle n-table-stack mb-0">
        <thead>
          <tr>
            <th scope="col"><?= e(__('maintenance.reference')) ?></th>
            <th scope="col"><?= e(__('maintenance.asset')) ?></th>
            <th scope="col"><?= e(__('maintenance.problem')) ?></th>
            <th scope="col"><?= e(__('maintenance.priority')) ?></th>
            <th scope="col"><?= e(__('common.status')) ?></th>
            <th scope="col"><?= e(__('maintenance.assignee')) ?></th>
            <th scope="col"><?= e(__('maintenance.due')) ?></th>
            <th scope="col" class="text-end" aria-label="<?= e(__('common.actions')) ?>"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td data-label="<?= e(__('maintenance.reference')) ?>" dir="ltr"><?= e((string) $row['reference']) ?></td>
              <td data-label="<?= e(__('maintenance.asset')) ?>">
                <a class="text-decoration-none" href="/assets/<?= (int) $row['asset_id'] ?>"><?= e((string) $row['asset_name']) ?></a>
                <div class="small text-muted" dir="ltr"><?= e((string) $row['asset_code']) ?></div>
              </td>
              <td data-label="<?= e(__('maintenance.problem')) ?>"><?= e((string) $row['problem']) ?></td>
              <td data-label="<?= e(__('maintenance.priority')) ?>">
                <span class="badge text-bg-<?= $row['priority'] === 'urgent' ? 'danger' : ($row['priority'] === 'high' ? 'warning' : 'secondary') ?>"><?= e(__('maintenance.priority.' . $row['priority'])) ?></span>
              </td>
              <td data-label="<?= e(__('common.status')) ?>">
                <span class="badge text-bg-<?= e($statusTone[$row['status']] ?? 'secondary') ?>"><?= e(__('maintenance.status.' . $row['status'])) ?></span>
                <?php if ((int) $row['is_overdue'] === 1): ?>
                  <span class="badge text-bg-danger"><?= e(__('maintenance.overdue')) ?></span>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('maintenance.assignee')) ?>"><?= e((string) ($row['assignee_name'] ?? '—')) ?></td>
              <td data-label="<?= e(__('maintenance.due')) ?>" dir="ltr"><?= e((string) ($row['due_at'] ?? '—')) ?></td>
              <td class="text-end">
                <a class="btn btn-sm btn-outline-secondary" href="/maintenance/<?= (int) $row['id'] ?>"><?= e(__('common.view')) ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="mt-3" aria-label="<?= e(__('common.pagination')) ?>">
      <ul class="pagination justify-content-center">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
          <li class="page-item <?= $i === $page ? 'active' : '' ?>">
            <a class="page-link" href="/maintenance?<?= e(http_build_query(array_filter([
              'q' => $filters['q'], 'status' => $filters['status'], 'priority' => $filters['priority'],
              'overdue' => $filters['overdue'] ? 1 : '',
            ]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
