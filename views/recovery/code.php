<?php
/**
 * Reset a password with one of the member's own recovery codes.
 *
 * @var string $stage  'code' | 'password'
 * @var string|null $error
 * @var string $username
 * @var string $fullName
 */
use App\Middleware\CsrfMiddleware;
use App\Repositories\SchoolRepository;

$error ??= null;
$stage ??= 'code';
$username ??= '';
$fullName ??= '';

$school = (new SchoolRepository())->full();
$schoolName = $school === null ? __('app.name') : (currentLocale() === 'ar' ? $school['name_ar'] : $school['name']);
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e(__('recovery.code.title')) ?> - <?= e($schoolName) ?></title>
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
  .n-rc-wrap { width: min(560px, 100%); margin: 0 auto; padding: 2rem 1rem 3rem; }
  .n-rc-brand { display: flex; align-items: center; gap: .7rem; margin-bottom: 1rem; }
  .n-rc-brand img { width: 44px; height: 44px; object-fit: contain; }
  .n-rc-card { background: #fff; border-radius: 18px; border: 1px solid var(--n-line, #e6e2d8); padding: 1.75rem; box-shadow: 0 18px 50px rgba(20,40,30,.08); }
  .n-rc-title { font-size: 1.4rem; font-weight: 800; margin-bottom: .35rem; }
  .n-rc-intro { color: var(--n-muted, #6c757d); font-size: .95rem; margin-bottom: 1.25rem; }
  .n-rc-code input { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: .12em; text-align: center; direction: ltr; font-size: 1.15rem; }
</style>
</head>
<body class="bg-light">
<main class="n-rc-wrap">
  <div class="n-rc-brand">
    <img src="/assets/img/hadaba-logo.png" alt="">
    <div>
      <div class="fw-bold"><?= e($schoolName) ?></div>
      <div class="small text-muted"><?= e(__('auth.login.system_subtitle')) ?></div>
    </div>
  </div>

  <div class="n-rc-card">
    <h1 class="n-rc-title"><?= e($stage === 'password' ? __('recovery.code.new_password') : __('recovery.code.title')) ?></h1>
    <p class="n-rc-intro">
      <?= e($stage === 'password'
          ? __('recovery.code.new_password_intro', ['username' => $username])
          : __('recovery.code.intro')) ?>
    </p>

    <?php if ($error !== null): ?>
      <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($stage === 'code'): ?>
      <form method="post" action="/recover/code">
        <?= CsrfMiddleware::field() ?>
        <div class="mb-3 n-rc-code">
          <label class="form-label" for="code"><?= e(__('recovery.code.label')) ?></label>
          <input type="text" class="form-control form-control-lg" id="code" name="code" autocomplete="one-time-code" required autofocus placeholder="NZC-XXXX-XXXX-XXXX-XXXX">
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-100"><?= e(__('recovery.code.submit')) ?></button>
      </form>
    <?php else: ?>
      <form method="post" action="/recover/code/reset">
        <?= CsrfMiddleware::field() ?>
        <div class="mb-3">
          <label class="form-label" for="password"><?= e(__('recovery.code.password')) ?></label>
          <input type="password" class="form-control form-control-lg" id="password" name="password" autocomplete="new-password" required>
        </div>
        <div class="mb-3">
          <label class="form-label" for="password_confirm"><?= e(__('recovery.code.password_confirm')) ?></label>
          <input type="password" class="form-control form-control-lg" id="password_confirm" name="password_confirm" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-100"><?= e(__('recovery.code.save')) ?></button>
      </form>
    <?php endif; ?>

    <div class="text-center mt-3">
      <a href="/login" class="small"><?= e(__('recovery.code.back_login')) ?></a>
      <span class="text-muted small mx-2">·</span>
      <a href="/recover/request" class="small"><?= e(__('auth.login.access_help')) ?></a>
    </div>
  </div>
</main>
</body>
</html>
