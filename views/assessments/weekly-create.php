<?php
/**
 * Record one weekly assessment.
 *
 * @var list<array<string,mixed>> $classes
 * @var list<array<string,mixed>> $subjects
 * @var string $today
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('assessments.record_new');
$activeNav = 'assessments';
$pageSubtitle = __('assessments.create_hint');

ob_start(); ?>
<a href="/assessments/weekly" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('assessments.records_tab')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php
$assessmentTab = 'records';
require __DIR__ . '/_tabs.php';
?>

<div class="alert alert-info d-flex gap-2 align-items-start" role="status">
  <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
  <div class="small"><?= e(__('assessments.create_hint')) ?></div>
</div>

<div class="card">
  <div class="card-body">
    <form method="post" action="/assessments/weekly">
      <?= CsrfMiddleware::field() ?>

      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label" for="class_id"><?= e(__('assessments.class')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="class_id" name="class_id" required>
            <option value="" disabled selected><?= e(__('assessments.filter_all_classes')) ?></option>
            <?php foreach ($classes as $class): ?>
              <option value="<?= (int) $class['id'] ?>">
                <?= e((string) $class['name']) ?> — <?= e(currentLocale() === 'ar' ? (string) $class['grade_name_ar'] : (string) $class['grade_name_en']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="subject_id"><?= e(__('assessments.subject')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="subject_id" name="subject_id" required>
            <option value="" disabled selected><?= e(__('assessments.filter_all_subjects')) ?></option>
            <?php foreach ($subjects as $subject): ?>
              <option value="<?= (int) $subject['id'] ?>">
                <?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?> (<?= e((string) $subject['code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="assessment_type"><?= e(__('assessments.type')) ?></label>
          <select class="form-select" id="assessment_type" name="assessment_type">
            <option value="weekly" selected><?= e(__('assessments.type_weekly')) ?></option>
            <option value="monthly"><?= e(__('assessments.type_monthly')) ?></option>
            <option value="classroom"><?= e(__('assessments.type_classroom')) ?></option>
            <option value="project"><?= e(__('assessments.type_project')) ?></option>
          </select>
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="assessment_date"><?= e(__('assessments.date')) ?> <span class="text-danger">*</span></label>
          <input type="date" class="form-control" id="assessment_date" name="assessment_date" value="<?= e($today) ?>" required>
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="max_score"><?= e(__('assessments.max_score')) ?> <span class="text-danger">*</span></label>
          <input type="number" class="form-control" id="max_score" name="max_score" value="20" min="0.01" max="1000" step="0.01" required inputmode="decimal">
        </div>

        <div class="col-12">
          <label class="form-label" for="title"><?= e(__('assessments.title_field')) ?> <span class="text-muted small">(<?= e(__('common.optional')) ?>)</span></label>
          <input type="text" class="form-control" id="title" name="title" maxlength="160">
        </div>

        <div class="col-12">
          <label class="form-label" for="curriculum_lesson_id"><?= e(__('assessments.curriculum_lesson')) ?> <span class="text-muted small">(<?= e(__('common.optional')) ?>)</span></label>
          <select class="form-select" id="curriculum_lesson_id" name="curriculum_lesson_id">
            <option value=""><?= e(__('assessments.no_curriculum_lesson')) ?></option>
            <?php foreach (($lessons ?? []) as $lesson): ?>
              <?php $lessonLabel = (currentLocale() === 'ar' ? $lesson['subject_name_ar'] : $lesson['subject_name_en'])
                  . ' — ' . (currentLocale() === 'ar' ? $lesson['grade_name_ar'] : $lesson['grade_name_en'])
                  . ' — ' . (currentLocale() === 'ar' && !empty($lesson['unit_title_ar']) ? $lesson['unit_title_ar'] : $lesson['unit_title_en'])
                  . ': ' . $lesson['lesson_title']; ?>
              <option value="<?= (int) $lesson['id'] ?>"><?= e($lessonLabel) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('assessments.curriculum_lesson_help')) ?></div>
        </div>

        <div class="col-12">
          <label class="form-label" for="learning_outcomes"><?= e(__('assessments.learning_outcomes')) ?> <span class="text-muted small">(<?= e(__('common.optional')) ?>)</span></label>
          <textarea class="form-control" id="learning_outcomes" name="learning_outcomes" rows="2"></textarea>
        </div>

        <div class="col-12">
          <label class="form-label" for="notes"><?= e(__('assessments.notes')) ?> <span class="text-muted small">(<?= e(__('common.optional')) ?>)</span></label>
          <textarea class="form-control" id="notes" name="notes" rows="2"></textarea>
        </div>
      </div>

      <div class="d-flex flex-wrap gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('common.save')) ?></button>
        <a href="/assessments/weekly" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
