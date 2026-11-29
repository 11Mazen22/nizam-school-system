<?php
/** @var array $decisions @var int $total @var int $page @var int $pages @var array $filters @var array $departments @var bool $canApprove */
$pageTitle = __('executive.decisions.title');
$activeNav = 'executive-decisions';
$badge = static fn (string $s): string => match ($s) {
    'review' => 'warning', 'approved' => 'info', 'issued' => 'primary', 'in_progress' => 'primary',
    'implemented' => 'success', 'verified' => 'success', 'closed' => 'secondary', 'rejected' => 'danger', 'cancelled' => 'secondary', default => 'secondary',
};
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.decisions.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?><?php if ($canApprove): ?><a class="btn btn-primary" href="/executive/decisions/create"><?= icon('plus') ?><?= e(__('executive.decisions.new')) ?></a><?php endif; ?><?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<form class="card card-body mb-3" method="get" action="/executive/decisions">
  <div class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label" for="q"><?= e(__('executive.search')) ?></label><input class="form-control" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(__('executive.decisions.search_placeholder')) ?>"></div>
    <div class="col-md-3"><label class="form-label" for="status"><?= e(__('executive.status')) ?></label><select class="form-select" id="status" name="status"><option value=""><?= e(__('executive.all')) ?></option><?php foreach (['draft','review','approved','issued','in_progress','implemented','verified','closed','rejected','cancelled'] as $s): ?><option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(__('executive.decision_status.' . $s)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label" for="department"><?= e(__('executive.department')) ?></label><select class="form-select" id="department" name="department"><option value=""><?= e(__('executive.all')) ?></option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $filters['department'] === (int) $d['id'] ? 'selected' : '' ?>><?= e(currentLocale() === 'ar' ? $d['name_ar'] : $d['name_en']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit"><?= icon('search') ?><?= e(__('executive.filter')) ?></button></div>
  </div>
</form>

<?php if ($decisions === []): ?>
  <div class="n-empty-state"><div class="n-empty-icon"><?= icon('shield-check') ?></div><h2 class="n-empty-title"><?= e(__('executive.decisions.empty_title')) ?></h2><p class="n-empty-description"><?= e(__('executive.decisions.empty_description')) ?></p><?php if ($canApprove): ?><a class="btn btn-primary" href="/executive/decisions/create"><?= icon('plus') ?><?= e(__('executive.decisions.new')) ?></a><?php endif; ?></div>
<?php else: ?>
  <div class="n-data-panel"><div class="table-responsive"><table class="table table-hover align-middle n-table-stack mb-0">
    <thead><tr><th><?= e(__('executive.decisions.subject')) ?></th><th><?= e(__('executive.department')) ?></th><th><?= e(__('executive.owner')) ?></th><th><?= e(__('executive.status')) ?></th><th><?= e(__('executive.due')) ?></th></tr></thead>
    <tbody><?php foreach ($decisions as $d): ?>
      <tr>
        <td data-label="<?= e(__('executive.decisions.subject')) ?>"><a href="/executive/decisions/<?= (int) $d['id'] ?>"><strong><?= e($d['subject']) ?></strong></a><small class="d-block text-muted" dir="ltr"><?= e($d['reference']) ?><?= $d['issued_on'] !== null ? ' · ' . e($d['issued_on']) : '' ?></small></td>
        <td data-label="<?= e(__('executive.department')) ?>"><?= e($d['department_name_en'] !== null ? (currentLocale() === 'ar' ? $d['department_name_ar'] : $d['department_name_en']) : __('executive.none')) ?></td>
        <td data-label="<?= e(__('executive.owner')) ?>"><?= e($d['owner_name'] ?? __('executive.unassigned')) ?></td>
        <td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-<?= e($badge($d['status'])) ?>"><?= e(__('executive.decision_status.' . $d['status'])) ?></span></td>
        <td data-label="<?= e(__('executive.due')) ?>" dir="ltr"><?= e($d['due_on'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div></div>
  <?php if ($pages > 1): ?><nav class="mt-3" aria-label="<?= e(__('executive.pagination')) ?>"><ul class="pagination justify-content-center"><?php for ($i = 1; $i <= $pages; $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="/executive/decisions?<?= e(http_build_query(array_filter(['q' => $filters['q'], 'status' => $filters['status'], 'department' => $filters['department']]) + ['page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
