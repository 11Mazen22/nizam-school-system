<?php
/**
 * Access review cycles.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{q:string,status:string} $filters
 * @var array{reviews:int,completed:int,pending_decisions:int,offboard:int} $summary
 * @var list<string> $statuses
 */
$pageTitle = __('access_reviews.title');
$activeNav = 'access-reviews';
$pageSubtitle = __('access_reviews.subtitle');

ob_start(); ?>
<a href="/access-reviews/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
  <?= icon('plus') ?><span><?= e(__('access_reviews.new')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$tone = ['draft' => 'warning', 'completed' => 'success'];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['reviews'] ?></div>
      <div class="text-muted small"><?= e(__('access_reviews.kpi_reviews')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['completed'] ?></div>
      <div class="text-muted small"><?= e(__('access_reviews.kpi_completed')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['pending_decisions'] ?></div>
      <div class="text-muted small"><?= e(__('access_reviews.kpi_pending')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-indigo h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['offboard'] ?></div>
      <div class="text-muted small"><?= e(__('access_reviews.kpi_offboard')) ?></div>
    </div></div>
  </div>
</div>

<form method="get" action="/access-reviews" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-6">
      <label class="form-label" for="f-q"><?= e(__('access_reviews.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-status" name="status">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('access_reviews.status.' . $status)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary"><?= e(__('common.apply')) ?></button>
      <a href="/access-reviews" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('shield-check', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('access_reviews.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('access_reviews.empty_body')) ?></p>
    <a href="/access-reviews/create" class="btn btn-primary"><?= e(__('access_reviews.new')) ?></a>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('access_reviews.reference')) ?></th>
          <th><?= e(__('access_reviews.review_title')) ?></th>
          <th><?= e(__('access_reviews.scope')) ?></th>
          <th><?= e(__('access_reviews.accounts')) ?></th>
          <th><?= e(__('common.status')) ?></th>
          <th><?= e(__('access_reviews.started')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td dir="ltr"><a href="/access-reviews/<?= (int) $row['id'] ?>"><?= e((string) $row['reference']) ?></a></td>
            <td><?= e((string) $row['title']) ?></td>
            <td><?= e(__('access_reviews.scope.' . $row['scope'])) ?></td>
            <td>
              <?= e(__('access_reviews.account_count', ['count' => (int) $row['account_count']])) ?>
              <?php if ((int) $row['pending_count'] > 0): ?>
                <span class="badge text-bg-warning ms-1"><?= e(__('access_reviews.pending_count', ['count' => (int) $row['pending_count']])) ?></span>
              <?php endif; ?>
            </td>
            <td><span class="badge text-bg-<?= e($tone[$row['status']] ?? 'secondary') ?>"><?= e(__('access_reviews.status.' . $row['status'])) ?></span></td>
            <td dir="ltr"><?= e(substr((string) $row['started_at'], 0, 10)) ?></td>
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
            <a class="page-link" href="/access-reviews?<?= e(http_build_query(array_filter(['q' => $filters['q'], 'status' => $filters['status']]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
