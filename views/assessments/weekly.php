<?php
/**
 * Recorded weekly assessments for the active academic year.
 *
 * @var list<array<string,mixed>> $records
 * @var bool $hasActiveYear
 * @var list<array<string,mixed>> $classes
 * @var list<array<string,mixed>> $subjects
 * @var int $activeClass
 * @var int $activeSubject
 */
$pageTitle = __('assessments.record_title');
$activeNav = 'assessments';
$pageSubtitle = __('assessments.record_subtitle');
$canManage = hasPermission('exams.manage');

$complete = 0;
foreach ($records as $record) {
    $expected = (int) $record['student_count'];
    if ($expected > 0 && (int) $record['entered_count'] >= $expected) {
        $complete++;
    }
}

ob_start(); ?>
<?php if ($canManage): ?>
  <a href="/assessments/weekly/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?>
    <span><?= e(__('assessments.record_new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php
$assessmentTab = 'records';
require __DIR__ . '/_tabs.php';
?>

<?php if (!$hasActiveYear): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('classes.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('classes.no_active_year')) ?></p>
  </div>
<?php else: ?>
  <div class="d-flex flex-wrap gap-2 mb-3">
    <span class="badge text-bg-light border"><?= e(__('assessments.record_count')) ?>: <?= count($records) ?></span>
    <span class="badge text-bg-success"><?= e(__('assessments.record_complete')) ?>: <?= $complete ?></span>
    <span class="badge text-bg-warning"><?= e(__('assessments.record_incomplete')) ?>: <?= max(0, count($records) - $complete) ?></span>
  </div>

  <form method="get" action="/assessments/weekly" class="n-filter-panel no-print">
    <div class="n-filter-row">
      <div class="n-filter-field">
        <label class="visually-hidden" for="assessmentClass"><?= e(__('assessments.class')) ?></label>
        <select id="assessmentClass" name="class_id" class="form-select">
          <option value=""><?= e(__('assessments.filter_all_classes')) ?></option>
          <?php foreach ($classes as $class): ?>
            <option value="<?= (int) $class['id'] ?>" <?= $activeClass === (int) $class['id'] ? 'selected' : '' ?>>
              <?= e((string) $class['name']) ?> — <?= e(currentLocale() === 'ar' ? (string) $class['grade_name_ar'] : (string) $class['grade_name_en']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-field">
        <label class="visually-hidden" for="assessmentSubject"><?= e(__('assessments.subject')) ?></label>
        <select id="assessmentSubject" name="subject_id" class="form-select">
          <option value=""><?= e(__('assessments.filter_all_subjects')) ?></option>
          <?php foreach ($subjects as $subject): ?>
            <option value="<?= (int) $subject['id'] ?>" <?= $activeSubject === (int) $subject['id'] ? 'selected' : '' ?>>
              <?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-primary"><?= icon('filter') ?><?= e(__('common.filter')) ?></button>
    </div>
  </form>

  <?php if ($records === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('clipboard-check', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('assessments.record_empty_title')) ?></h2>
      <p class="n-empty-description"><?= e(__('assessments.record_empty_text')) ?></p>
      <?php if ($canManage && $classes !== []): ?>
        <a href="/assessments/weekly/create" class="btn btn-primary mt-2"><?= icon('plus') ?><?= e(__('assessments.record_new')) ?></a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('assessments.date')) ?></th>
              <th><?= e(__('assessments.class')) ?></th>
              <th><?= e(__('assessments.subject')) ?></th>
              <th><?= e(__('assessments.type')) ?></th>
              <th><?= e(__('assessments.max_score')) ?></th>
              <th><?= e(__('assessments.entered')) ?></th>
              <th><?= e(__('assessments.average')) ?></th>
              <th class="text-end"><?= e(__('common.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($records as $record): ?>
              <?php
              $expected = (int) $record['student_count'];
              $entered = (int) $record['entered_count'];
              $rowComplete = $expected > 0 && $entered >= $expected;
              ?>
              <tr>
                <td dir="ltr" class="text-nowrap" data-label="<?= e(__('assessments.date')) ?>">
                  <?= e((string) $record['assessment_date']) ?>
                  <?php if ($record['week_number'] !== null): ?>
                    <div class="small text-muted"><?= e(__('assessments.week')) ?> <?= (int) $record['week_number'] ?></div>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('assessments.class')) ?>">
                  <span class="fw-semibold"><?= e((string) $record['class_name']) ?></span>
                  <div class="small text-muted"><?= e((string) $record['grade_name_ar']) ?></div>
                </td>
                <td data-label="<?= e(__('assessments.subject')) ?>">
                  <?= e(currentLocale() === 'ar' ? (string) $record['subject_ar'] : (string) $record['subject_en']) ?>
                  <?php if (!empty($record['title'])): ?>
                    <div class="small text-muted"><?= e((string) $record['title']) ?></div>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('assessments.type')) ?>">
                  <span class="badge text-bg-light border"><?= e(__('assessments.type_' . $record['assessment_type'])) ?></span>
                </td>
                <td dir="ltr" data-label="<?= e(__('assessments.max_score')) ?>"><?= e(number_format((float) $record['max_score'], 2, '.', '')) ?></td>
                <td data-label="<?= e(__('assessments.entered')) ?>">
                  <span class="badge text-bg-<?= $rowComplete ? 'success' : 'warning' ?>">
                    <?= $entered ?> / <?= $expected ?>
                  </span>
                </td>
                <td dir="ltr" data-label="<?= e(__('assessments.average')) ?>">
                  <?= $record['average_score'] === null ? '—' : e(number_format((float) $record['average_score'], 2, '.', '')) ?>
                </td>
                <td class="text-end" data-label="<?= e(__('common.action')) ?>">
                  <a href="/assessments/weekly/<?= (int) $record['id'] ?>" class="btn btn-sm btn-outline-primary">
                    <?= icon('clipboard-check') ?>
                    <?= e($canManage ? __('assessments.open_sheet') : __('common.view')) ?>
                  </a>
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
