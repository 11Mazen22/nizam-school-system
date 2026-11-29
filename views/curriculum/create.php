<?php
/**
 * New curriculum plan.
 *
 * @var list<array<string,mixed>> $grades
 * @var list<array<string,mixed>> $subjects
 * @var array<int,string> $terms
 * @var array<string,mixed> $old
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('curriculum.new_plan');
$activeNav = 'curriculum';
$pageSubtitle = __('curriculum.create_subtitle');
$locale = currentLocale();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row justify-content-center">
  <div class="col-12 col-lg-8 col-xl-7">
    <form method="post" action="/curriculum" class="card">
      <?= CsrfMiddleware::field() ?>
      <div class="card-body p-4">
        <div class="mb-3">
          <label class="form-label" for="grade_id"><?= e(__('curriculum.grade')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="grade_id" name="grade_id" required>
            <option value=""><?= e(__('common.select')) ?></option>
            <?php foreach ($grades as $grade): ?>
              <option value="<?= (int) $grade['id'] ?>"><?= e($locale === 'ar' ? (string) $grade['name_ar'] : (string) $grade['name_en']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label" for="subject_id"><?= e(__('curriculum.subject')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="subject_id" name="subject_id" required>
            <option value=""><?= e(__('common.select')) ?></option>
            <?php foreach ($subjects as $subject): ?>
              <option value="<?= (int) $subject['id'] ?>"><?= e($locale === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label" for="term_no"><?= e(__('curriculum.term')) ?></label>
          <select class="form-select" id="term_no" name="term_no">
            <?php foreach ($terms as $value => $label): ?>
              <option value="<?= (int) $value ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('curriculum.term_help')) ?></div>
        </div>

        <div class="mb-0">
          <label class="form-label" for="title"><?= e(__('curriculum.plan_title')) ?></label>
          <input type="text" class="form-control" id="title" name="title" maxlength="190"
                 value="<?= e((string) ($old['title'] ?? '')) ?>"
                 placeholder="<?= e(__('curriculum.plan_title_placeholder')) ?>">
          <div class="form-text"><?= e(__('curriculum.plan_title_help')) ?></div>
        </div>
      </div>
      <div class="card-footer d-flex justify-content-end gap-2 p-3">
        <a href="/curriculum" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
        <button type="submit" class="btn btn-primary"><?= e(__('curriculum.create_plan')) ?></button>
      </div>
    </form>
  </div>
</div>
