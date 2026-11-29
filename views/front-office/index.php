<?php
/**
 * Front office register: every request taken at the desk, with its SLA state.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{status:string,category:string,channel:string,priority:string,overdue:bool,q:string} $filters
 * @var array{new:int,assigned:int,in_progress:int,resolved:int,closed:int,open:int,overdue:int,visitors_on_site:int} $summary
 * @var list<array<string,mixed>> $overdueRows
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('front_office.title');
$activeNav = 'front-office';
$pageSubtitle = __('front_office.subtitle');
$canManage = hasPermission('front_office.manage');

ob_start(); ?>
<a href="/requests" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('clipboard-list') ?><span><?= e(__('front_office.desk_title')) ?></span>
</a>
<a href="/front-office/visitors" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('users') ?><span><?= e(__('front_office.visitor_log')) ?></span>
</a>
<?php if ($canManage): ?>
  <a href="/front-office/requests/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('front_office.new_request')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$statusTone = [
    'new' => 'info', 'assigned' => 'warning', 'in_progress' => 'primary',
    'resolved' => 'success', 'closed' => 'secondary',
];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('inbox') ?></span>
      <div><div class="stat-value"><?= (int) $summary['open'] ?></div><div class="text-muted small"><?= e(__('front_office.kpi_open')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('alert-triangle') ?></span>
      <div><div class="stat-value"><?= (int) $summary['overdue'] ?></div><div class="text-muted small"><?= e(__('front_office.kpi_overdue')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('check-circle') ?></span>
      <div><div class="stat-value"><?= (int) $summary['resolved'] + (int) $summary['closed'] ?></div><div class="text-muted small"><?= e(__('front_office.kpi_resolved')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-indigo h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('users') ?></span>
      <div><div class="stat-value"><?= (int) $summary['visitors_on_site'] ?></div><div class="text-muted small"><?= e(__('front_office.kpi_on_site')) ?></div></div>
    </div></div>
  </div>
</div>

<?php if ($summary['overdue'] > 0): ?>
  <div class="alert alert-warning" role="status">
    <div class="d-flex align-items-start gap-2 mb-2">
      <?= icon('alert-triangle', 'flex-shrink-0') ?>
      <div>
        <strong><?= e(__('front_office.overdue_title', ['count' => (int) $summary['overdue']])) ?></strong>
        <div class="small"><?= e(__('front_office.overdue_body')) ?></div>
      </div>
    </div>
    <ul class="mb-0 small">
      <?php foreach ($overdueRows as $row): ?>
        <li>
          <a href="/front-office/requests/<?= (int) $row['id'] ?>"><?= e((string) $row['reference']) ?></a>
          — <?= e((string) $row['subject']) ?>
          <span class="text-muted" dir="ltr">(<?= e((string) $row['due_at']) ?>)</span>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="get" action="/front-office" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-3">
      <label class="form-label" for="f-q"><?= e(__('front_office.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-status" name="status">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('front_office.status.' . $status)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-category"><?= e(__('front_office.category')) ?></label>
      <select class="form-select" id="f-category" name="category">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($categories as $category): ?>
          <option value="<?= e($category) ?>" <?= $filters['category'] === $category ? 'selected' : '' ?>><?= e(__('front_office.category.' . $category)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-channel"><?= e(__('front_office.channel')) ?></label>
      <select class="form-select" id="f-channel" name="channel">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($channels as $channel): ?>
          <option value="<?= e($channel) ?>" <?= $filters['channel'] === $channel ? 'selected' : '' ?>><?= e(__('front_office.channel.' . $channel)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 d-flex gap-2">
      <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" id="f-overdue" name="overdue" value="1" <?= $filters['overdue'] ? 'checked' : '' ?>>
        <label class="form-check-label" for="f-overdue"><?= e(__('front_office.only_overdue')) ?></label>
      </div>
      <button type="submit" class="btn btn-primary ms-auto"><?= e(__('common.apply')) ?></button>
      <a href="/front-office" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('inbox', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('front_office.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('front_office.empty_body')) ?></p>
    <?php if ($canManage): ?>
      <a href="/front-office/requests/create" class="btn btn-primary"><?= e(__('front_office.new_request')) ?></a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="n-data-panel">
    <div class="table-responsive">
      <table class="table table-hover align-middle n-table-stack mb-0">
        <thead>
          <tr>
            <th scope="col"><?= e(__('front_office.subject')) ?></th>
            <th scope="col"><?= e(__('front_office.requester')) ?></th>
            <th scope="col"><?= e(__('front_office.category')) ?></th>
            <th scope="col"><?= e(__('front_office.priority')) ?></th>
            <th scope="col"><?= e(__('common.status')) ?></th>
            <th scope="col"><?= e(__('front_office.due')) ?></th>
            <th scope="col" class="text-end" aria-label="<?= e(__('common.actions')) ?>"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td data-label="<?= e(__('front_office.subject')) ?>">
                <a class="fw-semibold text-decoration-none" href="/front-office/requests/<?= (int) $row['id'] ?>"><?= e((string) $row['subject']) ?></a>
                <div class="small text-muted" dir="ltr"><?= e((string) $row['reference']) ?></div>
              </td>
              <td data-label="<?= e(__('front_office.requester')) ?>">
                <?= e((string) $row['requester_name']) ?>
                <?php if (!empty($row['requester_phone'])): ?>
                  <div class="small text-muted" dir="ltr"><?= e((string) $row['requester_phone']) ?></div>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('front_office.category')) ?>"><?= e(__('front_office.category.' . $row['category'])) ?></td>
              <td data-label="<?= e(__('front_office.priority')) ?>">
                <span class="badge text-bg-<?= $row['priority'] === 'urgent' ? 'danger' : ($row['priority'] === 'high' ? 'warning' : 'secondary') ?>">
                  <?= e(__('front_office.priority.' . $row['priority'])) ?>
                </span>
              </td>
              <td data-label="<?= e(__('common.status')) ?>">
                <span class="badge text-bg-<?= e($statusTone[$row['status']] ?? 'secondary') ?>"><?= e(__('front_office.status.' . $row['status'])) ?></span>
                <?php if ((int) ($row['is_overdue'] ?? 0) === 1): ?>
                  <span class="badge text-bg-danger"><?= e(__('front_office.overdue')) ?></span>
                <?php endif; ?>
              </td>
              <td data-label="<?= e(__('front_office.due')) ?>" dir="ltr"><?= e((string) ($row['due_at'] ?? '—')) ?></td>
              <td class="text-end">
                <a class="btn btn-sm btn-outline-secondary" href="/front-office/requests/<?= (int) $row['id'] ?>"><?= e(__('common.view')) ?></a>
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
            <a class="page-link" href="/front-office?<?= e(http_build_query(array_filter([
              'q' => $filters['q'], 'status' => $filters['status'], 'category' => $filters['category'],
              'channel' => $filters['channel'], 'overdue' => $filters['overdue'] ? 1 : '',
            ]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
