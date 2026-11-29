<?php
/**
 * Open a support plan for one student.
 *
 * @var list<array<string,mixed>> $students
 * @var array<int,array<string,mixed>> $subjects
 * @var list<array<string,mixed>> $owners
 * @var list<string> $reasons
 * @var int $preselectStudent
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('interventions.new');
$activeNav = 'interventions';
$pageSubtitle = __('interventions.new_subtitle');
$today = date('Y-m-d');

ob_start(); ?>
<a href="/interventions" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('interventions.title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<form method="post" action="/interventions" class="n-form-panel">
  <?= CsrfMiddleware::field() ?>

  <div class="row g-3">
    <div class="col-md-6">
      <label class="form-label" for="interventionStudent"><?= e(__('interventions.student')) ?></label>
      <select id="interventionStudent" name="student_id" class="form-select" required>
        <option value=""><?= e(__('interventions.choose_student')) ?></option>
        <?php foreach ($students as $student): ?>
          <option value="<?= (int) $student['id'] ?>" <?= $preselectStudent === (int) $student['id'] ? 'selected' : '' ?>>
            <?= e((string) $student['full_name']) ?> — <?= e((string) $student['class_name']) ?> (<?= e((string) $student['student_code']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label" for="interventionReason"><?= e(__('interventions.reason')) ?></label>
      <select id="interventionReason" name="reason" class="form-select">
        <?php foreach ($reasons as $reason): ?>
          <option value="<?= e($reason) ?>"><?= e(__('interventions.reason_' . $reason)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label" for="interventionSubject"><?= e(__('interventions.subject')) ?></label>
      <select id="interventionSubject" name="subject_id" class="form-select">
        <option value=""><?= e(__('interventions.subject_any')) ?></option>
        <?php foreach ($subjects as $subject): ?>
          <option value="<?= (int) $subject['id'] ?>">
            <?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-12">
      <label class="form-label" for="interventionConcern"><?= e(__('interventions.concern')) ?></label>
      <textarea id="interventionConcern" name="concern" class="form-control" rows="3" maxlength="4000" required></textarea>
      <div class="form-text"><?= e(__('interventions.concern_hint')) ?></div>
    </div>

    <div class="col-md-6">
      <label class="form-label" for="interventionBaseline"><?= e(__('interventions.baseline')) ?></label>
      <input type="text" id="interventionBaseline" name="baseline" class="form-control" maxlength="255"
             placeholder="<?= e(__('interventions.baseline_placeholder')) ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label" for="interventionTarget"><?= e(__('interventions.target')) ?></label>
      <input type="text" id="interventionTarget" name="target" class="form-control" maxlength="255" required>
    </div>

    <div class="col-md-4">
      <label class="form-label" for="interventionOwner"><?= e(__('interventions.owner')) ?></label>
      <select id="interventionOwner" name="owner_user_id" class="form-select">
        <option value=""><?= e(__('interventions.owner_any')) ?></option>
        <?php foreach ($owners as $owner): ?>
          <option value="<?= (int) $owner['id'] ?>"><?= e((string) $owner['full_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label" for="interventionStarted"><?= e(__('interventions.started_on')) ?></label>
      <input type="date" id="interventionStarted" name="started_on" class="form-control" value="<?= e($today) ?>" required>
    </div>

    <div class="col-md-4">
      <label class="form-label" for="interventionReview"><?= e(__('interventions.review_on')) ?></label>
      <input type="date" id="interventionReview" name="review_on" class="form-control">
      <div class="form-text"><?= e(__('interventions.review_hint')) ?></div>
    </div>
  </div>

  <div class="alert alert-info d-flex gap-2 align-items-start mt-4" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('interventions.evidence_note')) ?></div>
  </div>

  <div class="d-flex flex-wrap gap-2 mt-3">
    <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('interventions.open_plan')) ?></button>
    <a href="/interventions" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
  </div>
</form>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
