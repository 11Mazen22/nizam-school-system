<?php
/**
 * Reset password — choose a new password from an e-mailed link.
 *
 * @var string      $stage    'form' | 'invalid'
 * @var string      $token
 * @var string      $username
 * @var string      $fullName
 * @var string|null $error
 */
use App\Middleware\CsrfMiddleware;

$stage ??= 'form';
$token ??= '';
$username ??= '';
$fullName ??= '';
$error ??= null;

ob_start();
?>
<?php if ($error !== null): ?>
  <div class="nz-alert nz-alert-danger" role="alert">
    <?= icon('alert-circle', 'n-icon-lg') ?>
    <span><?= e($error) ?></span>
  </div>
<?php endif; ?>

<?php if ($stage === 'invalid'): ?>
  <div class="nz-alert nz-alert-info" role="note">
    <?= icon('shield', 'n-icon-lg') ?>
    <span><?= e(__('auth.reset.invalid_hint')) ?></span>
  </div>
  <div class="nz-links">
    <div class="nz-link-row">
      <a class="nz-link" href="/forgot-password"><?= icon('mail', 'n-icon-sm') ?><span><?= e(__('auth.reset.request_new')) ?></span></a>
      <a class="nz-link nz-link-quiet" href="/login"><?= icon('chevron-left', 'n-icon-sm n-flip-rtl') ?><span><?= e(__('auth.forgot.back_login')) ?></span></a>
    </div>
  </div>
<?php else: ?>
  <div class="nz-context">
    <span><?= e(__('auth.reset.account')) ?></span>
    <span><?= e($fullName !== '' ? $fullName . ' · ' . $username : $username) ?></span>
  </div>

  <form method="post" action="/reset-password" data-nz-submit>
    <?= CsrfMiddleware::field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">

    <div class="nz-field">
      <label class="nz-label" for="password"><?= icon('lock', 'n-icon-sm') ?><span><?= e(__('auth.reset.password')) ?></span></label>
      <div class="nz-input-wrap">
        <span class="nz-input-icon"><?= icon('lock', 'n-icon-sm') ?></span>
        <input type="password" class="nz-input" id="password" name="password"
               placeholder="<?= e(__('auth.reset.password_placeholder')) ?>"
               autocomplete="new-password" minlength="8" required autofocus>
        <button type="button" class="nz-reveal" data-nz-reveal="password"
                aria-label="<?= e(__('auth.nz.show_password')) ?>" aria-pressed="false"><?= icon('eye', 'n-icon-sm') ?></button>
      </div>
    </div>

    <div class="nz-field">
      <label class="nz-label" for="password_confirm"><?= icon('lock', 'n-icon-sm') ?><span><?= e(__('auth.reset.password_confirm')) ?></span></label>
      <div class="nz-input-wrap">
        <span class="nz-input-icon"><?= icon('check-circle', 'n-icon-sm') ?></span>
        <input type="password" class="nz-input" id="password_confirm" name="password_confirm"
               placeholder="<?= e(__('auth.reset.password_confirm_placeholder')) ?>"
               autocomplete="new-password" minlength="8" required>
        <button type="button" class="nz-reveal" data-nz-reveal="password_confirm"
                aria-label="<?= e(__('auth.nz.show_password')) ?>" aria-pressed="false"><?= icon('eye', 'n-icon-sm') ?></button>
      </div>
      <p class="nz-hint"><?= e(__('auth.reset.password_hint')) ?></p>
    </div>

    <label class="nz-check">
      <input type="checkbox" required>
      <span><?= e(__('auth.reset.signout_ack')) ?></span>
    </label>

    <button type="submit" class="nz-submit">
      <span><?= e(__('auth.reset.submit')) ?></span>
      <span class="nz-flip"><?= icon('shield-check', 'n-icon-sm') ?></span>
    </button>
  </form>

  <div class="nz-links">
    <div class="nz-link-row">
      <a class="nz-link nz-link-quiet" href="/login"><?= icon('chevron-left', 'n-icon-sm n-flip-rtl') ?><span><?= e(__('auth.forgot.back_login')) ?></span></a>
      <a class="nz-link nz-link-quiet" href="/forgot-password"><?= icon('mail', 'n-icon-sm') ?><span><?= e(__('auth.reset.request_new')) ?></span></a>
    </div>
  </div>
<?php endif; ?>
<?php
$nzBody = ob_get_clean();
$nzTitle = __('auth.reset.title');
$nzEyebrow = __('auth.reset.eyebrow');
$nzHeading = $stage === 'invalid' ? __('auth.reset.invalid_heading') : __('auth.reset.heading');
$nzSub = $stage === 'invalid' ? __('auth.reset.invalid_subheading') : __('auth.reset.subheading');
require __DIR__ . '/partials/shell.php';
