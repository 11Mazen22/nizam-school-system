<?php
/**
 * Existing-account recovery, presented as three tiers.
 *
 * This page used to open with a terminal command. It now leads with the two
 * paths a school manager can actually use (a printed Recovery Card, or an
 * administrator issuing a one-time recovery code) and keeps the server-issued
 * one-time code as the lowest tier for technical support.
 *
 * @var string|null $error
 * @var string      $recoveryStatus active|none|expired|unavailable
 * @var int|null    $tokenExpiresAt
 * @var string      $oldToken
 * @var bool        $operatorPrefilled
 */
use App\Middleware\CsrfMiddleware;
use App\Repositories\SchoolRepository;
use App\Services\RecoverySettingsService;

$error ??= null;
$recoveryStatus ??= 'none';
$tokenExpiresAt ??= null;
$oldToken ??= '';
$operatorPrefilled ??= false;

$school = (new SchoolRepository())->full();
$schoolName = $school === null
    ? __('app.name')
    : (currentLocale() === 'ar' ? $school['name_ar'] : $school['name']);
$logoUrl = !empty($school['logo_path']) ? '/logo' : '/assets/img/hadaba-logo.png';
$siteCode = RecoverySettingsService::siteCode();
$supportPhone = RecoverySettingsService::supportPhone();
$supportEmail = RecoverySettingsService::supportEmail();

