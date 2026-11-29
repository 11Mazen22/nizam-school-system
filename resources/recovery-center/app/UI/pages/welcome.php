<?php

declare(strict_types=1);

use NizamRecovery\Support\Lang;
use NizamRecovery\UI\View;

/** @var ?\NizamRecovery\Support\Config $config */
$supportPhone = $config?->string('support.phone', '') ?? '';
?>
<section class="hero">
  <p class="eyebrow"><span class="dot" aria-hidden="true"></span><?= View::e(__rc('app.local')) ?></p>
  <h1><?= View::e(__rc('welcome.title')) ?></h1>
  <p class="lead"><?= View::e(__rc('welcome.lead')) ?></p>
</section>

<section aria-labelledby="choose-heading" class="choice-section">
  <h2 id="choose-heading" class="section-title"><?= View::e(__rc('welcome.choose')) ?></h2>

  <div class="choice-grid">
    <a class="choice" href="/recover?op=username">
      <span class="choice-icon" aria-hidden="true"><?= View::icon('user') ?></span>
      <span class="choice-body">
        <strong><?= View::e(__rc('opt.username.title')) ?></strong>
        <span><?= View::e(__rc('opt.username.desc')) ?></span>
      </span>
      <span class="choice-go" aria-hidden="true"><?= View::icon('chevron') ?></span>
    </a>

    <a class="choice" href="/recover?op=password">
      <span class="choice-icon" aria-hidden="true"><?= View::icon('lock') ?></span>
      <span class="choice-body">
        <strong><?= View::e(__rc('opt.password.title')) ?></strong>
        <span><?= View::e(__rc('opt.password.desc')) ?></span>
      </span>
      <span class="choice-go" aria-hidden="true"><?= View::icon('chevron') ?></span>
    </a>

    <a class="choice" href="/recover?op=both">
      <span class="choice-icon" aria-hidden="true"><?= View::icon('key') ?></span>
      <span class="choice-body">
        <strong><?= View::e(__rc('opt.both.title')) ?></strong>
        <span><?= View::e(__rc('opt.both.desc')) ?></span>
      </span>
      <span class="choice-go" aria-hidden="true"><?= View::icon('chevron') ?></span>
    </a>
  </div>
</section>

<aside class="notice">
  <span class="notice-icon" aria-hidden="true"><?= View::icon('shield') ?></span>
  <p><?= View::e(__rc('welcome.notice')) ?></p>
</aside>

<p class="help-line">
  <?= View::e(__rc('welcome.need_help')) ?>
  <a href="/help"><?= View::e(__rc('welcome.help_link')) ?></a>
  <?php if ($supportPhone !== ''): ?>
    <span class="help-line-sep" aria-hidden="true">·</span>
    <bdi dir="ltr"><?= View::e($supportPhone) ?></bdi>
  <?php endif; ?>
</p>
