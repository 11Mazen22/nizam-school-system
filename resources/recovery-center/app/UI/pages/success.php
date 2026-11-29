<?php

declare(strict_types=1);

use NizamRecovery\Support\Http;
use NizamRecovery\UI\View;

/** @var array{key:string,username:string,full_name:string,printed_at:string} $delivery */
/** @var ?\NizamRecovery\Support\Config $config */
$siteCode = $config?->string('site_code', '') ?? '';
$supportPhone = $config?->string('support.phone', '') ?? '';
$supportEmail = $config?->string('support.email', '') ?? '';
?>
<ol class="steps" aria-label="<?= View::e(__rc('common.step')) ?>">
  <li class="step is-done"><span class="step-dot"><?= View::icon('check') ?></span><span><?= View::e(__rc('code.title')) ?></span></li>
  <li class="step is-done"><span class="step-dot"><?= View::icon('check') ?></span><span><?= View::e(__rc('password.title')) ?></span></li>
  <li class="step is-current"><span class="step-dot">3</span><span><?= View::e(__rc('success.title')) ?></span></li>
</ol>

<section class="panel panel-success">
  <header class="panel-head center">
    <span class="result-icon result-icon-lg" aria-hidden="true"><?= View::icon('check-circle') ?></span>
    <h1><?= View::e(__rc('success.title')) ?></h1>
    <p class="lead"><?= View::e(__rc('success.lead')) ?></p>
  </header>

  <div class="account-strip">
    <span><?= View::e(__rc('success.account')) ?>:</span>
    <strong dir="ltr"><?= View::e($delivery['username']) ?></strong>
    <span aria-hidden="true">·</span>
    <span><?= View::e($delivery['full_name']) ?></span>
  </div>

  <div class="key-card">
    <div class="key-card-head">
      <span class="key-card-title"><?= View::e(__rc('success.new_key_label')) ?></span>
      <span class="badge-ink"><?= View::e(__rc('app.local')) ?></span>
    </div>
    <code class="key-value" id="rc-key" dir="ltr"><?= View::e($delivery['key']) ?></code>
    <div class="key-actions">
      <button type="button" class="btn btn-primary" data-print>
        <?= View::icon('printer') ?><span><?= View::e(__rc('success.print')) ?></span>
      </button>
      <button type="button" class="btn btn-quiet" data-copy="<?= View::e($delivery['key']) ?>">
        <?= View::icon('copy') ?><span><?= View::e(__rc('common.copy')) ?></span>
      </button>
    </div>
    <p class="key-warning"><?= View::icon('alert') ?> <strong><?= View::e(__rc('success.save_now')) ?></strong></p>
  </div>

  <div class="alert alert-info">
    <?= View::icon('shield') ?>
    <p><?= View::e(__rc('success.sessions')) ?></p>
  </div>

  <form method="post" action="/done/ack" class="form actions actions-stack">
    <input type="hidden" name="_token" value="<?= View::e(Http::csrf()) ?>">
    <button type="submit" class="btn btn-primary btn-block">
      <?= View::icon('check') ?><span><?= View::e(__rc('success.saved')) ?></span>
    </button>
    <?php if ($loginUrl = $config?->string('app.login_url', '')): ?>
      <a class="btn btn-quiet btn-block" href="<?= View::e($loginUrl) ?>"><?= View::e(__rc('success.to_login')) ?></a>
    <?php endif; ?>
  </form>

  <p class="muted small center"><?= View::e(__rc('success.keep')) ?></p>
</section>

<!-- The printable card. Hidden on screen; the print button shows only this. -->
<section class="print-sheet" aria-hidden="true">
  <div class="print-card">
    <div class="print-card-top">
      <div>
        <p class="print-kicker"><?= View::e(__rc('app.name')) ?></p>
        <h2><?= View::e(__rc('success.new_key_label')) ?></h2>
      </div>
      <div class="print-mark" aria-hidden="true"><?= View::icon('shield') ?></div>
    </div>

    <dl class="print-grid">
      <div><dt><?= View::e(__rc('success.account')) ?></dt><dd dir="ltr"><?= View::e($delivery['username']) ?></dd></div>
      <div><dt><?= View::e(__rc('verified.account_label')) ?></dt><dd><?= View::e($delivery['full_name']) ?></dd></div>
      <?php if ($siteCode !== ''): ?>
        <div><dt><?= View::e(__rc('help.site_code')) ?></dt><dd dir="ltr"><?= View::e($siteCode) ?></dd></div>
      <?php endif; ?>
      <div><dt><?= View::e(__rc('footer.version')) ?></dt><dd><?= View::e($delivery['printed_at']) ?></dd></div>
    </dl>

    <div class="print-key">
      <span><?= View::e(__rc('code.label')) ?></span>
      <code dir="ltr"><?= View::e($delivery['key']) ?></code>
    </div>

    <p class="print-note"><?= View::e(__rc('success.keep')) ?></p>
    <p class="print-foot">
      <?= View::e(__rc('success.card_footer')) ?>
      <?php if ($supportPhone !== ''): ?> · <bdi dir="ltr"><?= View::e($supportPhone) ?></bdi><?php endif; ?>
      <?php if ($supportEmail !== ''): ?> · <bdi dir="ltr"><?= View::e($supportEmail) ?></bdi><?php endif; ?>
    </p>
  </div>
</section>
