<?php
/**
 * Create a shared planning space.
 *
 * @var list<array<string,mixed>> $subjects
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('collaboration.new');
$activeNav = 'collaboration';
$pageSubtitle = __('collaboration.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <form method="post" action="/collaboration" class="card card-body">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-3">
        <div class="col-12 col-md-4">
          <label class="form-label" for="code"><?= e(__('collaboration.code')) ?> <span class="text-danger">*</span></label>
          <input class="form-control text-uppercase" id="code" name="code" maxlength="40" required dir="ltr"
                 pattern="[A-Za-z0-9][A-Za-z0-9-]{1,39}" value="<?= e((string) ($_POST['code'] ?? '')) ?>">
          <div class="form-text"><?= e(__('collaboration.code_help')) ?></div>
        </div>
        <div class="col-12 col-md-8">
          <label class="form-label" for="subject_id"><?= e(__('collaboration.subject')) ?></label>
          <select class="form-select" id="subject_id" name="subject_id">
            <option value=""><?= e(__('collaboration.no_subject')) ?></option>
            <?php foreach ($subjects as $subject): ?>
              <option value="<?= (int) $subject['id'] ?>" <?= (int) ($_POST['subject_id'] ?? 0) === (int) $subject['id'] ? 'selected' : '' ?>>
                <?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="name_en"><?= e(__('collaboration.name_en')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="name_en" name="name_en" maxlength="150" required dir="ltr" lang="en"
                 value="<?= e((string) ($_POST['name_en'] ?? '')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="name_ar"><?= e(__('collaboration.name_ar')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="name_ar" name="name_ar" maxlength="150" required dir="rtl" lang="ar"
                 value="<?= e((string) ($_POST['name_ar'] ?? '')) ?>">
        </div>
        <div class="col-12">
          <label class="form-label" for="description"><?= e(__('collaboration.description')) ?></label>
          <textarea class="form-control" id="description" name="description" rows="3" maxlength="500"><?= e((string) ($_POST['description'] ?? '')) ?></textarea>
        </div>
      </div>
      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= e(__('collaboration.create')) ?></button>
        <a href="/collaboration" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>
  <div class="col-12 col-xl-4">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('collaboration.how_title')) ?></span></h2>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('collaboration.how_space')) ?></li>
        <li><?= e(__('collaboration.how_note')) ?></li>
        <li><?= e(__('collaboration.how_pin')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
