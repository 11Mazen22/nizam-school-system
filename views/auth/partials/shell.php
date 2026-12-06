<?php
/**
 * Shared NIZAM authentication frame: identity rail + frosted card.
 *
 * Every caller captures its card body into $nzBody and requires this file
 * inside the same scope, so the card keeps one visual grammar across sign-in,
 * forgot-password and reset-password.
 *
 * @var string      $nzTitle    document title
 * @var string      $nzEyebrow  small uppercase label above the heading
 * @var string      $nzHeading  card heading
 * @var string      $nzSub      card subtitle (plain text)
 * @var string      $nzBody     card body HTML (already escaped by the caller)
 * @var string|null $nzCardClass extra card classes, e.g. "nz-card-wide"
 */
use App\Repositories\SchoolRepository;

$school = (new SchoolRepository())->full();
$schoolName = $school === null
    ? __('app.name')
    : (currentLocale() === 'ar' ? $school['name_ar'] : $school['name']);
$logoUrl = !empty($school['logo_path']) ? '/logo' : '/assets/img/hadaba-logo.png';
$nzCardClass ??= '';
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0b4f40">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/png" href="/assets/img/favicon-32.png">
<link rel="apple-touch-icon" href="/assets/img/favicon-180.png">
<link rel="manifest" href="/manifest.json">
<title><?= e($nzTitle) ?> — <?= e($schoolName) ?></title>
<?php if (currentDirection() === 'rtl'): ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.rtl.min.css">
<?php else: ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.min.css">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/theme.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/auth.css')) ?>">
</head>
<body class="nz-auth">
<main class="nz-auth-shell">

  <aside class="nz-auth-aside">
    <div class="nz-brand">
      <div class="nz-brand-mark"><img src="<?= e($logoUrl) ?>" alt=""></div>
      <div>
        <div class="nz-brand-name"><?= e($schoolName) ?></div>
        <div class="nz-brand-sub"><?= e(__('auth.nz.suite')) ?></div>
      </div>
    </div>

    <div class="nz-auth-aside-mid">
      <span class="nz-kicker"><i></i><?= e(__('auth.nz.kicker')) ?></span>
      <h1 class="nz-headline">
        <?= e(__('auth.nz.headline')) ?>
        <span class="nz-headline-gold"><?= e(__('auth.nz.headline_accent')) ?></span>
      </h1>
      <p class="nz-lede"><?= e(__('auth.login.tagline_description')) ?></p>
    </div>

    <ul class="nz-points">
      <li>
        <div class="nz-point-icon"><?= icon('users') ?></div>
        <div>
          <strong><?= e(__('auth.login.feature1_title')) ?></strong>
          <span><?= e(__('auth.login.feature1')) ?></span>
        </div>
      </li>
      <li>
        <div class="nz-point-icon"><?= icon('shield-check') ?></div>
        <div>
          <strong><?= e(__('auth.nz.point_security_title')) ?></strong>
          <span><?= e(__('auth.nz.point_security_body')) ?></span>
        </div>
      </li>
      <li>
        <div class="nz-point-icon"><?= icon('layers') ?></div>
        <div>
          <strong><?= e(__('auth.nz.point_offline_title')) ?></strong>
          <span><?= e(__('auth.nz.point_offline_body')) ?></span>
        </div>
      </li>
    </ul>

    <div class="nz-aside-foot">
      <span>NIZAM · <?= e((string) date('Y')) ?></span>
      <span><?= e(__('auth.nz.aside_foot')) ?></span>
    </div>
  </aside>

  <section class="nz-auth-panel">
    <div class="nz-topbar">
      <div class="nz-topbar-brand">
        <img src="<?= e($logoUrl) ?>" alt="">
        <span><?= e(__('auth.login.system_subtitle')) ?></span>
      </div>
      <div class="nz-lang" role="group" aria-label="<?= e(__('nav.language')) ?>">
        <a class="<?= currentLocale() === 'ar' ? 'is-active' : '' ?>" href="/lang?to=ar" hreflang="ar">عربي</a>
        <a class="<?= currentLocale() === 'en' ? 'is-active' : '' ?>" href="/lang?to=en" hreflang="en">English</a>
      </div>
    </div>

    <div class="nz-card <?= e($nzCardClass) ?>">
      <div class="nz-eyebrow"><?= e($nzEyebrow) ?></div>
      <h2 class="nz-title"><?= e($nzHeading) ?></h2>
      <p class="nz-sub"><?= e($nzSub) ?></p>
      <?= $nzBody ?>
    </div>

    <div class="nz-panel-foot">
      <?= icon('shield-check', 'n-icon-sm') ?>
      <span><?= e(__('auth.login.secure_connection')) ?></span>
    </div>
  </section>

</main>
<script src="<?= e(assetUrl('/assets/js/auth.js')) ?>"></script>
</body>
</html>
