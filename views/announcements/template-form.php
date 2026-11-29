<?php
/**
 * Create a bilingual announcement template.
 *
 * @var array<string,mixed>|null $template
 * @var list<string> $audiences
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('announcements.template_new');
$activeNav = 'announcements';
$pageSubtitle = __('announcements.template_form_subtitle');
require dirname(__DIR__) . '/layout/start.php';

$value = static fn (string $key, string $default = ''): string => (string) ($template[$key] ?? $_POST[$key] ?? $default);
?>

<div class="row g-4">
  <div class="col-12 col-xl-9">
    <form method="post" action="/announcements/templates" class="card card-body">
      <?= CsrfMiddleware::field() ?>

      <div class="row g-3 mb-3">
        <div class="col-12 col-md-6">
          <label class="form-label" for="name_en"><?= e(__('announcements.template_name_en')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="name_en" name="name_en" maxlength="150" required dir="ltr" lang="en" value="<?= e($value('name_en')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="name_ar"><?= e(__('announcements.template_name_ar')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="name_ar" name="name_ar" maxlength="150" required dir="rtl" lang="ar" value="<?= e($value('name_ar')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="audience"><?= e(__('announcements.audience')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="audience" name="audience" required>
            <?php foreach ($audiences as $audience): ?>
              <option value="<?= e($audience) ?>" <?= $value('audience', 'all') === $audience ? 'selected' : '' ?>><?= e(__('announcements.audience.' . $audience)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-12 col-lg-6">
          <label class="form-label" for="title_en"><?= e(__('announcements.title_en')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="title_en" name="title_en" maxlength="200" required dir="ltr" lang="en" value="<?= e($value('title_en')) ?>">
        </div>
        <div class="col-12 col-lg-6">
          <label class="form-label" for="title_ar"><?= e(__('announcements.title_ar')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="title_ar" name="title_ar" maxlength="200" required dir="rtl" lang="ar" value="<?= e($value('title_ar')) ?>">
        </div>
        <div class="col-12 col-lg-6">
          <label class="form-label" for="body_en"><?= e(__('announcements.body_en')) ?> <span class="text-danger">*</span></label>
          <textarea class="form-control" id="body_en" name="body_en" rows="8" required dir="ltr" lang="en"><?= e($value('body_en')) ?></textarea>
        </div>
        <div class="col-12 col-lg-6">
          <label class="form-label" for="body_ar"><?= e(__('announcements.body_ar')) ?> <span class="text-danger">*</span></label>
          <textarea class="form-control" id="body_ar" name="body_ar" rows="8" required dir="rtl" lang="ar"><?= e($value('body_ar')) ?></textarea>
        </div>
      </div>

      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= e(__('common.save')) ?></button>
        <a href="/announcements/templates" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>

  <div class="col-12 col-xl-3">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('announcements.help_title')) ?></span></h2>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('announcements.help_bilingual')) ?></li>
        <li><?= e(__('announcements.template_help')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
