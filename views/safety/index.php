<?php
/**
 * Safety inspections list.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{q:string,status:string,area:string} $filters
 * @var array{open:int,closed:int,unresolved:int,critical_open:int} $summary
 * @var list<string> $areas
 */
$pageTitle = __('safety.title');
$activeNav = 'safety';
$pageSubtitle = __('safety.subtitle');

ob_start(); ?>
<?php if (hasPermission('safety.manage')): ?>
  <a href="/safety/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('safety.new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$tone = ['open' => 'warning', 'closed' => 'success'];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['open'] ?></div>
      <div class="text-muted small"><?= e(__('safety.status.open')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['closed'] ?></div>
      <div class="text-muted small"><?= e(__('safety.status.closed')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card <?= (int) $summary['unresolved'] > 0 ? 'stat-amber' : '' ?> h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['unresolved'] ?></div>
      <div class="text-muted small"><?= e(__('safety.unresolved')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card <?= (int) $summary['critical_open'] > 0 ? 'stat-amber' : '' ?> h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['critical_open'] ?></div>
      <div class="text-muted small"><?= e(__('safety.critical_open')) ?></div>
    </div></div>
  </div>
</div>

<form method="get" action="/safety" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-4">
      <label class="form-label" for="f-q"><?= e(__('safety.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-status" name="status">
        <option value=""><?= e(__('common.all')) ?></option>
        <option value="open" <?= $filters['status'] === 'open' ? 'selected' : '' ?>><?= e(__('safety.status.open')) ?></option>
        <option value="closed" <?= $filters['status'] === 'closed' ? 'selected' : '' ?>><?= e(__('safety.status.closed')) ?></option>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-area"><?= e(__('safety.area')) ?></label>
      <select class="form-select" id="f-area" name="area">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($areas as $area): ?>
          <option value="<?= e($area) ?>" <?= $filters['area'] === $area ? 'selected' : '' ?>><?= e(__('safety.area.' . $area)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-4 d-flex gap-2">
      <button type="submit" class="btn btn-primary"><?= e(__('common.apply')) ?></button>
      <a href="/safety" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('clipboard-check', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('safety.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('safety.empty_body')) ?></p>
    <?php if (hasPermission('safety.manage')): ?>
      <a href="/safety/create" class="btn btn-primary"><?= e(__('safety.new')) ?></a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('safety.reference')) ?></th>
          <th><?= e(__('safety.area')) ?></th>
          <th><?= e(__('safety.inspected_on')) ?></th>
          <th><?= e(__('safety.inspector')) ?></th>
          <th><?= e(__('safety.checklist')) ?></th>
          <th><?= e(__('safety.findings')) ?></th>
          <th><?= e(__('common.status')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td dir="ltr"><a href="/safety/<?= (int) $row['id'] ?>"><?= e((string) $row['reference']) ?></a></td>
            <td><?= e(__('safety.area.' . $row['area'])) ?></td>
            <td dir="ltr"><?= e((string) $row['inspected_on']) ?></td>
            <td><?= e((string) ($row['inspector_name'] ?? '—')) ?></td>
            <td dir="ltr"><?= (int) $row['check_count'] ?></td>
            <td dir="ltr">
              <?= (int) $row['finding_count'] ?>
              <?php if ((int) $row['unresolved_count'] > 0): ?>
                <span class="badge text-bg-warning"><?= (int) $row['unresolved_count'] ?> <?= e(__('safety.unresolved_short')) ?></span>
              <?php endif; ?>
            </td>
            <td><span class="badge text-bg-<?= e($tone[$row['status']] ?? 'secondary') ?>"><?= e(__('safety.status.' . $row['status'])) ?></span></td>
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
            <a class="page-link" href="/safety?<?= e(http_build_query(array_filter(['q' => $filters['q'], 'status' => $filters['status'], 'area' => $filters['area']]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
