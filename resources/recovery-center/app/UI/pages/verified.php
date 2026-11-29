<?php

declare(strict_types=1);

use NizamRecovery\Support\Http;
use NizamRecovery\UI\View;

/** @var array{username:string,full_name:string,role_code:string} $account */
/** @var string $op */
/** @var ?string $error */
$username = $account['username'];
$fullName = $account['full_name'];
?>
<nav class="crumbs" aria-label="<?= View::e(__rc('common.back')) ?>">
  <a href="/recover?op=<?= View::e($op) ?>"><?= View::icon('arrow') ?><span><?= View::e(__rc('common.back')) ?></span></a>
</nav>

<ol class="steps" aria-label="<?= View::e(__rc('common.step')) ?>">
  <li class="step is-done"><span class="step-dot"><?= View::icon('check') ?></span><span><?= View::e(__rc('code.title')) ?></span></li>
  <li class="step is-current"><span class="step-dot">2</span><span><?= $op === 'username' ? View::e(__rc('verified.title_username')) : View::e(__rc('password.title')) ?></span></li>
  <?php if ($op !== 'username'): ?>
    <li class="step"><span class="step-dot">3</span><span><?= View::e(__rc('success.title')) ?></span></li>
  <?php endif; ?>
</ol>

<?php if ($op === 'username'): ?>
  <section class="panel panel-narrow panel-success">
    <header class="panel-head center">
      <span class="result-icon" aria-hidden="true"><?= View::icon('user') ?></span>
      <h1><?= View::e(__rc('verified.title_username')) ?></h1>
      <p class="lead"><?= View::e(__rc('verified.username_note')) ?></p>
    </header>

    <div class="result-box">
      <span class="result-label"><?= View::e(__rc('verified.username_label')) ?></span>
      <strong class="result-value" dir="ltr" data-copy-source><?= View::e($username) ?></strong>
      <button type="button" class="btn btn-quiet btn-sm" data-copy="<?= View::e($username) ?>">
        <?= View::icon('copy') ?><span><?= View::e(__rc('common.copy')) ?></span>
      </button>
    </div>

    <p class="muted small center"><?= View::e(__rc('verified.card_not_consumed')) ?></p>

    <div class="actions actions-stack">
      <?php if ($loginUrl = $config?->string('app.login_url', '')): ?>
        <a class="btn btn-primary btn-block" href="<?= View::e($loginUrl) ?>"><?= View::icon('arrow') ?><span><?= View::e(__rc('verified.to_login')) ?></span></a>
      <?php else: ?>
        <p class="hint center"><?= View::e(__rc('verified.done_lead')) ?></p>
      <?php endif; ?>
      <a class="btn btn-quiet btn-block" href="/"><?= View::e(__rc('verified.another')) ?></a>
    </div>
  </section>
<?php else: ?>
  <section class="panel panel-narrow">
    <header class="panel-head">
      <p class="chip"><?= View::e(__rc('common.step')) ?> 2</p>
      <h1><?= View::e(__rc('password.title')) ?></h1>
      <p class="lead"><?= View::e(__rc('password.lead')) ?></p>
    </header>

    <p class="account-chip">
      <span><?= View::e(__rc('password.account')) ?>:</span>
      <strong dir="ltr"><?= View::e($username) ?></strong>
      <span class="account-chip-sep" aria-hidden="true">·</span>
      <span><?= View::e($fullName) ?></span>
    </p>

    <?php if (!empty($error)): ?>
      <div class="alert alert-error" role="alert" id="form-error">
        <?= View::icon('alert') ?>
        <p><?= View::e(__rc($error)) ?></p>
      </div>
    <?php endif; ?>

    <form method="post" action="/reset" class="form" autocomplete="off">
      <input type="hidden" name="_token" value="<?= View::e(Http::csrf()) ?>">

      <div class="field">
        <label for="password"><?= View::e(__rc('password.new')) ?></label>
        <div class="input-wrap">
          <input id="password" name="password" class="input" type="password" minlength="12" maxlength="200"
                 autocomplete="new-password" spellcheck="false" required
                 <?= !empty($error) ? 'aria-describedby="password-rules form-error"' : 'aria-describedby="password-rules"' ?>
                 <?= empty($error) ? 'autofocus' : '' ?>>
          <button type="button" class="input-action" data-toggle-password="password"
                  aria-controls="password" aria-pressed="false"
                  aria-label="<?= View::e(__rc('password.show')) ?>">
            <?= View::icon('key') ?><span class="visually-hidden"><?= View::e(__rc('password.show')) ?></span>
          </button>
        </div>
      </div>

      <div class="field">
        <label for="password_confirm"><?= View::e(__rc('password.confirm')) ?></label>
        <div class="input-wrap">
          <input id="password_confirm" name="password_confirm" class="input" type="password" minlength="12" maxlength="200"
                 autocomplete="new-password" spellcheck="false" required
                 aria-describedby="password-rules">
          <button type="button" class="input-action" data-toggle-password="password_confirm"
                  aria-controls="password_confirm" aria-pressed="false"
                  aria-label="<?= View::e(__rc('password.show')) ?>">
            <?= View::icon('key') ?><span class="visually-hidden"><?= View::e(__rc('password.show')) ?></span>
          </button>
        </div>
      </div>

      <div class="rules" id="password-rules">
        <strong><?= View::e(__rc('password.rules')) ?></strong>
        <ul>
          <li><?= View::e(__rc('password.rule_length')) ?></li>
          <li><?= View::e(__rc('password.rule_spaces')) ?></li>
          <li><?= View::e(__rc('password.rule_avoid')) ?></li>
        </ul>
      </div>

      <p class="warn-inline"><?= View::icon('alert') ?> <?= View::e(__rc('password.warning')) ?></p>

      <button type="submit" class="btn btn-primary btn-block" data-submitting-label="<?= View::e(__rc('common.continue')) ?>">
        <?= View::icon('lock') ?><span><?= View::e(__rc('password.submit')) ?></span>
      </button>
    </form>
  </section>
<?php endif; ?>
