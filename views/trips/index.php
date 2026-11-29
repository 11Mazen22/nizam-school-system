<?php
/**
 * Trips and activities list.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{q:string,status:string} $filters
 * @var array{planned:int,approved:int,completed:int,cancelled:int,consent_outstanding:int} $summary
 * @var list<string> $statuses
 */
$pageTitle = __('trips.title');
$activeNav = 'trips';
$pageSubtitle = __('trips.subtitle');

ob_start(); ?>
<?php if (hasPermission('trips.manage')): ?>
  <a href="/trips/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('trips.new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$tone = ['planned' => 'warning', 'approved' => 'info', 'completed' => 'success', 'cancelled' => 'secondary'];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['planned'] ?></div>
      <div class="text-muted small"><?= e(__('trips.status.planned')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['approved'] ?></div>
      <div class="text-muted small"><?= e(__('trips.status.approved')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['completed'] ?></div>
      <div class="text-muted small"><?= e(__('trips.status.completed')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card <?= (int) $summary['consent_outstanding'] > 0 ? 'stat-amber' : '' ?> h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['consent_outstanding'] ?></div>
      <div class="text-muted small"><?= e(__('trips.consent_outstanding')) ?></div>
    </div></div>
  </div>
</div>

<form method="get" action="/trips" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-5">
      <label class="form-label" for="f-q"><?= e(__('trips.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-status" name="status">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('trips.status.' . $status)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-4 d-flex gap-2">
      <button type="submit" class="btn btn-primary"><?= e(__('common.apply')) ?></button>
      <a href="/trips" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('map-pin', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('trips.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('trips.empty_body')) ?></p>
    <?php if (hasPermission('trips.manage')): ?>
      <a href="/trips/create" class="btn btn-primary"><?= e(__('trips.new')) ?></a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('trips.reference')) ?></th>
          <th><?= e(__('trips.title_field')) ?></th>
          <th><?= e(__('trips.destination')) ?></th>
          <th><?= e(__('trips.starts_at')) ?></th>
          <th><?= e(__('trips.lead')) ?></th>
          <th><?= e(__('trips.participants')) ?></th>
          <th><?= e(__('common.status')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td dir="ltr"><a href="/trips/<?= (int) $row['id'] ?>"><?= e((string) $row['reference']) ?></a></td>
            <td><?= e((string) $row['title']) ?></td>
            <td><?= e((string) $row['destination']) ?></td>
            <td dir="ltr"><?= e(date('Y-m-d H:i', strtotime((string) $row['starts_at']))) ?></td>
            <td><?= e((string) ($row['lead_name'] ?? '—')) ?></td>
            <td dir="ltr">
              <?= (int) $row['consented_count'] ?> / <?= (int) $row['participant_count'] ?>
              <?php if ((int) $row['pending_count'] > 0): ?>
                <span class="badge text-bg-warning"><?= (int) $row['pending_count'] ?> <?= e(__('trips.pending_short')) ?></span>
              <?php endif; ?>
            </td>
            <td><span class="badge text-bg-<?= e($tone[$row['status']] ?? 'secondary') ?>"><?= e(__('trips.status.' . $row['status'])) ?></span></td>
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
            <a class="page-link" href="/trips?<?= e(http_build_query(array_filter(['q' => $filters['q'], 'status' => $filters['status']]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
