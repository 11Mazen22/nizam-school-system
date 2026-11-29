<?php
/**
 * Offboarding cases.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{q:string,status:string} $filters
 * @var array{open:int,completed:int,cancelled:int} $summary
 * @var list<string> $statuses
 */
$pageTitle = __('offboarding.title');
$activeNav = 'offboarding';
$pageSubtitle = __('offboarding.subtitle');

ob_start(); ?>
<a href="/offboarding/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
  <?= icon('plus') ?><span><?= e(__('offboarding.new')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$tone = ['open' => 'warning', 'completed' => 'success', 'cancelled' => 'secondary'];
?>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="card stat-card stat-amber h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['open'] ?></div>
      <div class="text-muted small"><?= e(__('offboarding.status.open')) ?></div>
    </div></div>
  </div>
  <div class="col-12 col-md-4">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['completed'] ?></div>
      <div class="text-muted small"><?= e(__('offboarding.status.completed')) ?></div>
    </div></div>
  </div>
  <div class="col-12 col-md-4">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['cancelled'] ?></div>
      <div class="text-muted small"><?= e(__('offboarding.status.cancelled')) ?></div>
    </div></div>
  </div>
</div>

<form method="get" action="/offboarding" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-6">
      <label class="form-label" for="f-q"><?= e(__('offboarding.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-status" name="status">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('offboarding.status.' . $status)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary"><?= e(__('common.apply')) ?></button>
      <a href="/offboarding" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('user-x', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('offboarding.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('offboarding.empty_body')) ?></p>
    <a href="/offboarding/create" class="btn btn-primary"><?= e(__('offboarding.new')) ?></a>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('offboarding.reference')) ?></th>
          <th><?= e(__('offboarding.person')) ?></th>
          <th><?= e(__('offboarding.last_working_day')) ?></th>
          <th><?= e(__('offboarding.checklist')) ?></th>
          <th><?= e(__('common.status')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td dir="ltr"><a href="/offboarding/<?= (int) $row['id'] ?>"><?= e((string) $row['reference']) ?></a></td>
            <td>
              <div class="fw-semibold"><?= e((string) $row['full_name']) ?></div>
              <div class="small text-muted" dir="ltr"><?= e((string) $row['username']) ?></div>
            </td>
            <td dir="ltr"><?= e($row['last_working_day'] === null ? '—' : (string) $row['last_working_day']) ?></td>
            <td dir="ltr"><?= (int) $row['done_count'] ?> / <?= (int) $row['task_count'] ?></td>
            <td><span class="badge text-bg-<?= e($tone[$row['status']] ?? 'secondary') ?>"><?= e(__('offboarding.status.' . $row['status'])) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="mt-3" aria-label="<?= e(__('common.pagination')) ?>">
      <ul class="pagination justify-content-center">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
          <li class="page-item <?= $i === $page ? 'active' : '' ?>">
            <a class="page-link" href="/offboarding?<?= e(http_build_query(array_filter(['q' => $filters['q'], 'status' => $filters['status']]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
