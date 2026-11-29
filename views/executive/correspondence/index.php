<?php
/** @var array $records @var int $total @var int $page @var int $pages @var array $filters @var array $departments @var bool $canManage */
use App\Middleware\CsrfMiddleware;
$pageTitle = __('executive.correspondence.title');
$activeNav = 'executive-correspondence';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.correspondence.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<form class="card card-body mb-3" method="get" action="/executive/correspondence">
  <div class="row g-2 align-items-end">
    <div class="col-md-5"><label class="form-label" for="q"><?= e(__('executive.search')) ?></label><input class="form-control" id="q" name="q" value="<?= e($filters['q']) ?>"></div>
    <div class="col-md-3"><label class="form-label" for="direction"><?= e(__('executive.correspondence.direction')) ?></label><select class="form-select" id="direction" name="direction"><option value=""><?= e(__('executive.all')) ?></option><?php foreach (['incoming','outgoing','internal'] as $d): ?><option value="<?= e($d) ?>" <?= $filters['direction'] === $d ? 'selected' : '' ?>><?= e(__('executive.direction.' . $d)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label" for="status"><?= e(__('executive.status')) ?></label><select class="form-select" id="status" name="status"><option value=""><?= e(__('executive.all')) ?></option><?php foreach (['registered','in_progress','answered','archived'] as $s): ?><option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(__('executive.correspondence_status.' . $s)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit"><?= icon('search') ?><?= e(__('executive.filter')) ?></button></div>
  </div>
</form>

<?php if ($records === []): ?>
  <div class="n-empty-state mb-3"><div class="n-empty-icon"><?= icon('mail') ?></div><h2 class="n-empty-title"><?= e(__('executive.correspondence.empty_title')) ?></h2><p class="n-empty-description"><?= e(__('executive.correspondence.empty_description')) ?></p></div>
<?php else: ?>
  <div class="n-data-panel mb-3"><div class="table-responsive"><table class="table table-hover align-middle n-table-stack mb-0">
    <thead><tr><th><?= e(__('executive.correspondence.subject')) ?></th><th><?= e(__('executive.correspondence.direction')) ?></th><th><?= e(__('executive.correspondence.correspondent')) ?></th><th><?= e(__('executive.correspondence.date')) ?></th><th><?= e(__('executive.status')) ?></th></tr></thead>
    <tbody><?php foreach ($records as $record): ?>
      <tr>
        <td data-label="<?= e(__('executive.correspondence.subject')) ?>"><a href="/executive/correspondence/<?= (int) $record['id'] ?>"><strong><?= e($record['subject']) ?></strong></a><small class="d-block text-muted" dir="ltr"><?= e($record['reference']) ?></small></td>
        <td data-label="<?= e(__('executive.correspondence.direction')) ?>"><?= e(__('executive.direction.' . $record['direction'])) ?></td>
        <td data-label="<?= e(__('executive.correspondence.correspondent')) ?>"><?= e($record['direction'] === 'incoming' ? ($record['sender'] ?? '—') : ($record['recipient'] ?? '—')) ?></td>
        <td data-label="<?= e(__('executive.correspondence.date')) ?>" dir="ltr"><?= e($record['doc_date']) ?></td>
        <td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-<?= e($record['status'] === 'archived' ? 'secondary' : ($record['status'] === 'answered' ? 'success' : 'primary')) ?>"><?= e(__('executive.correspondence_status.' . $record['status'])) ?></span></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div></div>
  <?php if ($pages > 1): ?><nav aria-label="<?= e(__('executive.pagination')) ?>"><ul class="pagination justify-content-center"><?php for ($i = 1; $i <= $pages; $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="/executive/correspondence?<?= e(http_build_query(array_filter(['q' => $filters['q'], 'direction' => $filters['direction'], 'status' => $filters['status']]) + ['page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
<?php endif; ?>

<?php if ($canManage): ?>
  <section class="card" id="register">
    <div class="card-header"><?= icon('plus') ?><?= e(__('executive.correspondence.register')) ?></div>
    <div class="card-body">
      <form method="post" action="/executive/correspondence" class="row g-3">
        <?= CsrfMiddleware::field() ?>
        <div class="col-md-8"><label class="form-label" for="subject"><?= e(__('executive.correspondence.subject')) ?></label><input class="form-control" id="subject" name="subject" maxlength="200" required></div>
        <div class="col-md-4"><label class="form-label" for="direction"><?= e(__('executive.correspondence.direction')) ?></label><select class="form-select" id="direction" name="direction"><?php foreach (['incoming','outgoing','internal'] as $d): ?><option value="<?= e($d) ?>"><?= e(__('executive.direction.' . $d)) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label" for="sender"><?= e(__('executive.correspondence.sender')) ?></label><input class="form-control" id="sender" name="sender" maxlength="150"></div>
        <div class="col-md-4"><label class="form-label" for="recipient"><?= e(__('executive.correspondence.recipient')) ?></label><input class="form-control" id="recipient" name="recipient" maxlength="150"></div>
        <div class="col-md-4"><label class="form-label" for="doc_date"><?= e(__('executive.correspondence.date')) ?></label><input class="form-control" type="date" id="doc_date" name="doc_date" value="<?= e(date('Y-m-d')) ?>" required></div>
        <div class="col-md-4"><label class="form-label" for="department_id"><?= e(__('executive.department')) ?></label><select class="form-select" id="department_id" name="department_id"><option value=""><?= e(__('executive.none')) ?></option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e(currentLocale() === 'ar' ? $d['name_ar'] : $d['name_en']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label" for="confidentiality"><?= e(__('executive.correspondence.confidentiality')) ?></label><select class="form-select" id="confidentiality" name="confidentiality"><option value="normal"><?= e(__('executive.confidentiality.normal')) ?></option><option value="restricted"><?= e(__('executive.confidentiality.restricted')) ?></option></select></div>
        <div class="col-md-4"><label class="form-label" for="body"><?= e(__('executive.notes')) ?></label><textarea class="form-control" id="body" name="body" rows="2"></textarea></div>
        <div class="col-12"><button class="btn btn-primary" type="submit"><?= icon('check') ?><?= e(__('executive.correspondence.register_action')) ?></button></div>
      </form>
    </div>
  </section>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
