<?php
/**
 * Asset register: what the school owns, where it is and who holds it.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{q:string,category:string,status:string,condition:string} $filters
 * @var array{assets_total:int,in_service:int,in_repair:int,retired:int,open_requests:int,overdue:int} $summary
 * @var list<string> $categories @var list<string> $conditions @var list<string> $statuses
 * @var bool $canManage
 */
$pageTitle = __('assets.title');
$activeNav = 'assets';
$pageSubtitle = __('assets.subtitle');

ob_start(); ?>
<?php if ($canManage): ?>
  <a href="/assets/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('assets.new_asset')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$statusTone = ['in_service' => 'success', 'in_repair' => 'warning', 'retired' => 'secondary', 'disposed' => 'dark'];
$conditionTone = ['new' => 'success', 'good' => 'success', 'fair' => 'warning', 'poor' => 'danger', 'unserviceable' => 'dark'];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('archive') ?></span>
      <div><div class="stat-value"><?= (int) $summary['assets_total'] ?></div><div class="text-muted small"><?= e(__('assets.kpi_total')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('check-circle') ?></span>
      <div><div class="stat-value"><?= (int) $summary['in_service'] ?></div><div class="text-muted small"><?= e(__('assets.kpi_in_service')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('settings') ?></span>
      <div><div class="stat-value"><?= (int) $summary['in_repair'] ?></div><div class="text-muted small"><?= e(__('assets.kpi_in_repair')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-indigo h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('alert-triangle') ?></span>
      <div><div class="stat-value"><?= (int) $summary['overdue'] ?></div><div class="text-muted small"><?= e(__('assets.kpi_overdue_repairs')) ?></div></div>
    </div></div>
  </div>
</div>

<form method="get" action="/assets" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-4">
      <label class="form-label" for="f-q"><?= e(__('assets.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(__('assets.search_placeholder')) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-category"><?= e(__('assets.category')) ?></label>
      <select class="form-select" id="f-category" name="category">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($categories as $category): ?>
          <option value="<?= e($category) ?>" <?= $filters['category'] === $category ? 'selected' : '' ?>><?= e(__('assets.category.' . $category)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-status" name="status">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('assets.status.' . $status)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-condition"><?= e(__('assets.condition')) ?></label>
      <select class="form-select" id="f-condition" name="condition">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($conditions as $condition): ?>
          <option value="<?= e($condition) ?>" <?= $filters['condition'] === $condition ? 'selected' : '' ?>><?= e(__('assets.condition.' . $condition)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2 d-flex gap-2">
      <button type="submit" class="btn btn-primary w-100"><?= e(__('common.apply')) ?></button>
      <a href="/assets" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('archive', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('assets.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('assets.empty_body')) ?></p>
    <?php if ($canManage): ?>
      <a href="/assets/create" class="btn btn-primary"><?= e(__('assets.new_asset')) ?></a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="n-data-panel">
    <div class="table-responsive">
      <table class="table table-hover align-middle n-table-stack mb-0">
        <thead>
          <tr>
            <th scope="col"><?= e(__('assets.name')) ?></th>
            <th scope="col"><?= e(__('assets.category')) ?></th>
            <th scope="col"><?= e(__('assets.location')) ?></th>
            <th scope="col"><?= e(__('assets.custodian')) ?></th>
            <th scope="col"><?= e(__('assets.condition')) ?></th>
            <th scope="col"><?= e(__('common.status')) ?></th>
            <th scope="col" class="text-end" aria-label="<?= e(__('common.actions')) ?>"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td data-label="<?= e(__('assets.name')) ?>">
                <a class="fw-semibold text-decoration-none" href="/assets/<?= (int) $row['id'] ?>"><?= e((string) $row['name']) ?></a>
                <div class="small text-muted" dir="ltr"><?= e((string) $row['asset_code']) ?></div>
              </td>
              <td data-label="<?= e(__('assets.category')) ?>"><?= e(__('assets.category.' . $row['category'])) ?></td>
              <td data-label="<?= e(__('assets.location')) ?>">
                <?php if (!empty($row['room_code'])): ?>
                  <span dir="ltr"><?= e((string) $row['room_code']) ?></span>
                  <div class="small text-muted"><?= e((string) (currentLocale() === 'ar' ? $row['room_name_ar'] : $row['room_name_en'])) ?></div>
                <?php else: ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('assets.custodian')) ?>">
                <?= e((string) ($row['custodian_name'] ?? '—')) ?>
              </td>
              <td data-label="<?= e(__('assets.condition')) ?>">
                <span class="badge text-bg-<?= e($conditionTone[$row['condition_state']] ?? 'secondary') ?>"><?= e(__('assets.condition.' . $row['condition_state'])) ?></span>
              </td>
              <td data-label="<?= e(__('common.status')) ?>">
                <span class="badge text-bg-<?= e($statusTone[$row['status']] ?? 'secondary') ?>"><?= e(__('assets.status.' . $row['status'])) ?></span>
                <?php if ((int) $row['open_requests'] > 0): ?>
                  <div class="small text-muted"><?= e(__('assets.open_repairs', ['count' => (int) $row['open_requests']])) ?></div>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <a class="btn btn-sm btn-outline-secondary" href="/assets/<?= (int) $row['id'] ?>"><?= e(__('common.view')) ?></a>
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
            <a class="page-link" href="/assets?<?= e(http_build_query(array_filter([
              'q' => $filters['q'], 'category' => $filters['category'],
              'status' => $filters['status'], 'condition' => $filters['condition'],
            ]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
