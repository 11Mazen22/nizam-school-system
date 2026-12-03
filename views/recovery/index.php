<?php
/**
 * Self-service account recovery.
 *
 * Three paths are always on screen, in order of preference:
 *   1. the printed Recovery Card (self-service, works with no staff present),
 *   2. an administrator who can issue a one-time recovery code,
 *   3. the school's support contact and the portable Recovery Console.
 *
 * @var string|null $error
 * @var string|null $errorField
 * @var string      $keyValue
 * @var array{username:string, full_name:string}|null $revealed
 * @var string $siteCode
 * @var string $supportPhone
 * @var string $supportEmail
 * @var string $recoverUrl
 * @var bool   $keysAvailable
 * @var bool   $usersExist
 */
use App\Middleware\CsrfMiddleware;
use App\Repositories\SchoolRepository;

$error ??= null;
$errorField ??= null;
$keyValue ??= '';
$revealed ??= null;
$keysAvailable ??= false;
$usersExist ??= true;

$school = (new SchoolRepository())->full();
$schoolName = $school === null
    ? __('app.name')
    : (currentLocale() === 'ar' ? $school['name_ar'] : $school['name']);
$logoUrl = !empty($school['logo_path']) ? '/logo' : '/assets/img/hadaba-logo.png';
$supportLine = $supportPhone !== '' ? $supportPhone : ($supportEmail !== '' ? $supportEmail : '');
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="description" content="<?= e(__('recovery.intro')) ?>">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/png" href="/assets/img/favicon-32.png">
<link rel="apple-touch-icon" href="/assets/img/favicon-180.png">
<title><?= e(__('recovery.title')) ?> - <?= e($schoolName) ?></title>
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
  .n-rec-wrap { width: min(760px, 100%); margin: 0 auto; padding: 1.5rem 1rem 3rem; }
  .n-rec-brand { display: flex; align-items: center; gap: .75rem; margin-bottom: 1.25rem; }
  .n-rec-brand img { width: 46px; height: 46px; object-fit: contain; border-radius: 12px; background: #fff; padding: 3px; }
  .n-rec-brand-name { font-weight: 700; line-height: 1.2; }
  .n-rec-brand-sub { font-size: .8rem; color: var(--n-text-muted, #64748b); }
  .n-rec-lang { margin-inline-start: auto; }
  .n-rec-card { background: #fff; border: 1px solid var(--n-border, #e2e8f0); border-radius: 20px; padding: 1.5rem; box-shadow: 0 12px 40px rgba(15, 23, 42, .06); }
  .n-rec-eyebrow { font-size: .75rem; letter-spacing: .08em; text-transform: uppercase; color: #7c3aed; font-weight: 700; }
  .n-rec-title { font-size: 1.6rem; font-weight: 800; margin: .25rem 0 .5rem; }
  .n-rec-intro { color: #475569; margin-bottom: 1.25rem; }
  .n-rec-site { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .75rem 1rem; border-radius: 12px; background: #f1f5f9; border: 1px dashed #cbd5e1; margin-bottom: 1.5rem; }
  .n-rec-site code { font-size: 1rem; font-weight: 700; letter-spacing: .06em; }
  .n-rec-step { border-top: 1px solid #eef2f7; padding-top: 1.25rem; margin-top: 1.25rem; }
  .n-rec-step:first-of-type { border-top: 0; margin-top: 0; padding-top: 0; }
  .n-rec-step-head { display: flex; gap: .75rem; align-items: flex-start; margin-bottom: .75rem; }
  .n-rec-num { flex: 0 0 2rem; width: 2rem; height: 2rem; border-radius: 50%; display: grid; place-items: center; font-weight: 800; background: #ede9fe; color: #6d28d9; }
  .n-rec-step h2 { font-size: 1.05rem; font-weight: 700; margin: 0; }
  .n-rec-step p { margin: .15rem 0 0; color: #64748b; font-size: .9rem; }
  .n-rec-key { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .08em; }
  .n-rec-reveal { border: 1px solid #bbf7d0; background: #f0fdf4; border-radius: 12px; padding: .9rem 1rem; margin-bottom: 1rem; }
  .n-rec-reveal-username { font-size: 1.15rem; font-weight: 800; word-break: break-all; }
  .n-rec-help { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: .9rem 1rem; }
  .n-rec-help p { margin: 0; color: #475569; font-size: .9rem; }
  .n-rec-support { display: grid; gap: .35rem; margin-top: .5rem; }
  .n-rec-support a { font-weight: 700; }
  .n-rec-foot { text-align: center; margin-top: 1.25rem; }
  .n-rec-foot a { color: #64748b; text-decoration: none; }
  .n-rec-note { font-size: .8rem; color: #94a3b8; margin-top: 1rem; }
  @media (max-width: 575.98px) {
    .n-rec-card { padding: 1.1rem; border-radius: 16px; }
    .n-rec-title { font-size: 1.35rem; }
  }
</style>
</head>
<body class="n-auth-body">
  <div class="n-rec-wrap">
    <header class="n-rec-brand">
      <img src="<?= e($logoUrl) ?>" alt="">
      <div>
        <div class="n-rec-brand-name"><?= e($schoolName) ?></div>
        <div class="n-rec-brand-sub"><?= e(__('recovery.brand_sub')) ?></div>
      </div>
      <div class="n-rec-lang">
        <div class="btn-group btn-group-sm" role="group" aria-label="<?= e(__('nav.language')) ?>">
          <a class="btn btn-outline-secondary<?= currentLocale() === 'ar' ? ' active' : '' ?>" href="/lang?to=ar">عربي</a>
          <a class="btn btn-outline-secondary<?= currentLocale() === 'en' ? ' active' : '' ?>" href="/lang?to=en">English</a>
        </div>
      </div>
    </header>

    <main class="n-rec-card">
      <div class="n-rec-eyebrow"><?= e(__('recovery.eyebrow')) ?></div>
      <h1 class="n-rec-title"><?= e(__('recovery.title')) ?></h1>
      <p class="n-rec-intro"><?= e(__('recovery.intro')) ?></p>

      <div class="n-rec-site">
        <?= icon('shield-check', 'n-icon-sm') ?>
        <span><?= e(__('recovery.site_code_label')) ?></span>
        <code dir="ltr"><?= e($siteCode) ?></code>
      </div>

      <?php if (!$usersExist): ?>
        <div class="alert alert-info mb-0" role="status">
          <?= e(__('recovery.no_users')) ?>
          <div class="mt-2"><a class="btn btn-sm btn-primary" href="/setup/recover-admin"><?= e(__('recovery.no_users_action')) ?></a></div>
        </div>
      <?php else: ?>
        <?php if ($error !== null): ?>
          <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($revealed !== null): ?>
          <div class="n-rec-reveal" role="status" aria-live="polite">
            <div class="small text-muted mb-1"><?= e(__('recovery.revealed_label')) ?></div>
            <div class="n-rec-reveal-username" dir="ltr"><?= e($revealed['username']) ?></div>
            <div class="small text-muted mt-1"><?= e($revealed['full_name']) ?></div>
            <button type="button" class="btn btn-sm btn-outline-success mt-2 n-copy-inline"
                    data-copy-text="<?= e($revealed['username']) ?>"
                    data-copy-label="<?= e(__('app.copy')) ?>"
                    data-copied-label="<?= e(__('app.copied')) ?>">
              <?= icon('copy', 'n-icon-sm') ?>
              <span><?= e(__('app.copy')) ?></span>
            </button>
            <div class="n-rec-note"><?= e(__('recovery.revealed_note')) ?></div>
          </div>
        <?php endif; ?>

        <section class="n-rec-step" aria-labelledby="rec-step-card">
          <div class="n-rec-step-head">
            <span class="n-rec-num" aria-hidden="true">1</span>
            <div>
              <h2 id="rec-step-card"><?= e(__('recovery.card_title')) ?></h2>
              <p><?= e(__('recovery.card_text')) ?></p>
            </div>
          </div>

          <?php if (!$keysAvailable): ?>
            <div class="alert alert-warning mb-0" role="status"><?= e(__('recovery.keys_unavailable')) ?></div>
          <?php else: ?>
            <form method="post" action="/recover" class="n-rec-form" novalidate>
              <?= CsrfMiddleware::field() ?>

              <div class="mb-3">
                <label class="form-label" for="recovery_key"><?= e(__('recovery.key_label')) ?></label>
                <input type="text" class="form-control n-rec-key <?= $errorField === 'recovery_key' ? 'is-invalid' : '' ?>"
                       id="recovery_key" name="recovery_key" value="<?= e($keyValue) ?>"
                       placeholder="NZM-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-X"
                       dir="ltr" autocomplete="off" autocapitalize="characters"
                       spellcheck="false" maxlength="48"
                       <?= $errorField === 'recovery_key' ? 'aria-invalid="true"' : '' ?>
                       aria-describedby="recovery-key-help">
                <div class="form-text" id="recovery-key-help"><?= e(__('recovery.key_help')) ?></div>
                <div class="form-text">
                  <?= e(__('recovery.operator_hint')) ?>
                  <a href="/setup/recover-admin"><?= e(__('recovery.operator_hint_action')) ?></a>
                </div>
              </div>

              <div class="d-flex flex-wrap gap-2 mb-3">
                <button type="submit" class="btn btn-outline-primary"
                        formaction="/recover/username" formnovalidate>
                  <?= icon('user-check', 'n-icon-sm') ?>
                  <span><?= e(__('recovery.reveal_submit')) ?></span>
                </button>
                <span class="align-self-center small text-muted"><?= e(__('recovery.reveal_hint')) ?></span>
              </div>

              <hr class="my-3">

              <p class="fw-semibold mb-2"><?= e(__('recovery.reset_heading')) ?></p>
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label" for="password"><?= e(__('recovery.new_password')) ?></label>
                  <input type="password" class="form-control <?= $errorField === 'password' ? 'is-invalid' : '' ?>"
                         id="password" name="password" minlength="12" maxlength="200"
                         autocomplete="new-password" aria-describedby="recovery-password-help">
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="password_confirm"><?= e(__('recovery.confirm_password')) ?></label>
                  <input type="password" class="form-control" id="password_confirm" name="password_confirm"
                         minlength="12" maxlength="200" autocomplete="new-password">
                </div>
              </div>
              <div class="form-text mt-2" id="recovery-password-help"><?= e(__('password.help.minimum', ['min' => 12])) ?></div>

              <button type="submit" class="btn btn-primary w-100 mt-3" formaction="/recover/reset">
                <?= icon('lock', 'n-icon-sm') ?>
                <span><?= e(__('recovery.reset_submit')) ?></span>
              </button>
              <div class="n-rec-note"><?= e(__('recovery.consume_note')) ?></div>
            </form>
          <?php endif; ?>
        </section>

        <section class="n-rec-step" aria-labelledby="rec-step-admin">
          <div class="n-rec-step-head">
            <span class="n-rec-num" aria-hidden="true">2</span>
            <div>
              <h2 id="rec-step-admin"><?= e(__('recovery.assisted_title')) ?></h2>
              <p><?= e(__('recovery.assisted_text')) ?></p>
            </div>
          </div>
          <div class="n-rec-help">
            <p><?= e(__('recovery.assisted_how')) ?></p>
          </div>
        </section>

        <section class="n-rec-step" aria-labelledby="rec-step-support">
          <div class="n-rec-step-head">
            <span class="n-rec-num" aria-hidden="true">3</span>
            <div>
              <h2 id="rec-step-support"><?= e(__('recovery.support_title')) ?></h2>
              <p><?= e(__('recovery.support_text')) ?></p>
            </div>
          </div>
          <div class="n-rec-help">
            <?php if ($supportLine !== ''): ?>
              <div class="n-rec-support" dir="auto">
                <?php if ($supportPhone !== ''): ?>
                  <span><?= icon('phone', 'n-icon-sm') ?> <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $supportPhone) ?? $supportPhone) ?>" dir="ltr"><?= e($supportPhone) ?></a></span>
                <?php endif; ?>
                <?php if ($supportEmail !== ''): ?>
                  <span><?= icon('mail', 'n-icon-sm') ?> <a href="mailto:<?= e($supportEmail) ?>" dir="ltr"><?= e($supportEmail) ?></a></span>
                <?php endif; ?>
              </div>
            <?php endif; ?>
            <p class="mt-2"><?= e(__('recovery.support_console')) ?></p>
            <p class="n-rec-note"><?= e(__('recovery.support_site_hint', ['code' => $siteCode])) ?></p>
          </div>
        </section>
      <?php endif; ?>

      <div class="n-rec-foot">
        <a href="/login"><?= icon('chevron-left', 'n-flip-rtl') ?> <?= e(__('recovery.back_to_login')) ?></a>
      </div>
    </main>
  </div>

  <script src="/assets/vendor/jquery/jquery.min.js"></script>
  <script src="/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="<?= e(assetUrl('/assets/js/app.js')) ?>"></script>
</body>
</html>
