<?php
/**
 * Sign in.
 *
 * @var string|null $error
 * @var string|null $notice
 * @var string|null $recoveredUsername
 * @var string      $username
 */
use App\Middleware\CsrfMiddleware;

$notice ??= null;
$recoveredUsername ??= null;
$username ??= '';

ob_start();
?>
<?php if ($notice !== null): ?>
  <div class="nz-alert nz-alert-success" role="status">
    <?= icon('check-circle', 'n-icon-lg') ?>
    <span><?= e($notice) ?></span>
    <?php if ($recoveredUsername !== null): ?>
      <button type="button" class="nz-copy-btn" data-nz-copy="<?= e($recoveredUsername) ?>"
              data-copied="<?= e(__('app.copied')) ?>"><?= e(__('app.copy')) ?></button>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php if ($error !== null): ?>
  <div class="nz-alert nz-alert-danger" role="alert">
    <?= icon('alert-circle', 'n-icon-lg') ?>
    <span><?= e($error) ?></span>
  </div>
<?php endif; ?>

<form method="post" action="/login" data-nz-submit>
  <?= CsrfMiddleware::field() ?>

  <div class="nz-field">
    <label class="nz-label" for="username"><?= icon('users', 'n-icon-sm') ?><span><?= e(__('auth.login.username')) ?></span></label>
    <div class="nz-input-wrap">
      <span class="nz-input-icon"><?= icon('users', 'n-icon-sm') ?></span>
      <input type="text" class="nz-input" id="username" name="username"
             placeholder="<?= e(__('auth.login.username_placeholder')) ?>"
             value="<?= e($username) ?>"
             <?= $recoveredUsername === null ? 'autofocus' : '' ?>
             autocomplete="username" autocapitalize="none" spellcheck="false" required>
    </div>
  </div>

  <div class="nz-field">
    <label class="nz-label" for="password"><?= icon('lock', 'n-icon-sm') ?><span><?= e(__('auth.login.password')) ?></span></label>
    <div class="nz-input-wrap">
      <span class="nz-input-icon"><?= icon('lock', 'n-icon-sm') ?></span>
      <input type="password" class="nz-input" id="password" name="password"
             placeholder="<?= e(__('auth.login.password_placeholder')) ?>"
             <?= $recoveredUsername !== null ? 'autofocus' : '' ?>
             autocomplete="current-password" required>
      <button type="button" class="nz-reveal" data-nz-reveal="password"
              aria-label="<?= e(__('auth.nz.show_password')) ?>" aria-pressed="false"><?= icon('eye', 'n-icon-sm') ?></button>
    </div>
  </div>

  <button type="submit" class="nz-submit">
    <span><?= e(__('auth.login.submit')) ?></span>
    <span class="nz-flip"><?= icon('arrow-forward', 'n-icon-sm') ?></span>
  </button>
</form>

<div class="nz-links">
  <div class="nz-link-row">
    <a class="nz-link" href="/forgot-password"><?= icon('mail', 'n-icon-sm') ?><span><?= e(__('auth.login.forgot_password')) ?></span></a>
    <a class="nz-link" href="/activate"><?= icon('shield', 'n-icon-sm') ?><span><?= e(__('auth.login.activate_link')) ?></span></a>
  </div>
  <div class="nz-link-row">
    <a class="nz-link nz-link-quiet" href="/recover/code"><?= icon('lock', 'n-icon-sm') ?><span><?= e(__('auth.nz.recovery_code_link')) ?></span></a>
    <a class="nz-link nz-link-quiet" href="/recover/request"><?= icon('phone', 'n-icon-sm') ?><span><?= e(__('auth.login.access_help')) ?></span></a>
  </div>
  <p class="nz-note"><?= e(__('auth.nz.login_note')) ?></p>
</div>
<?php
$nzBody = ob_get_clean();
$nzTitle = __('auth.login.title');
$nzEyebrow = __('auth.nz.login_eyebrow');
$nzHeading = __('auth.nz.login_heading');
$nzSub = __('auth.nz.login_subheading');
require __DIR__ . '/partials/shell.php';
