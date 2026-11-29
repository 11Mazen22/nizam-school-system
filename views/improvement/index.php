<?php
/**
 * School improvement plans.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{q:string,status:string} $filters
 * @var array{draft:int,active:int,completed:int,cancelled:int} $summary
 * @var list<string> $statuses
 */
$pageTitle = __('improvement.title');
$activeNav = 'improvement';
$pageSubtitle = __('improvement.subtitle');

ob_start(); ?>
<a href="/improvement/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
  <?= icon('plus') ?><span><?= e(__('improvement.new')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$tone = ['draft' => 'secondary', 'active' => 'warning', 'completed' => 'success', 'cancelled' => 'danger'];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['draft'] ?></div>
      <div class="text-muted small"><?= e(__('improvement.status.draft')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['active'] ?></div>
      <div class="text-muted small"><?= e(__('improvement.status.active')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['completed'] ?></div>
      <div class="text-muted small"><?= e(__('improvement.status.completed')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['cancelled'] ?></div>
      <div class="text-muted small"><?= e(__('improvement.status.cancelled')) ?></div>
    </div></div>
  </div>
</div>

<form method="get" action="/improvement" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-6">
      <label class="form-label" for="f-q"><?= e(__('improvement.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-status" name="status">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('improvement.status.' . $status)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary"><?= e(__('common.apply')) ?></button>
      <a href="/improvement" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('target', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('improvement.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('improvement.empty_body')) ?></p>
    <a href="/improvement/create" class="btn btn-primary"><?= e(__('improvement.new')) ?></a>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('improvement.reference')) ?></th>
          <th><?= e(__('improvement.plan_title')) ?></th>
          <th><?= e(__('improvement.owner')) ?></th>
          <th><?= e(__('improvement.goals_reviewed')) ?></th>
          <th><?= e(__('improvement.actions_done')) ?></th>
          <th><?= e(__('common.status')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td dir="ltr"><a href="/improvement/<?= (int) $row['id'] ?>"><?= e((string) $row['reference']) ?></a></td>
            <td><?= e((string) $row['title']) ?></td>
            <td><?= e((string) ($row['owner_name'] ?? '—')) ?></td>
            <td dir="ltr"><?= (int) $row['reviewed_count'] ?> / <?= (int) $row['goal_count'] ?></td>
            <td dir="ltr"><?= (int) $row['done_count'] ?> / <?= (int) $row['action_count'] ?></td>
            <td><span class="badge text-bg-<?= e($tone[$row['status']] ?? 'secondary') ?>"><?= e(__('improvement.status.' . $row['status'])) ?></span></td>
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
            <a class="page-link" href="/improvement?<?= e(http_build_query(array_filter(['q' => $filters['q'], 'status' => $filters['status']]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
