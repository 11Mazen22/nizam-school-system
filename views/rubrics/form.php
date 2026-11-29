<?php
/**
 * Configure a rubric: what is being judged (criteria) and the scale used.
 *
 * @var list<array<string,mixed>> $subjects
 * @var list<array<string,mixed>> $grades
 * @var list<array<string,string|int>> $levels
 * @var int $maxCriteria
 * @var list<array{name_en:string,name_ar:string}> $criteriaRows
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('rubrics.new');
$activeNav = 'rubrics';
$pageSubtitle = __('rubrics.new_subtitle');

ob_start(); ?>
<a href="/rubrics" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('rubrics.title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<form method="post" action="/rubrics" class="n-form-panel">
  <?= CsrfMiddleware::field() ?>

  <div class="row g-3">
    <div class="col-md-6">
      <label class="form-label" for="rubricNameEn"><?= e(__('rubrics.name_en')) ?></label>
      <input type="text" id="rubricNameEn" name="name_en" class="form-control" maxlength="150" required>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="rubricNameAr"><?= e(__('rubrics.name_ar')) ?></label>
      <input type="text" id="rubricNameAr" name="name_ar" class="form-control" maxlength="150" dir="rtl" required>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="rubricSubject"><?= e(__('rubrics.subject')) ?></label>
      <select id="rubricSubject" name="subject_id" class="form-select">
        <option value=""><?= e(__('rubrics.subject_any')) ?></option>
        <?php foreach ($subjects as $subject): ?>
          <option value="<?= (int) $subject['id'] ?>">
            <?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="rubricGrade"><?= e(__('rubrics.grade')) ?></label>
      <select id="rubricGrade" name="grade_id" class="form-select">
        <option value=""><?= e(__('rubrics.grade_any')) ?></option>
        <?php foreach ($grades as $grade): ?>
          <option value="<?= (int) $grade['id'] ?>">
            <?= e(currentLocale() === 'ar' ? (string) $grade['name_ar'] : (string) $grade['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="rubricDescEn"><?= e(__('rubrics.description_en')) ?></label>
      <textarea id="rubricDescEn" name="description_en" class="form-control" rows="2" maxlength="2000"></textarea>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="rubricDescAr"><?= e(__('rubrics.description_ar')) ?></label>
      <textarea id="rubricDescAr" name="description_ar" class="form-control" rows="2" maxlength="2000" dir="rtl"></textarea>
    </div>
  </div>

  <h2 class="h6 mt-4 mb-1"><?= e(__('rubrics.criteria')) ?></h2>
  <p class="small text-muted"><?= e(__('rubrics.criteria_hint')) ?></p>
  <div class="row g-2">
    <?php foreach ($criteriaRows as $index => $row): ?>
      <div class="col-md-6">
        <div class="border rounded p-2">
          <div class="small text-muted mb-1"><?= e(__('rubrics.criterion')) ?> <?= $index + 1 ?></div>
          <input type="text" name="criterion_en[]" class="form-control form-control-sm mb-1" maxlength="160"
                 placeholder="<?= e(__('rubrics.criterion_en_placeholder')) ?>"
                 value="<?= e((string) $row['name_en']) ?>" aria-label="<?= e(__('rubrics.criterion') . ' ' . ($index + 1) . ' ' . __('rubrics.name_en')) ?>">
          <input type="text" name="criterion_ar[]" class="form-control form-control-sm" maxlength="160" dir="rtl"
                 placeholder="<?= e(__('rubrics.criterion_ar_placeholder')) ?>"
                 value="<?= e((string) $row['name_ar']) ?>" aria-label="<?= e(__('rubrics.criterion') . ' ' . ($index + 1) . ' ' . __('rubrics.name_ar')) ?>">
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <h2 class="h6 mt-4 mb-2"><?= e(__('rubrics.scale')) ?></h2>
  <div class="d-flex flex-wrap gap-2">
    <?php foreach ($levels as $level): ?>
      <span class="badge text-bg-light border">
        <?= (int) $level['score'] ?> · <?= e(currentLocale() === 'ar' ? (string) $level['ar'] : (string) $level['en']) ?>
      </span>
    <?php endforeach; ?>
  </div>
  <div class="form-text"><?= e(__('rubrics.scale_hint')) ?></div>

  <div class="d-flex flex-wrap gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('rubrics.create')) ?></button>
    <a href="/rubrics" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
  </div>
</form>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
