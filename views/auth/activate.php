<?php
/**
 * First-time activation.
 *
 * A new account is provisioned from the school's own person record and gets
 * a single-use code. The holder enters the code here, then chooses their own
 * password. No e-mail is involved, so the same screen works offline.
 *
 * @var string      $stage   'code' or 'password'
 * @var string|null $error
 * @var string      $username
 * @var string      $fullName
 */
use App\Middleware\CsrfMiddleware;
use App\Repositories\SchoolRepository;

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
<title><?= e(__('auth.activate.title')) ?> - <?= e($schoolName) ?></title>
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
  .n-act-wrap { width: min(560px, 100%); margin: 0 auto; padding: 1.5rem 1rem 3rem; }
  .n-act-brand { display: flex; align-items: center; gap: .75rem; margin-bottom: 1.25rem; }
  .n-act-brand img { width: 46px; height: 46px; object-fit: contain; border-radius: 12px; background: #fff; padding: 3px; }
  .n-act-brand-name { font-weight: 700; line-height: 1.2; }
  .n-act-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 20px; padding: 1.5rem; box-shadow: 0 12px 40px rgba(15, 23, 42, .06); }
  .n-act-title { font-size: 1.45rem; font-weight: 800; margin: .25rem 0 .5rem; }
  .n-act-intro { color: #475569; margin-bottom: 1.25rem; }
  .n-act-help { font-size: .82rem; color: #94a3b8; }
  .n-act-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: .12em; text-transform: uppercase; direction: ltr; }
  .n-act-person { border: 1px solid #c4b5fd; background: #faf5ff; border-radius: 14px; padding: .85rem 1rem; margin-bottom: 1rem; }
  @media (max-width: 575.98px) { .n-act-card { padding: 1.1rem; } }
</style>
</head>
<body class="n-auth-body">
  <div class="n-act-wrap">
    <header class="n-act-brand">
      <img src="<?= e($logoUrl) ?>" alt="">
      <div>
        <div class="n-act-brand-name"><?= e($schoolName) ?></div>
        <div class="small text-muted"><?= e(__('auth.activate.brand_sub')) ?></div>
      </div>
    </header>

    <main class="n-act-card">
      <h1 class="n-act-title"><?= e(__('auth.activate.title')) ?></h1>

      <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <?php if ($stage === 'code'): ?>
        <p class="n-act-intro"><?= e(__('auth.activate.intro')) ?></p>

        <form method="post" action="/activate" novalidate>
          <?= CsrfMiddleware::field() ?>

          <div class="mb-3">
            <label class="form-label" for="code"><?= e(__('auth.activate.code')) ?></label>
            <input type="text" class="form-control n-act-code" id="code" name="code"
                   inputmode="text" autocomplete="one-time-code" autocapitalize="characters"
                   spellcheck="false" maxlength="64" required autofocus
                   aria-describedby="code-help" placeholder="NZA-XXXX-XXXX-XXXX-XXXX-XXXX">
            <div class="n-act-help mt-1" id="code-help"><?= e(__('auth.activate.code_help')) ?></div>
          </div>

          <button type="submit" class="btn btn-primary w-100">
            <?= icon('shield', 'n-icon-sm') ?>
            <span><?= e(__('auth.activate.continue')) ?></span>
          </button>
        </form>
      <?php else: ?>
        <p class="n-act-intro"><?= e(__('auth.activate.password_intro')) ?></p>

        <div class="n-act-person">
          <div class="small text-muted"><?= e(__('users.full_name')) ?></div>
          <div class="fw-bold"><?= e($fullName) ?></div>
          <div class="small text-muted mt-1"><?= e(__('users.username')) ?></div>
          <div class="fw-bold" dir="ltr"><?= e($username) ?></div>
        </div>

        <form method="post" action="/activate/password" novalidate>
          <?= CsrfMiddleware::field() ?>

          <div class="mb-3">
            <label class="form-label" for="password"><?= e(__('password.new')) ?></label>
            <input type="password" class="form-control" id="password" name="password"
                   minlength="12" maxlength="200" autocomplete="new-password" required
                   aria-describedby="password-help">
            <div class="n-act-help mt-1" id="password-help"><?= e(__('password.help.minimum', ['min' => 12])) ?></div>
          </div>

          <div class="mb-3">
            <label class="form-label" for="password_confirm"><?= e(__('password.confirm')) ?></label>
            <input type="password" class="form-control" id="password_confirm" name="password_confirm"
                   minlength="12" maxlength="200" autocomplete="new-password" required>
          </div>

          <button type="submit" class="btn btn-primary w-100">
            <?= icon('lock', 'n-icon-sm') ?>
            <span><?= e(__('auth.activate.finish')) ?></span>
          </button>
        </form>
      <?php endif; ?>

      <form method="post" action="/activate/cancel" class="text-center mt-3">
        <?= CsrfMiddleware::field() ?>
        <button type="submit" class="btn btn-link btn-sm text-muted"><?= e(__('auth.activate.cancel')) ?></button>
      </form>
    </main>
  </div>
</body>
</html>
