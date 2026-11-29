<?php
/**
 * Coverage: every declared weekly load against the cells actually on the grid.
 *
 * A shortfall is a lesson the school promised and never timetabled. A surplus
 * is a lesson nobody declared, which is usually a typo on one side or the
 * other. Neither is auto-corrected here: filling a grid automatically would
 * invent scheduling decisions the school never made.
 *
 * @var bool $hasActiveYear
 * @var array<string,mixed>|null $report
 */
$pageTitle = __('timetable.coverage_title');
$activeNav = 'timetable';
$pageSubtitle = __('timetable.coverage_subtitle');

ob_start(); ?>
<a href="/timetable" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?><span><?= e(__('timetable.title')) ?></span>
</a>
<a href="/timetable/rooms" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('map-pin') ?><span><?= e(__('timetable.rooms_title')) ?></span>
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
    <span class="badge text-bg-light border"><?= e(__('timetable.coverage_declared')) ?>: <?= (int) $report['total_declared'] ?></span>
    <span class="badge text-bg-light border"><?= e(__('timetable.coverage_placed')) ?>: <?= (int) $report['total_placed'] ?></span>
    <span class="badge text-bg-success"><?= e(__('timetable.coverage_complete')) ?>: <?= (int) $report['complete'] ?></span>
    <?php if ($report['gaps'] > 0): ?>
      <span class="badge text-bg-danger"><?= e(__('timetable.coverage_gaps')) ?>: <?= (int) $report['gaps'] ?></span>
    <?php endif; ?>
    <?php if ($report['surplus'] > 0): ?>
      <span class="badge text-bg-warning"><?= e(__('timetable.coverage_surplus')) ?>: <?= (int) $report['surplus'] ?></span>
    <?php endif; ?>
  </div>

  <div class="alert alert-info d-flex gap-2 align-items-start" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('timetable.coverage_note')) ?></div>
  </div>

  <?php if ($report['placed_without_declaration'] !== []): ?>
    <section class="card mb-3" aria-labelledby="coverage-undeclared-title">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('alert-triangle', 'n-icon-lg text-warning') ?>
        <span id="coverage-undeclared-title" class="fw-semibold"><?= e(__('timetable.coverage_undeclared_title')) ?></span>
        <span class="badge text-bg-warning ms-auto"><?= count($report['placed_without_declaration']) ?></span>
      </div>
      <div class="card-body py-2">
        <p class="small text-muted mb-2"><?= e(__('timetable.coverage_undeclared_hint')) ?></p>
        <ul class="list-unstyled mb-0">
          <?php foreach ($report['placed_without_declaration'] as $row): ?>
            <li class="py-1 border-bottom d-flex flex-wrap align-items-center gap-2 small">
              <span class="fw-semibold"><?= e((string) $row['teacher_name']) ?></span>
              <span class="text-muted"><?= e((string) $row['class_name']) ?></span>
              <span><?= e(currentLocale() === 'ar' ? (string) $row['subject_ar'] : (string) $row['subject_en']) ?></span>
              <span class="badge text-bg-light border ms-auto" dir="ltr"><?= (int) $row['lessons'] ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($report['rows'] === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('chart', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('timetable.coverage_empty')) ?></h2>
      <p class="n-empty-description"><?= e(__('timetable.coverage_empty_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('timetable.teacher')) ?></th>
              <th><?= e(__('timetable.class')) ?></th>
              <th><?= e(__('timetable.subject')) ?></th>
              <th><?= e(__('timetable.coverage_declared_short')) ?></th>
              <th><?= e(__('timetable.coverage_placed_short')) ?></th>
              <th><?= e(__('timetable.coverage_state')) ?></th>
              <th class="text-end"><?= e(__('common.actions')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($report['rows'] as $row): ?>
              <tr>
                <td data-label="<?= e(__('timetable.teacher')) ?>" class="small"><?= e((string) $row['teacher_name']) ?></td>
                <td data-label="<?= e(__('timetable.class')) ?>" class="small"><?= e((string) $row['class_name']) ?></td>
                <td data-label="<?= e(__('timetable.subject')) ?>" class="small">
                  <?= e(currentLocale() === 'ar' ? (string) $row['subject_ar'] : (string) $row['subject_en']) ?>
                </td>
                <td data-label="<?= e(__('timetable.coverage_declared_short')) ?>" dir="ltr"><?= (int) $row['expected'] ?></td>
                <td data-label="<?= e(__('timetable.coverage_placed_short')) ?>" dir="ltr"><?= (int) $row['placed'] ?></td>
                <td data-label="<?= e(__('timetable.coverage_state')) ?>">
                  <?php if ($row['state'] === 'gap'): ?>
                    <span class="badge text-bg-danger"><?= e(__('timetable.coverage_state_gap', ['count' => (string) abs((int) $row['difference'])])) ?></span>
                  <?php elseif ($row['state'] === 'surplus'): ?>
                    <span class="badge text-bg-warning"><?= e(__('timetable.coverage_state_surplus', ['count' => (string) (int) $row['difference']])) ?></span>
                  <?php else: ?>
                    <span class="badge text-bg-success"><?= e(__('timetable.coverage_state_complete')) ?></span>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                  <a href="/timetable?class_id=<?= (int) $row['class_id'] ?>" class="btn btn-sm btn-outline-primary"><?= e(__('timetable.open_grid')) ?></a>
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
