<?php

declare(strict_types=1);

use NizamRecovery\Support\Lang;
use NizamRecovery\Support\Http;
use NizamRecovery\UI\View;

/** @var string $op */
/** @var ?\NizamRecovery\Support\Config $config */
/** @var ?string $notice */
$opLabels = [
    'username' => 'opt.username.title',
    'password' => 'opt.password.title',
    'both' => 'opt.both.title',
];
$supportPhone = $config?->string('support.phone', '') ?? '';
?>
<nav class="crumbs" aria-label="<?= View::e(__rc('common.back')) ?>">
  <a href="/"><?= View::icon('arrow') ?><span><?= View::e(__rc('common.back')) ?></span></a>
</nav>

<ol class="steps" aria-label="<?= View::e(__rc('common.step')) ?>">
  <li class="step is-current"><span class="step-dot">1</span><span><?= View::e(__rc('code.title')) ?></span></li>
  <?php if ($op !== 'username'): ?>
    <li class="step"><span class="step-dot">2</span><span><?= View::e(__rc('password.title')) ?></span></li>
    <li class="step"><span class="step-dot">3</span><span><?= View::e(__rc('success.title')) ?></span></li>
  <?php else: ?>
    <li class="step"><span class="step-dot">2</span><span><?= View::e(__rc('verified.title_username')) ?></span></li>
  <?php endif; ?>
</ol>

<section class="panel panel-narrow">
  <header class="panel-head">
    <p class="chip"><?= View::e(__rc('common.step')) ?> 1</p>
    <h1><?= View::e(__rc('code.title')) ?></h1>
    <p class="lead"><?= View::e(__rc('code.lead')) ?></p>
  </header>

  <p class="op-badge">
    <span><?= View::e(__rc('code.op_label')) ?>:</span>
    <strong><?= View::e(__rc($opLabels[$op] ?? 'opt.password.title')) ?></strong>
  </p>

  <?php if (!empty($notice)): ?>
    <div class="alert alert-warn" role="alert">
      <?= View::icon('clock') ?>
      <p><?= View::e($notice) ?></p>
    </div>
  <?php endif; ?>

  <form method="post" action="/verify" class="form" autocomplete="off">
    <input type="hidden" name="_token" value="<?= View::e(Http::csrf()) ?>">
    <input type="hidden" name="op" value="<?= View::e($op) ?>">

    <div class="field">
      <label for="code"><?= View::e(__rc('code.label')) ?></label>
      <input
        id="code"
        name="code"
        class="input input-code"
        type="text"
        dir="ltr"
        lang="en"
        inputmode="text"
        autocomplete="off"
        autocapitalize="characters"
        spellcheck="false"
        maxlength="64"
        placeholder="<?= View::e(__rc('code.placeholder')) ?>"
        aria-describedby="code-hint"
        required
        <?= !empty($autofocus) ? 'autofocus' : '' ?>
      >
      <p id="code-hint" class="hint"><?= View::e(__rc('code.hint')) ?></p>
    </div>

    <button type="submit" class="btn btn-primary btn-block">
      <?= View::icon('shield') ?><span><?= View::e(__rc('code.submit')) ?></span>
    </button>
  </form>

  <div class="panel-foot">
    <p class="muted small"><?= View::e(__rc('code.security_note')) ?></p>
    <p class="muted small"><?= View::e(__rc('code.attempts')) ?></p>
    <p class="small">
      <?= View::e(__rc('code.lost')) ?>
      <a href="/help"><?= View::e(__rc('common.help')) ?></a>
      <?php if ($supportPhone !== ''): ?>
        <span aria-hidden="true">·</span> <bdi dir="ltr"><?= View::e($supportPhone) ?></bdi>
      <?php endif; ?>
    </p>
  </div>
</section>
