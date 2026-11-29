<?php
/**
 * @var ?string $error
 * @var int|string $loginMaxAttempts
 * @var int|string $lockoutMinutes
 * @var int|string $sessionTimeoutMinutes
 * @var string $siteCode
 * @var string $recoverUrl
 * @var string $supportPhone
 * @var string $supportEmail
 * @var bool $consoleAvailable
 * @var array{status:string,expires_at:?string}|null $consoleStatus
 * @var array{token:string,expires_at:string}|null $consoleIssued
 */
$pageTitle = __('settings.title');
$activeNav = 'settings';
$activeSettingsTab = 'security';

require dirname(__DIR__) . '/layout/start.php';
use App\Middleware\CsrfMiddleware;
?>



<?php require __DIR__ . '/_nav.php'; ?>

<?php if ($error !== null): ?>
  <div class="alert alert-danger d-flex align-items-center gap-2">
    <?= icon('alert-circle', 'n-icon-lg flex-shrink-0') ?>
    <span><?= e($error) ?></span>
  </div>
<?php endif; ?>

<div class="n-settings-card">
  <div class="n-settings-card-head">
    <h2><?= e(__('settings.tab.security')) ?></h2>
    <p><?= e(__('settings.desc.security')) ?></p>
  </div>
  <div class="n-settings-card-body">
    <form method="post" action="/settings/security" data-unsaved-guard data-loading-submit>
      <?= CsrfMiddleware::field() ?>
      <div class="mb-3">
        <label class="form-label" for="login_max_attempts"><?= e(__('settings.login_max_attempts')) ?></label>
        <input type="number" class="form-control" id="login_max_attempts" name="login_max_attempts" value="<?= (int) $loginMaxAttempts ?>" min="3" max="20" required>
      </div>
      <div class="mb-3">
        <label class="form-label" for="lockout_minutes"><?= e(__('settings.lockout_minutes')) ?></label>
        <input type="number" class="form-control" id="lockout_minutes" name="lockout_minutes" value="<?= (int) $lockoutMinutes ?>" min="1" max="1440" required>
      </div>
      <div class="mb-3">
        <label class="form-label" for="session_timeout_minutes"><?= e(__('settings.session_timeout_minutes')) ?></label>
        <input type="number" class="form-control" id="session_timeout_minutes" name="session_timeout_minutes" value="<?= (int) $sessionTimeoutMinutes ?>" min="5" max="480" required>
        <div class="form-text"><?= e(__('settings.session_timeout_help')) ?></div>
      </div>

      <h3 class="h6 mt-4 mb-2"><?= e(__('settings.recovery.title')) ?></h3>
      <p class="form-text mt-0 mb-3"><?= e(__('settings.recovery.support_help')) ?></p>
      <div class="mb-3">
        <label class="form-label" for="recovery_support_phone"><?= e(__('settings.recovery.support_phone')) ?></label>
        <input type="tel" class="form-control" id="recovery_support_phone" name="recovery_support_phone" value="<?= e($supportPhone) ?>" maxlength="30" inputmode="tel" dir="ltr">
      </div>
      <div class="mb-0">
        <label class="form-label" for="recovery_support_email"><?= e(__('settings.recovery.support_email')) ?></label>
        <input type="email" class="form-control" id="recovery_support_email" name="recovery_support_email" value="<?= e($supportEmail) ?>" maxlength="150" dir="ltr">
      </div>

      <div class="n-settings-save">
        <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
          <?= icon('check') ?>
          <span><?= e(__('common.save')) ?></span>
        </button>
      </div>
    </form>
  </div>
</div>

<div class="n-settings-card mt-3">
  <div class="n-settings-card-head">
    <h2><?= e(__('settings.recovery.console_title')) ?></h2>
    <p><?= e(__('settings.recovery.console_desc')) ?></p>
  </div>
  <div class="n-settings-card-body">
    <dl class="row mb-3">
      <dt class="col-sm-4"><?= e(__('settings.recovery.site_code')) ?></dt>
      <dd class="col-sm-8">
        <code dir="ltr"><?= e($siteCode) ?></code>
        <div class="form-text"><?= e(__('settings.recovery.site_code_help')) ?></div>
      </dd>

      <dt class="col-sm-4"><?= e(__('settings.recovery.recover_url')) ?></dt>
      <dd class="col-sm-8"><code dir="ltr"><?= e($recoverUrl) ?></code></dd>
    </dl>

    <?php if ($consoleIssued !== null): ?>
      <div class="alert alert-warning" role="status">
        <div class="fw-semibold mb-1"><?= e(__('settings.recovery.console_code_once')) ?></div>
        <code dir="ltr" class="d-block mb-1"><?= e($consoleIssued['token']) ?></code>
        <div class="form-text mb-0">
          <?= e(__('settings.recovery.console_code_help')) ?>
          <?= e($consoleIssued['expires_at']) ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!$consoleAvailable): ?>
      <p class="form-text mb-0"><?= e(__('settings.recovery.console_unavailable')) ?></p>
    <?php else: ?>
      <?php
      $status = $consoleStatus['status'] ?? 'none';
      $expiresAt = (string) ($consoleStatus['expires_at'] ?? '');
      ?>
      <p class="mb-3">
        <?php if ($status === 'active'): ?>
          <span class="badge text-bg-success"><?= e(__('common.active')) ?></span>
          <?= e(__('settings.recovery.console_active', ['date' => $expiresAt])) ?>
        <?php elseif ($status === 'expired'): ?>
          <span class="badge text-bg-secondary"><?= e(__('common.expired')) ?></span>
          <?= e(__('settings.recovery.console_expired', ['date' => $expiresAt])) ?>
        <?php else: ?>
          <?= e(__('settings.recovery.console_none')) ?>
        <?php endif; ?>
      </p>

      <div class="d-flex flex-wrap gap-2">
        <form method="post" action="/settings/security/console-token" class="m-0">
          <?= CsrfMiddleware::field() ?>
          <button type="submit" class="btn btn-outline-primary d-flex align-items-center gap-2">
            <?= icon('shield-check') ?>
            <span><?= e(__('settings.recovery.console_issue')) ?></span>
          </button>
        </form>

        <?php if ($status !== 'none'): ?>
          <form method="post" action="/settings/security/console-token/revoke" class="m-0" data-confirm="<?= e(__('settings.recovery.console_revoke') . '?') ?>">
            <?= CsrfMiddleware::field() ?>
            <button type="submit" class="btn btn-outline-danger d-flex align-items-center gap-2">
              <?= icon('x') ?>
              <span><?= e(__('settings.recovery.console_revoke')) ?></span>
            </button>
          </form>
        <?php endif; ?>
      </div>
      <div class="form-text mt-2"><?= e(__('settings.recovery.console_issue_help')) ?></div>
    <?php endif; ?>

    <hr class="my-4">

    <h3 class="h6 mb-1"><?= e(__('settings.recovery.kit_title')) ?></h3>
    <p class="form-text"><?= e(__('settings.recovery.kit_desc')) ?></p>
    <a class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" href="/settings/security/console-kit">
      <?= icon('download') ?>
      <span><?= e(__('settings.recovery.kit_download')) ?></span>
    </a>

    <hr class="my-4">
    <p class="form-text mb-0"><?= e(__('settings.recovery.card_help')) ?></p>
  </div>
</div>

<?php require __DIR__ . '/_end.php'; ?>
<?php require dirname(__DIR__) . '/layout/end.php'; ?>
