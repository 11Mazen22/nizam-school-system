<?php
/**
 * The unified request desk: front-office cases and executive administrative
 * requests in one read-only list, ordered by the promise closest to breaking.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $frontTotal
 * @var int $executiveTotal
 * @var string $q
 * @var bool $includeExecutive
 * @var bool $canManage
 */
$pageTitle = __('front_office.desk_title');
$activeNav = 'front-office';
$pageSubtitle = __('front_office.desk_subtitle');
$overdueCount = count(array_filter($rows, static fn (array $row): bool => $row['overdue'] === true));
ob_start(); ?>
<?php if ($canManage): ?>
  <a href="/front-office/requests/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('front_office.new_request')) ?></span>
  </a>
<?php endif; ?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $frontTotal ?></div>
      <div class="text-muted small"><?= e(__('front_office.source.front_office')) ?></div>
    </div></div>
  </div>
  <?php if ($includeExecutive): ?>
    <div class="col-6 col-lg-3">
      <div class="card stat-card stat-teal h-100"><div class="card-body">
        <div class="stat-value"><?= (int) $executiveTotal ?></div>
        <div class="text-muted small"><?= e(__('front_office.source.executive')) ?></div>
      </div></div>
    </div>
  <?php endif; ?>
  <div class="col-6 col-lg-3">
    <div class="card stat-card <?= $overdueCount > 0 ? 'stat-amber' : '' ?> h-100"><div class="card-body">
      <div class="stat-value"><?= $overdueCount ?></div>
      <div class="text-muted small"><?= e(__('front_office.overdue')) ?></div>
    </div></div>
  </div>
</div>

<form method="get" action="/requests" class="card card-body mb-4">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-9">
      <label class="form-label" for="desk-q"><?= e(__('common.search')) ?></label>
      <input class="form-control" id="desk-q" name="q" value="<?= e($q) ?>" placeholder="<?= e(__('front_office.desk_search_hint')) ?>">
    </div>
    <div class="col-12 col-md-3 d-grid">
      <button type="submit" class="btn btn-outline-primary"><?= icon('search') ?><?= e(__('common.search')) ?></button>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('inbox', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('front_office.desk_empty')) ?></h2>
    <p class="n-empty-description"><?= e(__('front_office.desk_empty_hint')) ?></p>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('front_office.source')) ?></th>
          <th><?= e(__('front_office.reference')) ?></th>
          <th><?= e(__('front_office.subject')) ?></th>
          <th><?= e(__('front_office.requester')) ?></th>
          <th><?= e(__('front_office.assignee')) ?></th>
          <th><?= e(__('front_office.due')) ?></th>
          <th><?= e(__('common.status')) ?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td>
              <span class="badge text-bg-<?= $row['source'] === 'executive' ? 'dark' : 'info' ?>">
                <?= e(__('front_office.source.' . $row['source'])) ?>
              </span>
            </td>
            <td dir="ltr" class="font-monospace small"><?= e((string) $row['reference']) ?></td>
            <td>
              <a href="<?= e((string) $row['link']) ?>" class="fw-semibold text-decoration-none"><?= e((string) $row['subject']) ?></a>
              <div class="d-flex flex-wrap gap-1 mt-1">
                <?php if ($row['overdue']): ?>
                  <span class="badge text-bg-danger"><?= e(__('front_office.overdue')) ?></span>
                <?php endif; ?>
                <?php if ($row['escalated_to'] !== null): ?>
                  <span class="badge text-bg-warning"><?= e(__('front_office.escalated')) ?></span>
                <?php endif; ?>
                <span class="badge text-bg-light border"><?= e(__('front_office.priority.' . $row['priority'])) ?></span>
              </div>
            </td>
            <td><?= e((string) $row['requester']) ?></td>
            <td><?= e($row['owner'] !== '' ? (string) $row['owner'] : (string) __('front_office.unassigned')) ?></td>
            <td dir="ltr" class="small"><?= e((string) ($row['due'] ?? '—')) ?></td>
            <td><span class="badge text-bg-light text-dark border"><?= e((string) __('front_office.desk_status.' . $row['status'])) ?></span></td>
            <td class="text-end">
              <a href="<?= e((string) $row['link']) ?>" class="btn btn-sm btn-outline-secondary"><?= e(__('common.view')) ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
