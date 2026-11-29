<?php
/** @var array $requests @var int $total @var int $page @var int $pages @var array $filters @var array $categories @var bool $canProcess */
$pageTitle = __('executive.requests.title');
$activeNav = 'executive-requests';
$badge = static fn (string $s): string => match ($s) {
    'submitted' => 'info', 'review' => 'warning', 'approved' => 'primary', 'in_progress' => 'primary',
    'completed' => 'success', 'closed' => 'secondary', 'rejected' => 'danger', 'cancelled' => 'secondary', default => 'secondary',
};
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.requests.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?><a class="btn btn-outline-secondary" href="/requests"><?= icon('clipboard-list') ?><?= e(__('front_office.desk_title')) ?></a> <a class="btn btn-primary" href="/executive/requests/create"><?= icon('plus') ?><?= e(__('executive.requests.new')) ?></a><?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<form class="card card-body mb-3" method="get" action="/executive/requests">
  <div class="row g-2 align-items-end">
    <div class="col-md-5"><label class="form-label" for="q"><?= e(__('executive.search')) ?></label><input class="form-control" id="q" name="q" value="<?= e($filters['q']) ?>"></div>
    <div class="col-md-3"><label class="form-label" for="status"><?= e(__('executive.status')) ?></label><select class="form-select" id="status" name="status"><option value=""><?= e(__('executive.all')) ?></option><?php foreach (['submitted','review','approved','rejected','in_progress','completed','closed','cancelled'] as $s): ?><option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(__('executive.request_status.' . $s)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label" for="category"><?= e(__('executive.requests.category')) ?></label><select class="form-select" id="category" name="category"><option value=""><?= e(__('executive.all')) ?></option><?php foreach ($categories as $c): ?><option value="<?= e($c) ?>" <?= $filters['category'] === $c ? 'selected' : '' ?>><?= e(__('executive.request_category.' . $c)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit"><?= icon('search') ?><?= e(__('executive.filter')) ?></button></div>
  </div>
</form>

<?php if ($requests === []): ?>
  <div class="n-empty-state"><div class="n-empty-icon"><?= icon('inbox') ?></div><h2 class="n-empty-title"><?= e(__('executive.requests.empty_title')) ?></h2><p class="n-empty-description"><?= e(__('executive.requests.empty_description')) ?></p><a class="btn btn-primary" href="/executive/requests/create"><?= icon('plus') ?><?= e(__('executive.requests.new')) ?></a></div>
<?php else: ?>
  <div class="n-data-panel"><div class="table-responsive"><table class="table table-hover align-middle n-table-stack mb-0">
    <thead><tr><th><?= e(__('executive.requests.subject')) ?></th><th><?= e(__('executive.requests.requester')) ?></th><th><?= e(__('executive.requests.category')) ?></th><th><?= e(__('executive.status')) ?></th><th><?= e(__('executive.due')) ?></th></tr></thead>
    <tbody><?php foreach ($requests as $r): ?>
      <tr>
        <td data-label="<?= e(__('executive.requests.subject')) ?>"><a href="/executive/requests/<?= (int) $r['id'] ?>"><strong><?= e($r['subject']) ?></strong></a><small class="d-block text-muted" dir="ltr"><?= e($r['reference']) ?></small></td>
        <td data-label="<?= e(__('executive.requests.requester')) ?>"><?= e($r['requester_name'] ?? '—') ?></td>
        <td data-label="<?= e(__('executive.requests.category')) ?>"><?= e(__('executive.request_category.' . $r['category'])) ?></td>
        <td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-<?= e($badge($r['status'])) ?>"><?= e(__('executive.request_status.' . $r['status'])) ?></span></td>
        <td data-label="<?= e(__('executive.due')) ?>" dir="ltr"><?= e($r['due_on'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div></div>
  <?php if ($pages > 1): ?><nav class="mt-3" aria-label="<?= e(__('executive.pagination')) ?>"><ul class="pagination justify-content-center"><?php for ($i = 1; $i <= $pages; $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="/executive/requests?<?= e(http_build_query(array_filter(['q' => $filters['q'], 'status' => $filters['status'], 'category' => $filters['category']]) + ['page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
