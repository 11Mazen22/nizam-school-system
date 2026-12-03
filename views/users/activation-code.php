<?php
/**
 * A one-time activation or recovery code, shown once after an administrator
 * issues it.
 *
 * The administrator hands this code to the account holder offline. The holder
 * enters it at /activate and chooses their own password. The code is not a
 * password, it is single-use, it expires, and it cannot be displayed again.
 *
 * @var string $code
 * @var string $code_prefix
 * @var string $purpose   'activation' or 'recovery'
 * @var string $username
 * @var string $full_name
 * @var string $expires_at
 * @var string $backUrl
 * @var string $backLabel
 */
use App\Repositories\SchoolRepository;

$school = (new SchoolRepository())->full();
$schoolName = $school === null
    ? __('app.name')
    : (currentLocale() === 'ar' ? $school['name_ar'] : $school['name']);
$logoUrl = !empty($school['logo_path']) ? '/logo' : '/assets/img/hadaba-logo.png';
$isActivation = $purpose === 'activation';
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e(__('users.code_title')) ?> - <?= e($schoolName) ?></title>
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
  .n-tp-wrap { width: min(620px, 100%); margin: 0 auto; padding: 1.5rem 1rem 3rem; }
  .n-tp-brand { display: flex; align-items: center; gap: .75rem; margin-bottom: 1.25rem; }
  .n-tp-brand img { width: 46px; height: 46px; object-fit: contain; border-radius: 12px; background: #fff; padding: 3px; }
  .n-tp-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 20px; padding: 1.5rem; box-shadow: 0 12px 40px rgba(15, 23, 42, .06); }
  .n-tp-title { font-size: 1.4rem; font-weight: 800; margin: .25rem 0 .5rem; }
  .n-tp-secret { border: 1px solid #c4b5fd; background: #faf5ff; border-radius: 14px; padding: 1rem; margin: 1rem 0; text-align: center; }
  .n-tp-secret code { font-size: 1.25rem; font-weight: 800; letter-spacing: .06em; direction: ltr; unicode-bidi: isolate; word-break: break-all; }
  .n-tp-meta { display: grid; grid-template-columns: 42mm 1fr; gap: .35rem .75rem; font-size: .92rem; }
  .n-tp-meta dt { color: #64748b; font-weight: 500; }
  .n-tp-meta dd { margin: 0; font-weight: 700; }
  @media (max-width: 575.98px) { .n-tp-card { padding: 1.1rem; } .n-tp-meta { grid-template-columns: 1fr; gap: 0; } .n-tp-meta dd { margin-bottom: .5rem; } }
  @media print { .no-print { display: none !important; } body { background: #fff; } .n-tp-card { box-shadow: none; border: 0; padding: 0; } @page { size: A4; margin: 16mm; } }
</style>
</head>
<body class="n-auth-body">
  <div class="n-tp-wrap">
    <header class="n-tp-brand">
      <img src="<?= e($logoUrl) ?>" alt="">
      <div>
        <div class="fw-bold"><?= e($schoolName) ?></div>
        <div class="small text-muted"><?= e(__('users.code_brand_sub')) ?></div>
      </div>
    </header>

    <main class="n-tp-card">
      <div class="alert alert-warning" role="status">
        <?= e($isActivation ? __('users.code_activation_note') : __('users.code_recovery_note')) ?>
      </div>

      <h1 class="n-tp-title"><?= e($isActivation ? __('users.code_activation_title') : __('users.code_recovery_title')) ?></h1>
      <p class="text-muted"><?= e(__('users.code_intro')) ?></p>

      <dl class="n-tp-meta">
        <dt><?= e(__('users.full_name')) ?></dt>
        <dd><?= e($full_name) ?></dd>
        <dt><?= e(__('users.username')) ?></dt>
        <dd dir="ltr"><?= e($username) ?></dd>
      </dl>

      <div class="n-tp-secret">
        <div class="small text-muted mb-1"><?= e(__('users.code_label')) ?></div>
        <code><?= e($code) ?></code>
      </div>

      <p class="small text-muted mb-2">
        <?= e(__('users.code_expires', ['time' => $expires_at])) ?>
      </p>
      <p class="small text-muted mb-0"><?= e(__('users.code_steps')) ?></p>

      <div class="d-flex flex-wrap gap-2 no-print mt-3">
        <button type="button" class="btn btn-primary" data-print-temp>
          <?= icon('printer', 'n-icon-sm') ?>
          <span><?= e(__('users.temp_password_print')) ?></span>
        </button>
        <button type="button" class="btn btn-outline-success n-copy-inline"
                data-copy-text="<?= e($code) ?>"
                data-copy-label="<?= e(__('app.copy')) ?>"
                data-copied-label="<?= e(__('app.copied')) ?>">
          <?= icon('copy', 'n-icon-sm') ?>
          <span><?= e(__('app.copy')) ?></span>
        </button>
        <a href="<?= e($backUrl) ?>" class="btn btn-outline-secondary"><?= e($backLabel) ?></a>
      </div>

      <p class="small text-muted mt-3 mb-0"><?= e(__('users.code_once')) ?></p>
    </main>
  </div>

  <script src="<?= e(assetUrl('/assets/js/recovery-card.js')) ?>"></script>
  <script src="<?= e(assetUrl('/assets/js/app.js')) ?>"></script>
</body>
</html>
