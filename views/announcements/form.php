<?php
/**
 * Draft or edit one announcement in both languages.
 *
 * @var array<string,mixed>|null $announcement
 * @var list<array<string,mixed>> $templates @var list<array<string,mixed>> $classes
 * @var list<string> $audiences @var list<string> $priorities
 */
use App\Middleware\CsrfMiddleware;

$editing = $announcement !== null && isset($announcement['id']);
$pageTitle = $editing ? __('announcements.edit') : __('announcements.new');
$activeNav = 'announcements';
$pageSubtitle = __('announcements.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';

$value = static fn (string $key, string $default = ''): string => (string) ($announcement[$key] ?? $_POST[$key] ?? $default);
?>

<div class="row g-4">
  <div class="col-12 col-xl-9">
    <form method="post" action="<?= $editing ? '/announcements/' . (int) $announcement['id'] : '/announcements' ?>" class="card card-body">
      <?= CsrfMiddleware::field() ?>

      <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
          <label class="form-label" for="template_id"><?= e(__('announcements.template')) ?></label>
          <select class="form-select" id="template_id" name="template_id">
            <option value=""><?= e(__('announcements.no_template')) ?></option>
            <?php foreach ($templates as $template): ?>
              <option value="<?= (int) $template['id'] ?>" <?= (int) $value('template_id') === (int) $template['id'] ? 'selected' : '' ?>>
                <?= e(currentLocale() === 'ar' ? (string) $template['name_ar'] : (string) $template['name_en']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('announcements.template_help')) ?></div>
        </div>
        <div class="col-6 col-md-4">
          <label class="form-label" for="audience"><?= e(__('announcements.audience')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="audience" name="audience" required>
            <?php foreach ($audiences as $audience): ?>
              <option value="<?= e($audience) ?>" <?= $value('audience', 'all') === $audience ? 'selected' : '' ?>><?= e(__('announcements.audience.' . $audience)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-4">
          <label class="form-label" for="priority"><?= e(__('announcements.priority')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="priority" name="priority" required>
            <?php foreach ($priorities as $priority): ?>
              <option value="<?= e($priority) ?>" <?= $value('priority', 'normal') === $priority ? 'selected' : '' ?>><?= e(__('announcements.priority.' . $priority)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="audience_class_id"><?= e(__('announcements.class')) ?></label>
          <select class="form-select" id="audience_class_id" name="audience_class_id">
            <option value=""><?= e(__('announcements.no_class')) ?></option>
            <?php foreach ($classes as $class): ?>
              <option value="<?= (int) $class['id'] ?>" <?= (int) $value('audience_class_id') === (int) $class['id'] ? 'selected' : '' ?>><?= e((string) $class['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('announcements.class_help')) ?></div>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-12 col-lg-6">
          <label class="form-label" for="title_en"><?= e(__('announcements.title_en')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="title_en" name="title_en" maxlength="200" required dir="ltr" lang="en"
                 value="<?= e($value('title_en')) ?>">
        </div>
        <div class="col-12 col-lg-6">
          <label class="form-label" for="title_ar"><?= e(__('announcements.title_ar')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="title_ar" name="title_ar" maxlength="200" required dir="rtl" lang="ar"
                 value="<?= e($value('title_ar')) ?>">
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

      <div class="row g-3 mt-1">
        <div class="col-12 col-md-6">
          <label class="form-label" for="publish_at"><?= e(__('announcements.publish_at')) ?></label>
          <input class="form-control" id="publish_at" name="publish_at" type="datetime-local" dir="ltr"
                 value="<?= e(str_replace(' ', 'T', substr($value('publish_at'), 0, 16))) ?>">
          <div class="form-text"><?= e(__('announcements.publish_at_help')) ?></div>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="expires_at"><?= e(__('announcements.expires_at')) ?></label>
          <input class="form-control" id="expires_at" name="expires_at" type="datetime-local" dir="ltr"
                 value="<?= e(str_replace(' ', 'T', substr($value('expires_at'), 0, 16))) ?>">
          <div class="form-text"><?= e(__('announcements.expires_at_help')) ?></div>
        </div>
      </div>

      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= e($editing ? __('common.save') : __('announcements.save_draft')) ?></button>
        <a href="<?= $editing ? '/announcements/' . (int) $announcement['id'] : '/announcements' ?>" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>

  <div class="col-12 col-xl-3">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('announcements.help_title')) ?></span></h2>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('announcements.help_bilingual')) ?></li>
        <li><?= e(__('announcements.help_publish')) ?></li>
        <li><?= e(__('announcements.help_ack')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
