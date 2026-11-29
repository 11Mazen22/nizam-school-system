<?php

declare(strict_types=1);

use NizamRecovery\Support\Lang;
use NizamRecovery\UI\View;

/** @var string $content */
/** @var string $title */
/** @var ?\NizamRecovery\Support\Config $config */
/** @var string $bodyClass */
$dir = Lang::dir();
$lang = Lang::locale();
$siteCode = $config?->string('site_code', '') ?? '';
$schoolName = $config?->string('school_name', '') ?? '';
$schoolName = $schoolName !== '' ? $schoolName : __rc('app.school');
$supportPhone = $config?->string('support.phone', '') ?? '';
$supportEmail = $config?->string('support.email', '') ?? '';
?>
<!doctype html>
<html lang="<?= View::e($lang) ?>" dir="<?= View::e($dir) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow, noarchive">
  <meta name="referrer" content="no-referrer">
  <meta name="color-scheme" content="light">
  <title><?= View::e($title) ?> — <?= View::e(__rc('app.name')) ?></title>
  <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= View::e(View::asset('app.css')) ?>">
</head>
<body class="<?= View::e($bodyClass) ?>" data-copied="<?= View::e(__rc('common.copied')) ?>">
<a class="skip-link" href="#main"><?= View::e(__rc('common.skip')) ?></a>

<header class="topbar">
  <a class="brand" href="/" aria-label="<?= View::e(__rc('app.name')) ?>">
    <span class="brand-mark" aria-hidden="true"><?= View::icon('shield') ?></span>
    <span class="brand-text">
      <strong><?= View::e(__rc('app.name')) ?></strong>
      <span><?= View::e($schoolName) ?><?= $siteCode !== '' ? ' · ' . View::e($siteCode) : '' ?></span>
    </span>
  </a>
  <nav class="topnav" aria-label="<?= View::e(__rc('common.help')) ?>">
    <a class="topnav-link" href="/help"><?= View::icon('help') ?><span><?= View::e(__rc('common.help')) ?></span></a>
    <a class="topnav-link" href="<?= View::e(View::url('/', ['lang' => $lang === 'ar' ? 'en' : 'ar'])) ?>"
       hreflang="<?= $lang === 'ar' ? 'en' : 'ar' ?>" lang="<?= $lang === 'ar' ? 'en' : 'ar' ?>">
      <?= View::icon('globe') ?><span><?= View::e(__rc('common.language')) ?></span>
    </a>
  </nav>
</header>

<main id="main" class="wrap">
  <?= $content ?>
</main>

<footer class="footer">
  <p class="footer-line">
    <span><?= View::icon('shield') ?> <?= View::e(__rc('footer.local')) ?></span>
    <span><?= View::e(__rc('footer.no_data')) ?></span>
    <span><?= View::e(__rc('footer.version')) ?> <?= View::e(RC_VERSION) ?></span>
  </p>
  <?php if ($supportPhone !== '' || $supportEmail !== ''): ?>
    <p class="footer-line footer-support">
      <?php if ($supportPhone !== ''): ?><span><?= View::icon('phone') ?> <bdi dir="ltr"><?= View::e($supportPhone) ?></bdi></span><?php endif; ?>
      <?php if ($supportEmail !== ''): ?><span><?= View::icon('mail') ?> <bdi dir="ltr"><?= View::e($supportEmail) ?></bdi></span><?php endif; ?>
    </p>
  <?php endif; ?>
</footer>

<script src="<?= View::e(View::asset('app.js')) ?>" defer></script>
</body>
</html>