$statusClass = match ($recoveryStatus) {
    'active' => 'is-active',
    'expired' => 'is-expired',
    'unavailable' => 'is-unavailable',
    default => 'is-empty',
};
$statusTitle = match ($recoveryStatus) {
    'active' => __('setup.recover_status_active_title'),
    'expired' => __('setup.recover_status_expired_title'),
    'unavailable' => __('setup.recover_status_unavailable_title'),
    default => __('setup.recover_status_empty_title'),
};
$statusText = match ($recoveryStatus) {
    'active' => __('setup.recover_status_active_text'),
    'expired' => __('setup.recover_status_expired_text'),
    'unavailable' => __('setup.recover_status_unavailable_text'),
    default => __('setup.recover_status_empty_text'),
};
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="description" content="<?= e(__('setup.recover_token_intro')) ?>">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/png" href="/assets/img/favicon-32.png">
<link rel="apple-touch-icon" href="/assets/img/favicon-180.png">
<title><?= e(__('setup.recover_admin_title')) ?> — <?= e($schoolName) ?></title>
<?php if (currentDirection() === 'rtl'): ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.rtl.min.css">
<?php else: ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.min.css">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/theme.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/components.css')) ?>">
<style>
  .n-rec-tier { border: 1px solid #e2e8f0; border-radius: 14px; padding: 1rem 1.1rem; margin-bottom: .9rem; background: #fff; }
  .n-rec-tier h2 { font-size: 1.02rem; font-weight: 800; margin: 0 0 .25rem; }
  .n-rec-tier p { color: #64748b; font-size: .9rem; margin: 0 0 .6rem; }
  .n-rec-tier-primary { border-color: #c4b5fd; box-shadow: 0 8px 24px rgba(109,40,217,.08); }
  .n-rec-tier-num { display: inline-grid; place-items: center; width: 1.6rem; height: 1.6rem; border-radius: 50%; background: #ede9fe; color: #6d28d9; font-weight: 800; font-size: .8rem; margin-inline-end: .4rem; }
  .n-rec-tier details { margin-top: .4rem; }
  .n-rec-tier summary { cursor: pointer; color: #6d28d9; font-weight: 600; font-size: .9rem; }
  .n-rec-tier .n-recovery-command { margin-top: .6rem; }
</style>
</head>
<body class="n-auth-body n-recovery-body">
  <div class="n-auth-shell n-recovery-shell">
    <aside class="n-auth-side n-recovery-aside">
      <div class="n-auth-side-top">
        <div class="school-brand-mark school-brand-mark-logo auth-school-mark">
          <img src="<?= e($logoUrl) ?>" alt="">
        </div>
        <div>
          <div class="n-auth-app-name-lg"><?= e($schoolName) ?></div>
          <div class="n-auth-app-subtitle"><?= e(__('auth.login.system_subtitle')) ?></div>
        </div>
      </div>

      <div class="n-auth-side-mid n-recovery-guide">
        <div class="n-recovery-kicker">
          <?= icon('shield-check', 'n-icon-sm') ?>
          <span><?= e(__('setup.recover_secure_process')) ?></span>
        </div>
        <h2 class="n-auth-tagline"><?= e(__('setup.recover_token_side_title')) ?></h2>
        <p class="n-auth-tagline-sub"><?= e(__('setup.recover_token_side_text')) ?></p>

        <ol class="n-recover-steps">
          <li>
            <span class="n-recover-step-num">1</span>
            <div>
              <div class="n-recover-step-title"><?= e(__('setup.recover_step_card_title')) ?></div>
              <div class="n-recover-step-text"><?= e(__('setup.recover_step_card_text')) ?></div>
            </div>
          </li>
          <li>
            <span class="n-recover-step-num">2</span>
            <div>
              <div class="n-recover-step-title"><?= e(__('setup.recover_step_admin_title')) ?></div>
              <div class="n-recover-step-text"><?= e(__('setup.recover_step_admin_text')) ?></div>
            </div>
          </li>
          <li>
            <span class="n-recover-step-num">3</span>
            <div>
              <div class="n-recover-step-title"><?= e(__('setup.recover_step_support_title')) ?></div>
              <div class="n-recover-step-text"><?= e(__('setup.recover_step_support_text')) ?></div>
            </div>
          </li>
        </ol>
      </div>

      <div class="n-auth-side-foot">
        <div class="n-auth-stat-item">
          <span class="n-auth-stat-icon"><?= icon('lock') ?></span>
          <span><?= e(__('setup.recover_token_footer')) ?></span>
        </div>
      </div>
    </aside>

    <main class="n-auth-main n-recovery-main">
      <div class="n-auth-lang">
        <div class="btn-group btn-group-sm n-lang-switch" role="group" aria-label="<?= e(__('nav.language')) ?>">
          <a class="btn btn-outline-secondary<?= currentLocale() === 'ar' ? ' active' : '' ?>" href="/lang?to=ar">عربي</a>
          <a class="btn btn-outline-secondary<?= currentLocale() === 'en' ? ' active' : '' ?>" href="/lang?to=en">English</a>
        </div>
      </div>

      <div class="n-auth-form-wrap n-recovery-panel n-reveal">
        <div class="n-auth-welcome n-recovery-heading">
          <div class="n-auth-welcome-icon"><?= icon('shield-alert') ?></div>
          <div>
            <div class="n-recovery-eyebrow"><?= e(__('setup.recover_identity_verification')) ?></div>
            <h1><?= e(__('setup.recover_admin_title')) ?></h1>
            <p class="n-auth-sub"><?= e(__('setup.recover_token_intro')) ?></p>
          </div>
        </div>

        <div class="n-recovery-site-code" role="note">
          <?= icon('shield-check', 'n-icon-sm') ?>
          <span><?= e(__('recovery.site_code_label')) ?></span>
          <code dir="ltr"><?= e($siteCode) ?></code>
        </div>

        <?php if ($error !== null): ?>
          <div class="alert alert-danger d-flex align-items-start gap-2 n-auth-alert n-recovery-alert" role="alert">
            <?= icon('alert-circle', 'n-icon-lg flex-shrink-0') ?>
            <span><?= e($error) ?></span>
          </div>
        <?php endif; ?>

        <?php if ($operatorPrefilled): ?>
          <div class="alert alert-info d-flex align-items-start gap-2 n-auth-alert" role="status">
            <?= icon('check-circle', 'n-icon-lg flex-shrink-0') ?>
            <span><?= e(__('setup.recover_operator_prefilled')) ?></span>
          </div>
        <?php endif; ?>

        <section class="n-rec-tier n-rec-tier-primary">
          <h2><span class="n-rec-tier-num">1</span><?= e(__('setup.recover_tier_card_title')) ?></h2>
          <p><?= e(__('setup.recover_tier_card_text')) ?></p>
          <a href="/recover" class="btn btn-primary d-inline-flex align-items-center gap-2">
            <?= icon('shield-check', 'n-icon-sm') ?>
            <span><?= e(__('setup.recover_tier_card_action')) ?></span>
          </a>
        </section>

        <section class="n-rec-tier">
          <h2><span class="n-rec-tier-num">2</span><?= e(__('setup.recover_tier_admin_title')) ?></h2>
          <p><?= e(__('setup.recover_tier_admin_text')) ?></p>
        </section>

        <section class="n-rec-tier">
          <h2><span class="n-rec-tier-num">3</span><?= e(__('setup.recover_tier_support_title')) ?></h2>
          <p><?= e(__('setup.recover_tier_support_text')) ?></p>
          <?php if ($supportPhone !== '' || $supportEmail !== ''): ?>
            <div class="d-flex flex-column gap-1 mb-2" dir="auto">
              <?php if ($supportPhone !== ''): ?>
                <span><?= icon('phone', 'n-icon-sm') ?> <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $supportPhone) ?? $supportPhone) ?>" dir="ltr"><?= e($supportPhone) ?></a></span>
              <?php endif; ?>
              <?php if ($supportEmail !== ''): ?>
                <span><?= icon('mail', 'n-icon-sm') ?> <a href="mailto:<?= e($supportEmail) ?>" dir="ltr"><?= e($supportEmail) ?></a></span>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <p class="small text-muted mb-0"><?= e(__('setup.recover_tier_support_console')) ?></p>
        </section>

        <details class="n-rec-tier" <?= $recoveryStatus === 'active' ? 'open' : '' ?>>
          <summary class="fw-semibold" style="cursor:pointer;">
            <?= e(__('setup.recover_operator_title')) ?>
          </summary>
          <p class="small text-muted mt-2"><?= e(__('setup.recover_operator_text')) ?></p>

          <div class="n-recovery-status <?= e($statusClass) ?>"
               role="status" aria-live="polite"
               data-expired-title="<?= e(__('setup.recover_status_expired_title')) ?>"
               data-expired-text="<?= e(__('setup.recover_status_expired_text')) ?>"
               <?php if ($tokenExpiresAt !== null): ?>data-recovery-expiry="<?= e((string) $tokenExpiresAt) ?>"<?php endif; ?>>
            <span class="n-recovery-status-icon">
              <?= $recoveryStatus === 'active' ? icon('check-circle') : icon($recoveryStatus === 'unavailable' ? 'alert-triangle' : 'clock') ?>
            </span>
            <span class="n-recovery-status-copy">
              <strong><?= e($statusTitle) ?></strong>
              <span><?= e($statusText) ?></span>
            </span>
            <?php if ($recoveryStatus === 'active'): ?>
              <span class="n-recovery-countdown" dir="ltr" data-recovery-countdown>60:00</span>
            <?php endif; ?>
          </div>

          <form method="post" action="/setup/recover-admin/reset"
                class="n-auth-form n-recovery-form mt-3" data-recovery-form data-loading-submit>
            <?= CsrfMiddleware::field() ?>

            <div class="n-form-group">
              <label class="n-form-label" for="token">
                <span class="n-form-label-icon"><?= icon('shield-check') ?></span>
                <span><?= e(__('setup.recover_token_field')) ?></span>
              </label>
              <div class="n-input-enhanced">
                <div class="n-input-icon-prefix"><?= icon('shield') ?></div>
                <input type="text" class="form-control n-input-premium n-recover-token-input"
                       id="token" name="token" value="<?= e($oldToken) ?>"
                       placeholder="XXXX-XXXX-XXXX-XXXX-XXXX" dir="ltr"
                       inputmode="text" maxlength="32" autocomplete="one-time-code"
                       autocapitalize="characters" spellcheck="false"
                       aria-describedby="token-help" required>
              </div>
              <div class="n-field-help" id="token-help"><?= e(__('setup.recover_token_input_help')) ?></div>
            </div>

            <div class="n-form-group">
              <label class="n-form-label" for="password">
                <span class="n-form-label-icon"><?= icon('lock') ?></span>
                <span><?= e(__('setup.recover_token_new_password')) ?></span>
              </label>
              <div class="n-input-enhanced n-password-input">
                <div class="n-input-icon-prefix"><?= icon('lock') ?></div>
                <input type="password" class="form-control n-input-premium" id="password" name="password"
                       minlength="12" maxlength="200" required autocomplete="new-password"
                       aria-describedby="password-guidance">
                <button type="button" class="n-password-toggle" data-password-toggle="password"
                        data-show-label="<?= e(__('setup.password_show')) ?>"
                        data-hide-label="<?= e(__('setup.password_hide')) ?>"
                        aria-label="<?= e(__('setup.password_show')) ?>">
                  <?= icon('eye') ?>
                </button>
              </div>
              <div class="n-field-help" id="password-guidance"><?= e(__('password.help.minimum', ['min' => 12])) ?></div>
            </div>

            <div class="n-form-group">
              <label class="n-form-label" for="password_confirm">
                <span class="n-form-label-icon"><?= icon('check-circle') ?></span>
                <span><?= e(__('setup.admin.password_confirm')) ?></span>
              </label>
              <div class="n-input-enhanced n-password-input">
                <div class="n-input-icon-prefix"><?= icon('check') ?></div>
                <input type="password" class="form-control n-input-premium" id="password_confirm" name="password_confirm"
                       minlength="12" maxlength="200" required autocomplete="new-password"
                       aria-describedby="password-match">
              </div>
              <div class="n-field-help" id="password-match" data-password-match
                   data-waiting="<?= e(__('setup.password_match_waiting')) ?>"
                   data-match="<?= e(__('setup.password_match_yes')) ?>"
                   data-mismatch="<?= e(__('validation.password_mismatch')) ?>"><?= e(__('setup.password_match_waiting')) ?></div>
            </div>

            <button type="submit" class="btn btn-outline-primary w-100">
              <span><?= e(__('setup.recover_token_submit')) ?></span>
            </button>
          </form>
        </details>

        <div class="n-auth-footer">
          <a href="/login" class="n-recover-back">
            <?= icon('chevron-left', 'n-flip-rtl') ?>
            <span><?= e(__('setup.recover_token_back')) ?></span>
          </a>
        </div>
      </div>
    </main>
  </div>

  <script src="/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="<?= e(assetUrl('/assets/js/app.js')) ?>"></script>
  <script src="<?= e(assetUrl('/assets/js/recover-admin.js')) ?>"></script>
</body>
</html>
