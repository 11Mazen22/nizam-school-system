<?php
/**
 * Correct a recorded assessment: maximum score, title, outcomes and notes.
 *
 * Class, subject, type and date are the assessment's identity (they decide
 * which roster its results belong to and whether the slot is unique), so
 * they are shown read-only. Deleting the record is the explicit, confirmed
 * path for a mistaken slot.
 *
 * @var array<string,mixed> $assessment
 * @var list<array<string,mixed>> $rows
 * @var array<string,mixed> $stats
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('assessments.edit_title');
$activeNav = 'assessments';

ob_start(); ?>
<a href="/assessments/weekly/<?= (int) $assessment['id'] ?>" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('assessments.open_sheet')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php require __DIR__ . '/_record-meta.php'; ?>

<div class="card mb-3">
  <div class="card-body">
    <form method="post" action="/assessments/weekly/<?= (int) $assessment['id'] ?>">
      <?= CsrfMiddleware::field() ?>

      <div class="row g-3">
        <div class="col-12 col-md-4">
          <label class="form-label" for="max_score"><?= e(__('assessments.max_score')) ?> <span class="text-danger">*</span></label>
          <input type="number" class="form-control" id="max_score" name="max_score"
                 value="<?= e(number_format((float) $assessment['max_score'], 2, '.', '')) ?>"
                 min="0.01" max="1000" step="0.01" required inputmode="decimal">
          <?php if ($stats['highest'] !== null): ?>
            <div class="form-text">
              <?= e(__('assessments.max_score_floor')) ?>:
              <span dir="ltr"><?= e(number_format((float) $stats['highest'], 2, '.', '')) ?></span>
            </div>
          <?php endif; ?>
        </div>

        <div class="col-12 col-md-8">
          <label class="form-label" for="title"><?= e(__('assessments.title_field')) ?> <span class="text-muted small">(<?= e(__('common.optional')) ?>)</span></label>
          <input type="text" class="form-control" id="title" name="title" maxlength="160"
                 value="<?= e((string) ($assessment['title'] ?? '')) ?>">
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
              <option value="<?= (int) $lesson['id'] ?>" <?= (int) ($assessment['curriculum_lesson_id'] ?? 0) === (int) $lesson['id'] ? 'selected' : '' ?>><?= e($lessonLabel) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('assessments.curriculum_lesson_help')) ?></div>
        </div>

        <div class="col-12">
          <label class="form-label" for="learning_outcomes"><?= e(__('assessments.learning_outcomes')) ?> <span class="text-muted small">(<?= e(__('common.optional')) ?>)</span></label>
          <textarea class="form-control" id="learning_outcomes" name="learning_outcomes" rows="2"><?= e((string) ($assessment['learning_outcomes'] ?? '')) ?></textarea>
        </div>

        <div class="col-12">
          <label class="form-label" for="notes"><?= e(__('assessments.notes')) ?> <span class="text-muted small">(<?= e(__('common.optional')) ?>)</span></label>
          <textarea class="form-control" id="notes" name="notes" rows="2"><?= e((string) ($assessment['notes'] ?? '')) ?></textarea>
        </div>
      </div>

      <div class="alert alert-info d-flex gap-2 align-items-start mt-3 mb-0" role="status">
        <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
        <div class="small"><?= e(__('assessments.edit_hint')) ?></div>
      </div>

      <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('common.save')) ?></button>
        <a href="/assessments/weekly/<?= (int) $assessment['id'] ?>" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>
</div>

<div class="card border-danger-subtle">
  <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div>
      <div class="fw-semibold text-danger-emphasis"><?= e(__('assessments.cancel_title')) ?></div>
      <div class="small text-muted">
        <?= e(__('assessments.cancel_hint')) ?>
        (<?= e(__('assessments.entered')) ?>: <?= (int) $stats['entered'] ?>)
      </div>
    </div>
    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteAssessmentModal">
      <?= icon('x-circle') ?>
      <span><?= e(__('assessments.cancel_action')) ?></span>
    </button>
  </div>
</div>

<div class="modal fade" id="deleteAssessmentModal" tabindex="-1" aria-labelledby="deleteAssessmentLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="deleteAssessmentLabel"><?= e(__('assessments.cancel_title')) ?></h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('common.close')) ?>"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2"><?= e(__('assessments.cancel_confirm')) ?></p>
        <p class="small text-muted mb-0"><?= e(__('assessments.cancel_hint')) ?></p>
      </div>
      <div class="modal-footer">
        <a href="/assessments/weekly/<?= (int) $assessment['id'] ?>" class="btn btn-danger"><?= e(__('assessments.cancel_action')) ?></a>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(__('common.close')) ?></button>
      </div>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
