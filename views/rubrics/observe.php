<?php
/**
 * Start a classroom observation: which rubric, which class, which day.
 *
 * @var list<array<string,mixed>> $templates
 * @var list<array<string,mixed>> $classes
 * @var list<array<string,mixed>> $subjects
 * @var list<array<string,mixed>> $teachers
 * @var string $today
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('rubrics.new_observation');
$activeNav = 'rubrics';
$pageSubtitle = __('rubrics.new_observation_subtitle');
$activeTemplates = array_values(array_filter($templates, static fn (array $t): bool => (int) $t['is_active'] === 1));

ob_start(); ?>
<a href="/rubrics" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('rubrics.title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if ($activeTemplates === [] || $classes === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('clipboard-check', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('rubrics.cannot_observe')) ?></h2>
    <p class="n-empty-description"><?= e(__('rubrics.cannot_observe_hint')) ?></p>
    <a href="/rubrics/create" class="btn btn-primary mt-2"><?= icon('plus') ?><?= e(__('rubrics.new')) ?></a>
  </div>
<?php else: ?>
  <form method="post" action="/rubrics/observe" class="n-form-panel">
    <?= CsrfMiddleware::field() ?>

    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label" for="observeRubric"><?= e(__('rubrics.name')) ?></label>
        <select id="observeRubric" name="rubric_id" class="form-select" required>
          <?php foreach ($activeTemplates as $template): ?>
            <option value="<?= (int) $template['id'] ?>">
              <?= e(currentLocale() === 'ar' ? (string) $template['name_ar'] : (string) $template['name_en']) ?>
              (<?= (int) $template['criteria_count'] ?> <?= e(__('rubrics.criteria')) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-6">
        <label class="form-label" for="observeClass"><?= e(__('classes.class')) ?></label>
        <select id="observeClass" name="class_id" class="form-select" required>
          <?php foreach ($classes as $class): ?>
            <option value="<?= (int) $class['id'] ?>">
              <?= e((string) $class['name']) ?> — <?= e(currentLocale() === 'ar' ? (string) $class['grade_name_ar'] : (string) $class['grade_name_en']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-label" for="observeSubject"><?= e(__('rubrics.subject')) ?></label>
        <select id="observeSubject" name="subject_id" class="form-select">
          <option value=""><?= e(__('rubrics.subject_any')) ?></option>
          <?php foreach ($subjects as $subject): ?>
            <option value="<?= (int) $subject['id'] ?>"><?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-label" for="curriculum_lesson_id"><?= e(__('rubrics.curriculum_lesson')) ?></label>
        <select id="curriculum_lesson_id" name="curriculum_lesson_id" class="form-select">
          <option value=""><?= e(__('rubrics.no_curriculum_lesson')) ?></option>
          <?php foreach (($lessons ?? []) as $lesson): ?>
            <?php $lessonLabel = (currentLocale() === 'ar' ? $lesson['subject_name_ar'] : $lesson['subject_name_en'])
                . ' — ' . (currentLocale() === 'ar' ? $lesson['grade_name_ar'] : $lesson['grade_name_en'])
                . ' — ' . (currentLocale() === 'ar' && !empty($lesson['unit_title_ar']) ? $lesson['unit_title_ar'] : $lesson['unit_title_en'])
                . ': ' . $lesson['lesson_title']; ?>
            <option value="<?= (int) $lesson['id'] ?>"><?= e($lessonLabel) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text"><?= e(__('rubrics.curriculum_lesson_help')) ?></div>
      </div>

      <div class="col-md-4">
        <label class="form-label" for="observeTeacher"><?= e(__('rubrics.teacher')) ?></label>
        <select id="observeTeacher" name="teacher_id" class="form-select">
          <option value=""><?= e(__('rubrics.teacher_any')) ?></option>
          <?php foreach ($teachers as $teacher): ?>
            <option value="<?= (int) $teacher['id'] ?>"><?= e((string) $teacher['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-label" for="observeDate"><?= e(__('rubrics.observed_on')) ?></label>
        <input type="date" id="observeDate" name="observed_on" class="form-control" value="<?= e($today) ?>" max="<?= e($today) ?>" required>
      </div>

      <div class="col-12">
        <label class="form-label" for="observeNotes"><?= e(__('rubrics.notes')) ?></label>
        <textarea id="observeNotes" name="notes" class="form-control" rows="3" maxlength="2000"></textarea>
        <div class="form-text"><?= e(__('rubrics.notes_hint')) ?></div>
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4">
      <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('rubrics.start_observation')) ?></button>
      <a href="/rubrics" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
    </div>
  </form>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
