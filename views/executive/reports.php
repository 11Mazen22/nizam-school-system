<?php
/** @var string $from @var string $to @var ?int $departmentId @var array $departments @var array $metrics @var array $workload */
$pageTitle = __('executive.reports.title');
$activeNav = 'executive-reports';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.reports.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?>
<?php
// The printable report is a Document Engine document built from the same
// repository metrics shown on this page, never a print of the app screen.
$docKey = 'executive-report';
$docParams = array_filter([
    'from' => $from,
    'to' => $to,
    'department' => $departmentId === null ? '' : (string) $departmentId,
], static fn (string $value): bool => $value !== '');
$docCompact = true;
require dirname(__DIR__) . '/partials/export-menu.php';
?>
<a class="btn btn-outline-secondary" href="/executive/reports/export?<?= e(http_build_query(array_filter(['from' => $from, 'to' => $to, 'department' => $departmentId]))) ?>"><?= icon('download') ?><?= e(__('executive.reports.export')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php'; ?>

<form class="card card-body mb-3" method="get" action="/executive/reports">
  <div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label" for="from"><?= e(__('executive.reports.from')) ?></label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="col-md-3"><label class="form-label" for="to"><?= e(__('executive.reports.to')) ?></label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <div class="col-md-4"><label class="form-label" for="department"><?= e(__('executive.department')) ?></label><select class="form-select" id="department" name="department"><option value=""><?= e(__('executive.all')) ?></option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $departmentId === (int) $d['id'] ? 'selected' : '' ?>><?= e(currentLocale() === 'ar' ? $d['name_ar'] : $d['name_en']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit"><?= e(__('executive.apply')) ?></button></div>
  </div>
</form>

<div class="row row-cols-2 row-cols-md-4 g-3 mb-4">
  <?php
  $cards = [
      ['tasks_created', 'clipboard-list', 'stat-indigo'],
      ['tasks_completed', 'check-circle', 'stat-teal'],
      ['tasks_overdue', 'alert-triangle', 'stat-amber'],
      ['completion_rate', 'chart', 'stat-blue'],
  ];
  foreach ($cards as [$key, $icon, $accent]):
    $value = $metrics[$key];
  ?>
    <div class="col"><div class="card stat-card h-100 <?= e($accent) ?>"><div class="card-body"><div><div class="stat-value"><?= $value === null ? '—' : e((string) $value) ?><?= $key === 'completion_rate' && $value !== null ? '%' : '' ?></div><div class="stat-label"><?= e(__('executive.reports.metric.' . $key)) ?></div></div><div class="stat-icon"><?= icon($icon) ?></div></div></div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-6">
    <section class="card h-100" aria-labelledby="report-metrics-title">
      <div class="card-header"><?= icon('chart') ?><span id="report-metrics-title"><?= e(__('executive.reports.metrics')) ?></span></div>
      <div class="table-responsive"><table class="table table-striped mb-0">
        <thead><tr><th><?= e(__('executive.reports.metric_label')) ?></th><th class="text-end"><?= e(__('executive.reports.value')) ?></th></tr></thead>
        <tbody>
          <?php foreach ($metrics as $key => $value): ?>
            <tr><td><?= e(__('executive.reports.metric.' . $key)) ?></td><td class="text-end" dir="ltr"><?= $value === null ? '—' : e((string) $value) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
      <div class="card-footer small text-muted"><?= e(__('executive.reports.missing_note')) ?></div>
    </section>
  </div>
  <div class="col-xl-6">
    <section class="card h-100" aria-labelledby="report-workload-title">
      <div class="card-header"><?= icon('layers') ?><span id="report-workload-title"><?= e(__('executive.reports.workload')) ?></span></div>
      <?php if ($workload === []): ?><div class="card-body text-muted"><?= e(__('executive.reports.no_workload')) ?></div><?php else: ?>
        <div class="table-responsive"><table class="table table-hover mb-0">
          <thead><tr><th><?= e(__('executive.department')) ?></th><th class="text-end"><?= e(__('executive.reports.total')) ?></th><th class="text-end"><?= e(__('executive.reports.completed')) ?></th><th class="text-end"><?= e(__('executive.reports.overdue')) ?></th></tr></thead>
          <tbody><?php foreach ($workload as $row): ?>
            <tr><td><?= e(currentLocale() === 'ar' ? $row['department_ar'] : $row['department_en']) ?></td><td class="text-end" dir="ltr"><?= (int) $row['total'] ?></td><td class="text-end" dir="ltr"><?= (int) $row['completed'] ?></td><td class="text-end" dir="ltr"><?= (int) $row['overdue'] ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
