<?php
/**
 * Emergency plans list.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{q:string,status:string,type:string} $filters
 * @var array{draft:int,approved:int,retired:int,overdue:int,drills:int} $summary
 * @var list<string> $statuses @var list<string> $types
 * @var string $today
 */
$pageTitle = __('emergency.title');
$activeNav = 'emergency';
$pageSubtitle = __('emergency.subtitle');

ob_start(); ?>
<?php if (hasPermission('emergency.manage')): ?>
  <a href="/emergency/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('emergency.new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$tone = ['draft' => 'secondary', 'approved' => 'success', 'retired' => 'danger'];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['draft'] ?></div>
      <div class="text-muted small"><?= e(__('emergency.status.draft')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['approved'] ?></div>
      <div class="text-muted small"><?= e(__('emergency.status.approved')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card <?= (int) $summary['overdue'] > 0 ? 'stat-amber' : '' ?> h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['overdue'] ?></div>
      <div class="text-muted small"><?= e(__('emergency.overdue')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['drills'] ?></div>
      <div class="text-muted small"><?= e(__('emergency.drills')) ?></div>
    </div></div>
  </div>
</div>

<form method="get" action="/emergency" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-4">
      <label class="form-label" for="f-q"><?= e(__('emergency.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-status" name="status">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('emergency.status.' . $status)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-type"><?= e(__('emergency.type')) ?></label>
      <select class="form-select" id="f-type" name="type">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($types as $type): ?>
          <option value="<?= e($type) ?>" <?= $filters['type'] === $type ? 'selected' : '' ?>><?= e(__('emergency.type.' . $type)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-4 d-flex gap-2">
      <button type="submit" class="btn btn-primary"><?= e(__('common.apply')) ?></button>
      <a href="/emergency" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('shield-alert', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('emergency.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('emergency.empty_body')) ?></p>
    <?php if (hasPermission('emergency.manage')): ?>
      <a href="/emergency/create" class="btn btn-primary"><?= e(__('emergency.new')) ?></a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('emergency.reference')) ?></th>
          <th><?= e(__('emergency.plan_title')) ?></th>
          <th><?= e(__('emergency.type')) ?></th>
          <th><?= e(__('emergency.version')) ?></th>
          <th><?= e(__('emergency.next_review')) ?></th>
          <th><?= e(__('emergency.drills')) ?></th>
          <th><?= e(__('common.status')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <?php $overdue = (string) $row['status'] === 'approved' && !empty($row['next_review_on']) && (string) $row['next_review_on'] < $today; ?>
          <tr>
            <td dir="ltr"><a href="/emergency/<?= (int) $row['id'] ?>"><?= e((string) $row['reference']) ?></a></td>
            <td><?= e((string) $row['title']) ?></td>
            <td><?= e(__('emergency.type.' . $row['plan_type'])) ?></td>
            <td dir="ltr"><?= (int) $row['version'] ?></td>
            <td dir="ltr" class="<?= $overdue ? 'text-danger fw-semibold' : '' ?>">
              <?= e($row['next_review_on'] === null ? '—' : (string) $row['next_review_on']) ?>
            </td>
            <td dir="ltr"><?= (int) $row['drill_count'] ?><?php if (!empty($row['last_drilled_on'])): ?> · <?= e((string) $row['last_drilled_on']) ?><?php endif; ?></td>
            <td><span class="badge text-bg-<?= e($tone[$row['status']] ?? 'secondary') ?>"><?= e(__('emergency.status.' . $row['status'])) ?></span></td>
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
            <a class="page-link" href="/emergency?<?= e(http_build_query(array_filter(['q' => $filters['q'], 'status' => $filters['status'], 'type' => $filters['type']]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
