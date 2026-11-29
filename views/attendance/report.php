<?php
/**
 * @var array      $classes
 * @var int        $classId
 * @var array|null $classRow
 * @var string     $from
 * @var string     $to
 * @var array      $summary   per-student counts for chosen class+range
 * @var array      $chronic   school-wide chronic absentees
 */
$pageTitle = __('attendance.report_title');
$activeNav = 'attendance';
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('attendance.report_subtitle')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<?php
$docKey = 'attendance';
$docParams = ['class_id' => (string) ((int) $classId), 'from' => (string) $from, 'to' => (string) $to];
require dirname(__DIR__) . '/partials/export-menu.php';
?>
      <a href="/attendance" class="btn btn-primary"><?= icon('check-circle') ?> <?= e(__('attendance.mark_title')) ?></a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>



<!-- Filter -->
<form method="get" action="/attendance/report" class="n-filter-panel no-print">
  <div class="n-filter-row">
    <div class="flex-grow-1" style="min-width:200px;">
      <label class="form-label fw-semibold"><?= e(__('attendance.class')) ?></label>
      <select name="class_id" class="form-select" data-auto-submit>
        <option value="0"><?= e(__('attendance.all_classes')) ?></option>
        <?php foreach ($classes as $cls): ?>
          <option value="<?= (int)$cls['id'] ?>" <?= (int)$cls['id'] === $classId ? 'selected' : '' ?>>
            <?= e(currentLocale() === 'ar' ? $cls['grade_name_ar'] : $cls['grade_name_en']) ?> — <?= e($cls['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label fw-semibold" for="attendance-from"><?= e(__('attendance.from')) ?></label>
      <input type="date" id="attendance-from" name="from" class="form-control" value="<?= e($from) ?>">
    </div>
    <div>
      <label class="form-label fw-semibold" for="attendance-to"><?= e(__('attendance.to')) ?></label>
      <input type="date" id="attendance-to" name="to" class="form-control" value="<?= e($to) ?>">
    </div>
    <button type="submit" class="btn btn-primary"><?= icon('filter') ?> <?= e(__('reports.apply_filters')) ?></button>
  </div>
</form>

<?php if ($classId > 0 && ($summaryTotal ?? count($summary)) > 0): ?>
<form method="get" action="/attendance/report" class="n-filter-panel n-list-search no-print" data-live-filter data-live-target="#attendance-summary-results">
  <div class="n-filter-row">
    <div class="n-filter-field n-search-field flex-grow-1">
      <?= icon('search') ?>
      <label class="visually-hidden" for="attendance-report-search"><?= e(__('common.search')) ?></label>
      <input id="attendance-report-search" type="search" class="form-control" name="q"
             value="<?= e($q ?? '') ?>"
             placeholder="<?= e(__('common.search')) ?>"
             autocomplete="off">
    </div>
    <input type="hidden" name="class_id" value="<?= (int) $classId ?>">
    <input type="hidden" name="from" value="<?= e($from) ?>">
    <input type="hidden" name="to" value="<?= e($to) ?>">
    <button type="submit" class="btn btn-primary"><?= icon('search') ?><?= e(__('common.search')) ?></button>
    <?php if (($q ?? '') !== ''): ?><a href="/attendance/report?class_id=<?= (int) $classId ?>&from=<?= e(urlencode($from)) ?>&to=<?= e(urlencode($to)) ?>" class="btn btn-outline-secondary"><?= icon('close') ?><?= e(__('common.clear_filters')) ?></a><?php endif; ?>
  </div>
</form>
<div id="attendance-summary-results" data-live-results>
<div class="card mb-4">
  <div class="card-header bg-white py-3 fw-semibold">
    <?= e($classRow ? (currentLocale() === 'ar' ? $classRow['grade_name_ar'] : $classRow['grade_name_en']) . ' — ' . $classRow['name'] : '') ?>
    <span class="text-muted ms-2"><?= e($from) ?> → <?= e($to) ?></span>
  </div>
  <div class="table-responsive">
    <table id="attendance-summary-table" class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th><?= e(__('students.full_name')) ?></th>
          <th><?= e(__('students.code')) ?></th>
          <th class="text-success"><?= e(__('attendance.status_present')) ?></th>
          <th class="text-danger"><?= e(__('attendance.status_absent')) ?></th>
          <th class="text-warning"><?= e(__('attendance.status_late')) ?></th>
          <th class="text-info"><?= e(__('attendance.status_excused')) ?></th>
          <th><?= e(__('attendance.rate')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($summary)): ?>
          <tr>
            <td colspan="7" class="p-0">
              <div class="n-empty py-4">
                <div class="n-empty-icon"><?= icon('search') ?></div>
                <p class="mb-0"><?= e(__('common.no_results')) ?></p>
              </div>
            </td>
          </tr>
        <?php endif; ?>
        <?php foreach ($summary as $row): ?>
          <?php
            $total = (int)$row['total_records'];
            $rate  = $total > 0 ? round((int)$row['present_count'] / $total * 100) : 0;
            $rateClass = $rate >= 90 ? 'text-success' : ($rate >= 75 ? 'text-warning' : 'text-danger');
          ?>
          <tr>
            <td class="fw-semibold"><?= e($row['full_name']) ?></td>
            <td class="mono small"><?= e($row['student_code']) ?></td>
            <td class="text-success fw-bold"><?= (int)$row['present_count'] ?></td>
            <td class="text-danger fw-bold"><?= (int)$row['absent_count'] ?></td>
            <td class="text-warning fw-bold"><?= (int)$row['late_count'] ?></td>
            <td class="text-info fw-bold"><?= (int)$row['excused_count'] ?></td>
            <td>
              <div class="d-flex align-items-center gap-2">
                <div class="progress flex-grow-1" style="height:6px;">
                  <div class="progress-bar bg-<?= $rate >= 90 ? 'success' : ($rate >= 75 ? 'warning' : 'danger') ?>"
                       style="width:<?= $rate ?>%"></div>
                </div>
                <span class="<?= $rateClass ?> fw-bold small"><?= $rate ?>%</span>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
</div>
<?php endif; ?>

<?php if (!empty($alerts)): ?>
<div class="card n-review-panel">
  <div class="card-header bg-white d-flex align-items-center gap-2 py-3">
    <?= icon('alert-triangle', 'text-danger') ?>
    <span class="fw-semibold"><?= e(__('attendance.chronic_title')) ?></span>
    <span class="badge bg-danger ms-auto"><?= count($alerts) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th><?= e(__('students.full_name')) ?></th>
          <th><?= e(__('attendance.class')) ?></th>
          <th><?= e(__('attendance.consecutive_absence')) ?></th>
          <th><?= e(__('attendance.separate_absence')) ?></th>
          <th><?= e(__('attendance.rate')) ?></th>
          <th><?= e(__('verification.status')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($alerts as $alert): ?>
          <tr>
            <td><a href="/students/<?= (int)$alert['student_id'] ?>" class="fw-semibold text-decoration-none"><?= e($alert['full_name']) ?></a></td>
            <td><?= e($alert['class_name']) ?></td>
            <td><span class="badge bg-<?= ($alert['level'] === 'critical' ? 'danger' : 'warning') ?>"><?= (int)$alert['consecutive'] ?></span></td>
            <td><span class="badge bg-light text-dark border"><?= (int)$alert['absent'] ?></span></td>
            <td dir="ltr"><?= $alert['percent'] === null ? '—' : (float)$alert['percent'] . '%' ?></td>
            <td>
              <span class="badge bg-<?= $alert['level'] === 'critical' ? 'danger' : 'warning' ?>">
                <?= e(__('attendance.level_' . $alert['level'])) ?>
              </span>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php if (!empty($chronic)): ?>
<div class="card n-review-panel">
  <div class="card-header bg-white d-flex align-items-center gap-2 py-3">
    <?= icon('alert-triangle', 'text-danger') ?>
    <span class="fw-semibold text-danger"><?= e(__('attendance.chronic_title')) ?></span>
    <span class="badge bg-danger ms-auto"><?= count($chronic) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th><?= e(__('students.full_name')) ?></th>
          <th><?= e(__('students.code')) ?></th>
          <th><?= e(__('attendance.class')) ?></th>
          <th><?= e(__('attendance.absent_days')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($chronic as $row): ?>
          <tr>
            <td><a href="/students/<?= (int)$row['student_id'] ?>" class="fw-semibold text-decoration-none"><?= e($row['full_name']) ?></a></td>
            <td class="mono small"><?= e($row['student_code']) ?></td>
            <td><?= e(currentLocale() === 'ar' ? $row['grade_name_ar'] : $row['grade_name_en']) ?> — <?= e($row['class_name']) ?></td>
            <td><span class="badge bg-danger fs-6"><?= (int)$row['absent_count'] ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php elseif ($classId > 0 && empty($summary)): ?>
<div class="alert alert-light border d-flex align-items-center gap-2 mb-4">
  <?= icon('info', 'n-icon-lg flex-shrink-0 text-muted') ?>
  <span><?= e(__('reports.no_data')) ?></span>
</div>
<?php endif; ?>

<?php if ($classId === 0 && empty($chronic)): ?>
  <div class="n-empty-powerful">
    <div class="n-empty-powerful-content">
      <div class="n-empty-powerful-icon">
        <?= icon('chart', 'n-icon-massive') ?>
      </div>
      <h2 class="n-empty-powerful-title"><?= e(__('attendance.report_empty_title')) ?></h2>
      <p class="n-empty-powerful-description"><?= e(__('attendance.report_empty_description')) ?></p>
    </div>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
