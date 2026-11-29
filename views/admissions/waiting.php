<?php
/**
 * Who is waiting, and for how long.
 *
 * The pipeline list answers "what is new". This answers the question a
 * registrar actually has on a Sunday morning: whose file has been sitting
 * untouched since before the holiday. Sorted oldest-first on purpose.
 *
 * @var bool $hasActiveYear
 * @var array{waiting:list<array<string,mixed>>,missing_documents:int,longest:int}|null $report
 * @var bool $canManage
 */
$pageTitle = __('admissions.waiting_title');
$activeNav = 'admissions';
$pageSubtitle = __('admissions.waiting_subtitle');

$badges = [
    'inquiry'     => 'text-bg-secondary',
    'application' => 'text-bg-primary',
    'review'      => 'text-bg-warning',
    'assessment'  => 'text-bg-info text-white',
    'decision'    => 'text-bg-warning',
    'offer'       => 'text-bg-success',
    'waitlisted'  => 'text-bg-dark',
];

ob_start(); ?>
<a href="/admissions" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?><span><?= e(__('admissions.title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if (!$hasActiveYear || $report === null): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('classes.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('classes.no_active_year')) ?></p>
  </div>
<?php else: ?>
  <div class="d-flex flex-wrap gap-2 mb-3">
    <span class="badge text-bg-light border"><?= e(__('admissions.waiting_open')) ?>: <?= count($report['waiting']) ?></span>
    <span class="badge text-bg-warning"><?= e(__('admissions.waiting_longest')) ?>: <?= (int) $report['longest'] ?></span>
    <span class="badge text-bg-danger"><?= e(__('admissions.waiting_missing')) ?>: <?= (int) $report['missing_documents'] ?></span>
  </div>

  <div class="alert alert-info d-flex gap-2 align-items-start" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('admissions.waiting_note')) ?></div>
  </div>

  <?php if ($report['waiting'] === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('check-circle', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('admissions.waiting_empty')) ?></h2>
      <p class="n-empty-description"><?= e(__('admissions.waiting_empty_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th><?= e(__('admissions.app_number')) ?></th>
              <th><?= e(__('admissions.applicant_name')) ?></th>
              <th><?= e(__('admissions.status')) ?></th>
              <th><?= e(__('admissions.waiting_days')) ?></th>
              <th class="text-end"><?= e(__('common.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($report['waiting'] as $row): ?>
              <?php $days = (int) $row['days_waiting']; ?>
              <tr>
                <td dir="ltr" class="font-monospace small fw-bold text-primary">
                  <a href="/admissions/<?= (int) $row['id'] ?>" class="text-decoration-none"><?= e((string) $row['application_number']) ?></a>
                </td>
                <td class="fw-semibold"><?= e((string) $row['applicant_name']) ?></td>
                <td>
                  <span class="badge <?= $badges[(string) $row['status']] ?? 'text-bg-secondary' ?>">
                    <?= e(__('admissions.status_' . (string) $row['status'])) ?>
                  </span>
                </td>
                <td dir="ltr">
                  <span class="fw-bold <?= $days >= 14 ? 'text-danger' : ($days >= 7 ? 'text-warning' : '') ?>"><?= $days ?></span>
                </td>
                <td class="text-end">
                  <a href="/admissions/<?= (int) $row['id'] ?>" class="btn btn-sm btn-outline-secondary"><?= icon('eye') ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
