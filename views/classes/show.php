<?php
/**
 * Class academic overview.
 *
 * Identity and enrolment come from the class repository, subjects and
 * teachers from the assignment repository, and every assessment figure from
 * WeeklyAssessmentService::forClass(). Nothing is calculated here that has
 * business meaning: the view only formats numbers the service produced, so
 * the class overview and the assessment screens can never disagree.
 *
 * @var array<string,mixed> $class
 * @var int $enrolled
 * @var list<array<string,mixed>> $assignments
 * @var array{coverage: list<array<string,mixed>>, recent: list<array<string,mixed>>, summary: array<string,mixed>}|null $assessments
 */
$pageTitle = (string) $class['name'];
$activeNav = 'classes';
$gradeLabel = currentLocale() === 'ar' ? (string) $class['grade_name_ar'] : (string) $class['grade_name_en'];
$pageSubtitle = $gradeLabel . (!empty($class['pathway_ar']) ? ' · ' . (string) $class['pathway_ar'] : '');
$capacity = $class['capacity'] === null ? null : (int) $class['capacity'];
$studentsUrl = '/students?class_id=' . (int) $class['id'] . '&grade_id=' . (int) $class['grade_id'];

ob_start(); ?>
<a href="/classes" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('classes.title')) ?></span>
</a>
<?php if (hasPermission('students.view')): ?>
  <a href="<?= e($studentsUrl) ?>" class="btn btn-outline-primary d-inline-flex align-items-center gap-2">
    <?= icon('users') ?>
    <span><?= e(__('classes.view_students')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="d-flex flex-wrap gap-2 mb-3">
  <span class="badge text-bg-primary"><?= e(__('classes.enrolled')) ?>: <?= $enrolled ?></span>
  <?php if ($capacity !== null): ?>
    <span class="badge text-bg-light border"><?= e(__('classes.capacity')) ?>: <?= $capacity ?></span>
  <?php endif; ?>
  <?php if (!empty($class['pathway_ar'])): ?>
    <span class="badge n-pathway-badge"><?= e((string) $class['pathway_ar']) ?></span>
  <?php endif; ?>
  <span class="badge <?= (int) $class['is_active'] === 1 ? 'text-bg-success' : 'text-bg-secondary' ?>">
    <?= e((int) $class['is_active'] === 1 ? __('common.status_active') : __('common.status_archived')) ?>
  </span>
</div>

<div class="row g-3">
  <div class="col-12 <?= $assessments !== null ? 'col-xl-8' : '' ?>">
    <div class="card">
      <div class="card-header">
        <?= icon('book') ?>
        <span><?= e(__('classes.subjects_teachers')) ?></span>
        <span class="badge text-bg-light ms-auto"><?= count($assignments) ?></span>
      </div>
      <?php if ($assignments === []): ?>
        <div class="card-body">
          <div class="n-empty border-0 py-3">
            <div class="n-empty-icon"><?= icon('book') ?></div>
            <p class="text-muted small mb-0"><?= e(__('classes.no_assignments')) ?></p>
          </div>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table align-middle n-table-stack mb-0">
            <thead>
              <tr>
                <th><?= e(__('assessments.subject')) ?></th>
                <th><?= e(__('assessments.teacher')) ?></th>
                <th><?= e(__('assignments.weekly_periods')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($assignments as $assignment): ?>
                <tr>
                  <td data-label="<?= e(__('assessments.subject')) ?>">
                    <span class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $assignment['subject_name_ar'] : (string) $assignment['subject_name_en']) ?></span>
                    <div class="small text-muted" dir="ltr"><?= e((string) $assignment['subject_code']) ?></div>
                  </td>
                  <td data-label="<?= e(__('assessments.teacher')) ?>"><?= e((string) $assignment['teacher_name']) ?></td>
                  <td dir="ltr" data-label="<?= e(__('assignments.weekly_periods')) ?>"><?= (int) $assignment['weekly_periods'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($assessments !== null): ?>
    <div class="col-12 col-xl-4">
      <div class="card h-100">
        <div class="card-header">
          <?= icon('clipboard-check') ?>
          <span><?= e(__('classes.coverage')) ?></span>
        </div>
        <div class="card-body">
          <div class="d-flex flex-wrap gap-2 mb-3">
            <span class="badge text-bg-light border"><?= e(__('assessments.record_count')) ?>: <?= (int) $assessments['summary']['assessments'] ?></span>
            <span class="badge text-bg-light border"><?= e(__('assessments.entered')) ?>: <?= (int) $assessments['summary']['entered'] ?> / <?= (int) $assessments['summary']['expected'] ?></span>
            <?php if ($assessments['summary']['completion'] !== null): ?>
              <span class="badge text-bg-<?= (int) $assessments['summary']['completion'] >= 100 ? 'success' : 'warning' ?>"><?= (int) $assessments['summary']['completion'] ?>%</span>
            <?php endif; ?>
          </div>
          <?php if ($assessments['coverage'] === []): ?>
            <p class="text-muted small mb-0"><?= e(__('classes.coverage_empty')) ?></p>
          <?php else: ?>
            <ul class="list-unstyled mb-0">
              <?php foreach ($assessments['coverage'] as $subject): ?>
                <li class="py-2 border-bottom">
                  <div class="d-flex justify-content-between align-items-start gap-2">
                    <span class="small fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?></span>
                    <span class="badge text-bg-light border" dir="ltr"><?= (int) $subject['assessment_count'] ?></span>
                  </div>
                  <div class="d-flex justify-content-between align-items-center gap-2 mt-1">
                    <span class="small text-muted" dir="ltr">
                      <?= (int) $subject['entered_count'] ?> / <?= (int) $subject['expected'] ?>
                    </span>
                    <span class="small" dir="ltr">
                      <?= $subject['average_percent'] === null ? '—' : e(number_format((float) $subject['average_percent'], 1, '.', '')) . '%' ?>
                    </span>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="col-12">
      <div class="card">
        <div class="card-header justify-content-between flex-wrap">
          <span class="d-flex align-items-center gap-2">
            <?= icon('clipboard-check') ?>
            <span><?= e(__('classes.recent_assessments')) ?></span>
          </span>
          <a class="btn btn-sm btn-outline-secondary" href="/assessments/weekly?class_id=<?= (int) $class['id'] ?>">
            <?= icon('list') ?>
            <span><?= e(__('assessments.records_tab')) ?></span>
          </a>
        </div>
        <?php if ($assessments['recent'] === []): ?>
          <div class="card-body">
            <div class="n-empty border-0 py-3">
              <div class="n-empty-icon"><?= icon('clipboard-check') ?></div>
              <p class="text-muted small mb-0"><?= e(__('classes.no_assessments')) ?></p>
            </div>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle n-table-stack mb-0">
              <thead>
                <tr>
                  <th><?= e(__('assessments.date')) ?></th>
                  <th><?= e(__('assessments.subject')) ?></th>
                  <th><?= e(__('assessments.type')) ?></th>
                  <th><?= e(__('assessments.entered')) ?></th>
                  <th><?= e(__('assessments.average')) ?></th>
                  <th class="text-end"><?= e(__('common.action')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($assessments['recent'] as $record): ?>
                  <?php
                  $expected = (int) $record['student_count'];
                  $entered = (int) $record['entered_count'];
                  ?>
                  <tr>
                    <td dir="ltr" data-label="<?= e(__('assessments.date')) ?>"><?= e((string) $record['assessment_date']) ?></td>
                    <td data-label="<?= e(__('assessments.subject')) ?>">
                      <?= e(currentLocale() === 'ar' ? (string) $record['subject_ar'] : (string) $record['subject_en']) ?>
                    </td>
                    <td data-label="<?= e(__('assessments.type')) ?>">
                      <span class="badge text-bg-light border"><?= e(__('assessments.type_' . $record['assessment_type'])) ?></span>
                    </td>
                    <td data-label="<?= e(__('assessments.entered')) ?>">
                      <span class="badge text-bg-<?= $expected > 0 && $entered >= $expected ? 'success' : 'warning' ?>"><?= $entered ?> / <?= $expected ?></span>
                    </td>
                    <td dir="ltr" data-label="<?= e(__('assessments.average')) ?>">
                      <?= $record['average_score'] === null ? '—' : e(number_format((float) $record['average_score'], 2, '.', '')) ?>
                    </td>
                    <td class="text-end" data-label="<?= e(__('common.action')) ?>">
                      <a href="/assessments/weekly/<?= (int) $record['id'] ?>" class="btn btn-sm btn-outline-primary">
                        <?= e(hasPermission('exams.manage') ? __('assessments.open_sheet') : __('common.view')) ?>
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
