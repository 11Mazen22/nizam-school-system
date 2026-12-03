<?php
/**
 * Register a school and its first administrator.
 *
 * A failed validation re-renders this form with the submitted values and a
 * specific message; it never silently drops what the operator typed.
 *
 * @var array $old @var ?string $error
 */
$pageTitle = __('platform.create_school');
$activeNav = 'platform';
$errorKey = $error === null ? null : 'platform.error_' . $error;
$errorText = $error === null ? '' : (__($errorKey) === $errorKey ? __('platform.invalid_input') : __($errorKey));
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('platform.create_subtitle')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<a class="btn btn-outline-secondary" href="/platform"><?= icon('chevron-left', 'me-1 n-flip-rtl') ?><?= e(__('platform.back')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$value = static fn (string $key): string => (string) ($old[$key] ?? '');
?>

<?php if ($error !== null): ?>
  <div class="alert alert-danger" role="alert"><?= icon('alert-circle', 'me-1') ?><?= e($errorText) ?></div>
<?php endif; ?>

<form method="post" action="/platform/schools" class="row g-4" autocomplete="off">
  <?= App\Middleware\CsrfMiddleware::field() ?>

  <div class="col-lg-7">
    <section class="card h-100">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('building') ?><span class="fw-semibold"><?= e(__('platform.school')) ?></span></div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="name"><?= e(__('platform.name_en')) ?></label>
            <input class="form-control" id="name" name="name" required maxlength="150"
                   value="<?= e($value('name')) ?>" placeholder="Al Noor Language School">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="name_ar"><?= e(__('platform.name_ar')) ?></label>
            <input class="form-control" id="name_ar" name="name_ar" required maxlength="150" dir="rtl"
                   value="<?= e($value('name_ar')) ?>" placeholder="مدرسة النور">
          </div>
          <div class="col-md-8">
            <label class="form-label" for="slug"><?= e(__('platform.slug')) ?></label>
            <input class="form-control font-monospace" id="slug" name="slug" required
                   pattern="[a-z0-9](?:[a-z0-9-]{1,78}[a-z0-9])"
                   value="<?= e($value('slug')) ?>" placeholder="al-noor" dir="ltr">
            <div class="form-text"><?= e(__('platform.slug_hint')) ?></div>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="default_locale"><?= e(__('platform.locale')) ?></label>
            <select class="form-select" id="default_locale" name="default_locale">
              <option value="ar" <?= $value('default_locale') !== 'en' ? 'selected' : '' ?>><?= e(__('common.language_ar')) ?></option>
              <option value="en" <?= $value('default_locale') === 'en' ? 'selected' : '' ?>><?= e(__('common.language_en')) ?></option>
            </select>
          </div>
        </div>
      </div>
    </section>
  </div>

  <div class="col-lg-5">
    <section class="card h-100">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('shield-check') ?><span class="fw-semibold"><?= e(__('platform.first_admin')) ?></span></div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="admin_full_name"><?= e(__('platform.admin_name')) ?></label>
            <input class="form-control" id="admin_full_name" name="admin_full_name" required maxlength="150"
                   value="<?= e($value('admin_full_name')) ?>">
          </div>
          <div class="col-12">
            <label class="form-label" for="admin_username"><?= e(__('platform.admin_username')) ?></label>
            <input class="form-control font-monospace" id="admin_username" name="admin_username" required
                   pattern="[A-Za-z0-9._-]{3,50}" value="<?= e($value('admin_username')) ?>" dir="ltr">
          </div>
          <div class="col-12">
            <label class="form-label" for="admin_email"><?= e(__('platform.admin_email')) ?></label>
            <input class="form-control" type="email" id="admin_email" name="admin_email"
                   value="<?= e($value('admin_email')) ?>" dir="ltr">
          </div>
          <div class="col-12">
            <label class="form-label" for="admin_password"><?= e(__('platform.password')) ?></label>
            <input class="form-control" type="password" id="admin_password" name="admin_password"
                   required minlength="10" autocomplete="new-password">
            <div class="form-text"><?= e(__('platform.password_hint')) ?></div>
          </div>
        </div>
      </div>
    </section>
  </div>

  <div class="col-12 d-flex justify-content-end gap-2">
    <a class="btn btn-outline-secondary" href="/platform"><?= e(__('common.cancel')) ?></a>
    <button class="btn btn-primary" type="submit"><?= icon('plus', 'me-1') ?><?= e(__('platform.register_school')) ?></button>
  </div>
</form>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
