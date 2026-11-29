<?php
/**
 * The announcement board: what the school has said, to whom, and who has
 * confirmed reading it.
 *
 * @var list<array<string,mixed>> $rows
 * @var int $total @var int $page @var int $pages
 * @var array{q:string,status:string,audience:string} $filters
 * @var array{draft:int,published:int,withdrawn:int,scheduled:int,acks:int,due:int} $summary
 * @var list<string> $audiences @var list<string> $statuses
 * @var bool $canManage @var bool $canTemplates
 */
$pageTitle = __('announcements.title');
$activeNav = 'announcements';
$pageSubtitle = __('announcements.subtitle');

ob_start(); ?>
<?php if ($canTemplates): ?>
  <a href="/announcements/templates" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
    <?= icon('copy') ?><span><?= e(__('announcements.templates')) ?></span>
  </a>
<?php endif; ?>
<?php if ($canManage): ?>
  <a href="/announcements/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('announcements.new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$statusTone = ['draft' => 'secondary', 'scheduled' => 'info', 'published' => 'success', 'withdrawn' => 'dark'];
$priorityTone = ['normal' => 'secondary', 'important' => 'warning', 'urgent' => 'danger'];
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('bell') ?></span>
      <div><div class="stat-value"><?= (int) $summary['published'] ?></div><div class="text-muted small"><?= e(__('announcements.kpi_published')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('edit') ?></span>
      <div><div class="stat-value"><?= (int) $summary['draft'] ?></div><div class="text-muted small"><?= e(__('announcements.kpi_drafts')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('check-circle') ?></span>
      <div><div class="stat-value"><?= (int) $summary['acks'] ?></div><div class="text-muted small"><?= e(__('announcements.kpi_acks')) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-indigo h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon"><?= icon('clock') ?></span>
      <div><div class="stat-value"><?= (int) $summary['due'] ?></div><div class="text-muted small"><?= e(__('announcements.kpi_due')) ?></div></div>
    </div></div>
  </div>
</div>

<form method="get" action="/announcements" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-5">
      <label class="form-label" for="f-q"><?= e(__('announcements.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(__('announcements.search_placeholder')) ?>">
    </div>
    <?php if ($canManage): ?>
      <div class="col-6 col-md-2">
        <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
        <select class="form-select" id="f-status" name="status">
          <option value=""><?= e(__('common.all')) ?></option>
          <?php foreach ($statuses as $status): ?>
            <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('announcements.status.' . $status)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div class="col-6 col-md-2">
      <label class="form-label" for="f-audience"><?= e(__('announcements.audience')) ?></label>
      <select class="form-select" id="f-audience" name="audience">
        <option value=""><?= e(__('common.all')) ?></option>
        <?php foreach ($audiences as $audience): ?>
          <option value="<?= e($audience) ?>" <?= $filters['audience'] === $audience ? 'selected' : '' ?>><?= e(__('announcements.audience.' . $audience)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary"><?= e(__('common.apply')) ?></button>
      <a href="/announcements" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('bell', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('announcements.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('announcements.empty_body')) ?></p>
    <?php if ($canManage): ?>
      <a href="/announcements/create" class="btn btn-primary"><?= e(__('announcements.new')) ?></a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="row g-3">
    <?php foreach ($rows as $row): ?>
      <?php $isAr = currentLocale() === 'ar'; ?>
      <div class="col-12 col-lg-6">
        <article class="card card-body h-100">
          <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
            <div>
              <a class="h6 d-block text-decoration-none mb-1" href="/announcements/<?= (int) $row['id'] ?>">
                <?= e((string) ($isAr ? $row['title_ar'] : $row['title_en'])) ?>
              </a>
              <div class="small text-muted" dir="ltr"><?= e((string) $row['reference']) ?></div>
            </div>
            <div class="d-flex flex-column align-items-end gap-1">
              <span class="badge text-bg-<?= e($statusTone[$row['status']] ?? 'secondary') ?>"><?= e(__('announcements.status.' . $row['status'])) ?></span>
              <?php if ($row['priority'] !== 'normal'): ?>
                <span class="badge text-bg-<?= e($priorityTone[$row['priority']] ?? 'secondary') ?>"><?= e(__('announcements.priority.' . $row['priority'])) ?></span>
              <?php endif; ?>
            </div>
          </div>

          <p class="small text-muted flex-grow-1 mb-3">
            <?= e(mb_strimwidth((string) ($isAr ? $row['body_ar'] : $row['body_en']), 0, 220, '…')) ?>
          </p>

          <div class="d-flex justify-content-between align-items-center small text-muted">
            <span><?= e(__('announcements.audience.' . $row['audience'])) ?></span>
            <span class="d-inline-flex align-items-center gap-2">
              <?php if ((string) $row['status'] === 'published'): ?>
                <?php if ((int) $row['viewer_ack'] > 0): ?>
                  <span class="badge text-bg-success"><?= e(__('announcements.acknowledged')) ?></span>
                <?php else: ?>
                  <span class="badge text-bg-light"><?= e(__('announcements.not_acknowledged')) ?></span>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ($canManage): ?>
                <span><?= e(__('announcements.ack_count', ['count' => (int) $row['ack_count']])) ?></span>
              <?php endif; ?>
            </span>
          </div>
        </article>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="mt-3" aria-label="<?= e(__('common.pagination')) ?>">
      <ul class="pagination justify-content-center">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
          <li class="page-item <?= $i === $page ? 'active' : '' ?>">
            <a class="page-link" href="/announcements?<?= e(http_build_query(array_filter([
              'q' => $filters['q'], 'status' => $filters['status'], 'audience' => $filters['audience'],
            ]) + ['page' => $i])) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
