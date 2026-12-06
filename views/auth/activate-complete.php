<?php
/**
 * Activation complete. The account holder has chosen their own password; the
 * school never saw it. Send them to sign in.
 *
 * @var string $username
 * @var string $fullName
 * @var list<string>|null $codes
 */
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
<title><?= e(__('auth.activate.complete_title')) ?> - <?= e($schoolName) ?></title>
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
  .n-act-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 20px; padding: 1.5rem; box-shadow: 0 12px 40px rgba(15, 23, 42, .06); text-align: center; }
  .n-act-icon { width: 64px; height: 64px; margin: 0 auto 1rem; border-radius: 50%; display: grid; place-items: center; background: #dcfce7; color: #15803d; }
  .n-act-title { font-size: 1.45rem; font-weight: 800; margin: .25rem 0 .5rem; }
  .n-act-intro { color: #475569; margin-bottom: 1.25rem; }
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
      <div class="n-act-icon"><?= icon('check', 'n-icon-lg') ?></div>
      <h1 class="n-act-title"><?= e(__('auth.activate.complete_title')) ?></h1>
      <p class="n-act-intro"><?= e(__('auth.activate.complete_intro', ['name' => $fullName])) ?></p>

      <?php if (!empty($codes)): ?>
        <div class="mt-4 text-start">
          <?php $generatedAt = date('Y-m-d H:i'); require dirname(__DIR__) . '/partials/recovery-codes.php'; ?>
        </div>
      <?php endif; ?>
      <a href="/login" class="btn btn-primary w-100">
        <?= icon('check', 'n-icon-sm') ?>
        <span><?= e(__('auth.activate.go_to_login')) ?></span>
      </a>
    </main>
  </div>
  <script src="<?= e(assetUrl('/assets/js/app.js')) ?>"></script>
  <script src="<?= e(assetUrl('/assets/js/recovery-card.js')) ?>"></script>
</body>
</html>
