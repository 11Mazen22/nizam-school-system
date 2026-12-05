<?php
/**
 * Change your own password -- and the forced screen for a legacy account
 * that still carries must_change_password from an older installation.
 *
 * @var string|null $error
 * @var bool $forced
 */
use App\Middleware\CsrfMiddleware;
use App\Repositories\SchoolRepository;

$error ??= null;
$forced ??= false;

$school = (new SchoolRepository())->full();
$schoolName = $school === null
    ? __('app.name')
    : (currentLocale() === 'ar' ? $school['name_ar'] : $school['name']);
$logoUrl = !empty($school['logo_path']) ? '/logo' : '/assets/img/hadaba-logo.png';
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0d5c4a">
<link rel="manifest" href="/manifest.json">
<title><?= e(__('password.title')) ?> - <?= e($schoolName) ?></title>
<?php if (currentDirection() === 'rtl'): ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.rtl.min.css">
<?php else: ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.min.css">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/theme.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/components.css')) ?>">
<style>
  .n-pw-wrap { width: min(560px, 100%); margin: 0 auto; padding: 1.5rem 1rem 3rem; }
  .n-pw-brand { display: flex; align-items: center; gap: .75rem; margin-bottom: 1.25rem; }
  .n-pw-brand img { width: 46px; height: 46px; object-fit: contain; border-radius: 12px; background: #fff; padding: 3px; }
  .n-pw-brand-name { font-weight: 700; line-height: 1.2; }
  .n-pw-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 20px; padding: 1.5rem; box-shadow: 0 12px 40px rgba(15, 23, 42, .06); }
  .n-pw-title { font-size: 1.45rem; font-weight: 800; margin: .25rem 0 .5rem; }
  .n-pw-intro { color: #475569; margin-bottom: 1.25rem; }
  .n-pw-help { font-size: .82rem; color: #94a3b8; }
  @media (max-width: 575.98px) { .n-pw-card { padding: 1.1rem; } }
</style>
</head>
<body class="n-auth-body">
  <div class="n-pw-wrap">
    <header class="n-pw-brand">
      <img src="<?= e($logoUrl) ?>" alt="">
      <div>
        <div class="n-pw-brand-name"><?= e($schoolName) ?></div>
        <div class="small text-muted"><?= e(__('password.brand_sub')) ?></div>
      </div>
    </header>

    <main class="n-pw-card">
      <?php if ($forced): ?>
        <div class="alert alert-warning" role="status"><?= e(__('password.forced_notice')) ?></div>
      <?php endif; ?>

      <h1 class="n-pw-title"><?= e(__('password.title')) ?></h1>
      <p class="n-pw-intro"><?= e(__('password.intro')) ?></p>

      <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="/password/change" novalidate>
        <?= CsrfMiddleware::field() ?>

        <div class="mb-3">
          <label class="form-label" for="current_password"><?= e(__('password.current')) ?></label>
          <input type="password" class="form-control" id="current_password" name="current_password"
                 autocomplete="current-password" required autofocus>
          <?php if ($forced): ?>
            <div class="n-pw-help mt-1"><?= e(__('password.current_forced_help')) ?></div>
          <?php endif; ?>
        </div>

        <div class="mb-3">
          <label class="form-label" for="password"><?= e(__('password.new')) ?></label>
          <input type="password" class="form-control" id="password" name="password"
                 minlength="12" maxlength="200" autocomplete="new-password" required
                 aria-describedby="password-help">
          <div class="n-pw-help mt-1" id="password-help"><?= e(__('password.help.minimum', ['min' => 12])) ?></div>
        </div>

        <div class="mb-3">
          <label class="form-label" for="password_confirm"><?= e(__('password.confirm')) ?></label>
          <input type="password" class="form-control" id="password_confirm" name="password_confirm"
                 minlength="12" maxlength="200" autocomplete="new-password" required>
        </div>

        <button type="submit" class="btn btn-primary w-100">
          <?= icon('lock', 'n-icon-sm') ?>
          <span><?= e(__('password.submit')) ?></span>
        </button>
      </form>

      <?php if ($forced): ?>
        <form method="post" action="/logout" class="text-center mt-3">
          <?= CsrfMiddleware::field() ?>
          <button type="submit" class="btn btn-link btn-sm text-muted"><?= e(__('password.sign_out')) ?></button>
        </form>
      <?php else: ?>
        <div class="text-center mt-3">
          <a href="/dashboard" class="btn btn-link btn-sm text-muted"><?= e(__('password.back')) ?></a>
        </div>
      <?php endif; ?>
    </main>
  </div>
</body>
</html>
