<?php

declare(strict_types=1);

use NizamRecovery\UI\View;

/** @var ?\NizamRecovery\Support\Config $config */
$supportPhone = $config?->string('support.phone', '') ?? '';
$supportEmail = $config?->string('support.email', '') ?? '';
$siteCode = $config?->string('site_code', '') ?? '';
?>
<nav class="crumbs" aria-label="<?= View::e(__rc('common.back')) ?>">
  <a href="/"><?= View::icon('arrow') ?><span><?= View::e(__rc('common.back')) ?></span></a>
</nav>

<section class="hero hero-compact">
  <h1><?= View::e(__rc('help.title')) ?></h1>
  <p class="lead"><?= View::e(__rc('help.lead')) ?></p>
</section>

<div class="help-grid">
  <section class="panel">
    <h2><?= View::icon('key') ?> <?= View::e(__rc('help.lost_title')) ?></h2>
    <ol class="steps-list">
      <li><?= View::e(__rc('help.lost_1')) ?></li>
      <li><?= View::e(__rc('help.lost_2')) ?></li>
      <li><?= View::e(__rc('help.lost_3')) ?></li>
      <li><?= View::e(__rc('help.lost_4')) ?></li>
    </ol>
  </section>

  <section class="panel">
    <h2><?= View::icon('server-off') ?> <?= View::e(__rc('help.fallback_title')) ?></h2>
    <p><?= View::e(__rc('help.fallback_1')) ?></p>
    <p class="muted"><?= View::e(__rc('help.fallback_2')) ?></p>
  </section>

  <section class="panel">
    <h2><?= View::icon('phone') ?> <?= View::e(__rc('help.contact_title')) ?></h2>
    <?php if ($supportPhone === '' && $supportEmail === '' && $siteCode === ''): ?>
      <p class="muted"><?= View::e(__rc('help.contact_none')) ?></p>
    <?php else: ?>
      <dl class="detail-list">
        <?php if ($supportPhone !== ''): ?>
          <div><dt><?= View::e(__rc('help.contact_phone')) ?></dt><dd><bdi dir="ltr"><?= View::e($supportPhone) ?></bdi></dd></div>
        <?php endif; ?>
        <?php if ($supportEmail !== ''): ?>
          <div><dt><?= View::e(__rc('help.contact_email')) ?></dt><dd><bdi dir="ltr"><?= View::e($supportEmail) ?></bdi></dd></div>
        <?php endif; ?>
        <?php if ($siteCode !== ''): ?>
          <div><dt><?= View::e(__rc('help.site_code')) ?></dt><dd><bdi dir="ltr"><?= View::e($siteCode) ?></bdi></dd></div>
        <?php endif; ?>
      </dl>
    <?php endif; ?>
  </section>

  <section class="panel panel-warn">
    <h2><?= View::icon('shield') ?> <?= View::e(__rc('help.never_title')) ?></h2>
    <ul class="plain-list">
      <li><?= View::e(__rc('help.never_1')) ?></li>
      <li><?= View::e(__rc('help.never_2')) ?></li>
      <li><?= View::e(__rc('help.never_3')) ?></li>
    </ul>
  </section>
</div>

<p class="center actions">
  <a class="btn btn-primary" href="/"><?= View::icon('home') ?><span><?= View::e(__rc('common.back')) ?></span></a>
</p>
