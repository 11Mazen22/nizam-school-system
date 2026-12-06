<?php
/**
 * Forgot password — request a one-time reset link by e-mail.
 *
 * @var string|null $error
 * @var string|null $notice
 * @var string      $noticeTone
 * @var string      $email
 */
use App\Middleware\CsrfMiddleware;

$error ??= null;
$notice ??= null;
$noticeTone ??= 'success';
$email ??= '';

ob_start();
?>
<?php if ($error !== null): ?>
  <div class="nz-alert nz-alert-danger" role="alert">
    <?= icon('alert-circle', 'n-icon-lg') ?>
    <span><?= e($error) ?></span>
  </div>
<?php endif; ?>
<?php if ($notice !== null): ?>
  <div class="nz-alert nz-alert-<?= $noticeTone === 'info' ? 'info' : 'success' ?>" role="status">
    <?= icon('mail', 'n-icon-lg') ?>
    <span><?= e($notice) ?></span>
  </div>
<?php endif; ?>

<ol class="nz-steps">
  <li><span class="nz-step-n">1</span><span><?= e(__('auth.forgot.step1')) ?></span></li>
  <li><span class="nz-step-n">2</span><span><?= e(__('auth.forgot.step2')) ?></span></li>
  <li><span class="nz-step-n">3</span><span><?= e(__('auth.forgot.step3')) ?></span></li>
</ol>

<form method="post" action="/forgot-password" data-nz-submit>
  <?= CsrfMiddleware::field() ?>

  <div class="nz-field">
    <label class="nz-label" for="email"><?= icon('mail', 'n-icon-sm') ?><span><?= e(__('auth.forgot.email_label')) ?></span></label>
    <div class="nz-input-wrap">
      <span class="nz-input-icon"><?= icon('mail', 'n-icon-sm') ?></span>
      <input type="email" class="nz-input" id="email" name="email" dir="ltr"
             placeholder="<?= e(__('auth.forgot.email_placeholder')) ?>"
             value="<?= e($email) ?>" autocomplete="email" inputmode="email" required autofocus>
    </div>
    <p class="nz-hint"><?= e(__('auth.forgot.email_hint')) ?></p>
  </div>

  <button type="submit" class="nz-submit">
    <span><?= e(__('auth.forgot.submit')) ?></span>
    <span class="nz-flip"><?= icon('arrow-forward', 'n-icon-sm') ?></span>
  </button>
</form>

<div class="nz-links">
  <div class="nz-link-row">
    <a class="nz-link" href="/login"><?= icon('chevron-left', 'n-icon-sm n-flip-rtl') ?><span><?= e(__('auth.forgot.back_login')) ?></span></a>
    <a class="nz-link nz-link-quiet" href="/recover/code"><?= icon('lock', 'n-icon-sm') ?><span><?= e(__('auth.nz.recovery_code_link')) ?></span></a>
  </div>
  <p class="nz-note"><?= e(__('auth.forgot.no_email_hint')) ?></p>
</div>
<?php
$nzBody = ob_get_clean();
$nzTitle = __('auth.forgot.title');
$nzEyebrow = __('auth.forgot.eyebrow');
$nzHeading = __('auth.forgot.heading');
$nzSub = __('auth.forgot.subheading');
require __DIR__ . '/partials/shell.php';
