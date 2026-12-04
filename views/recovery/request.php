<?php
/**
 * Ask the school for recovery help.
 *
 * The fourth recovery path, for a member who has lost the password AND every
 * recovery factor. Filing a request proves nothing; an officer verifies
 * identity offline and a second officer approves before a single-use code is
 * minted. The page never reveals whether an identifier matches an account.
 *
 * @var string|null $error
 * @var array{reference:?string, existing:bool}|null $received
 * @var string $identifier
 * @var string $fullName
 * @var string $contact
 * @var string $reason
 * @var string $siteCode
 * @var string $supportPhone
 * @var string $supportEmail
 * @var bool   $requestsAvailable
 */
use App\Middleware\CsrfMiddleware;
use App\Repositories\SchoolRepository;

$error ??= null;
$received ??= null;
$identifier ??= '';
$fullName ??= '';
$contact ??= '';
$reason ??= '';
$requestsAvailable ??= true;

$school = (new SchoolRepository())->full();
$schoolName = $school === null
    ? __('app.name')
    : (currentLocale() === 'ar' ? $school['name_ar'] : $school['name']);
$logoUrl = !empty($school['logo_path']) ? '/logo' : '/assets/img/hadaba-logo.png';
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/png" href="/assets/img/favicon-32.png">
<link rel="apple-touch-icon" href="/assets/img/favicon-180.png">
<title><?= e(__('recovery_request.title')) ?> - <?= e($schoolName) ?></title>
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
  .n-req-wrap { width: min(720px, 100%); margin: 0 auto; padding: 1.5rem 1rem 3rem; }
  .n-req-brand { display: flex; align-items: center; gap: .75rem; margin-bottom: 1.25rem; }
  .n-req-brand img { width: 46px; height: 46px; object-fit: contain; border-radius: 12px; background: #fff; padding: 3px; }
  .n-req-brand-name { font-weight: 700; line-height: 1.2; }
  .n-req-brand-sub { font-size: .8rem; color: #64748b; }
  .n-req-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 20px; padding: 1.5rem; box-shadow: 0 12px 40px rgba(15, 23, 42, .06); }
  .n-req-eyebrow { font-size: .75rem; letter-spacing: .08em; text-transform: uppercase; color: #7c3aed; font-weight: 700; }
  .n-req-title { font-size: 1.6rem; font-weight: 800; margin: .25rem 0 .5rem; }
  .n-req-intro { color: #475569; margin-bottom: 1.25rem; }
  .n-req-site { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .7rem .9rem; border-radius: 12px; background: #f1f5f9; border: 1px dashed #cbd5e1; margin-bottom: 1.25rem; font-size: .9rem; }
  .n-req-site code { font-weight: 700; letter-spacing: .06em; color: var(--n-ink, #172033); }
  .n-req-ref { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 1.3rem; font-weight: 800; letter-spacing: .08em; }
  .n-req-foot { text-align: center; margin-top: 1.25rem; display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap; }
  .n-req-foot a { color: #64748b; text-decoration: none; }
  .n-req-help { font-size: .85rem; color: #64748b; }
  /* Visually hidden without an off-canvas offset: a negative left in an RTL
     document widens the scroll area by ~10,000px, which the browser QA probe
     caught as a horizontal-overflow defect on this page. */
  .n-req-hp { position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; border: 0; overflow: hidden; clip: rect(0 0 0 0); clip-path: inset(50%); white-space: nowrap; }
  @media (max-width: 575.98px) { .n-req-card { padding: 1.1rem; border-radius: 16px; } .n-req-title { font-size: 1.35rem; } }
</style>
</head>
<body>
<main class="n-req-wrap">
  <div class="n-req-brand">
    <img src="<?= e($logoUrl) ?>" alt="">
    <div>
      <div class="n-req-brand-name"><?= e($schoolName) ?></div>
      <div class="n-req-brand-sub"><?= e(__('auth.login.system_subtitle')) ?></div>
    </div>
  </div>

  <div class="n-req-card">
    <div class="n-req-eyebrow"><?= e(__('recovery_request.eyebrow')) ?></div>
    <h1 class="n-req-title"><?= e(__('recovery_request.title')) ?></h1>

    <?php if ($received !== null): ?>
      <p class="n-req-intro"><?= e(__('recovery_request.received_body')) ?></p>
      <?php if ($received['reference'] !== null): ?>
        <div class="n-req-site">
          <span><?= e(__('recovery_request.reference_label')) ?></span>
          <code class="n-req-ref"><?= e((string) $received['reference']) ?></code>
        </div>
        <p class="n-req-help"><?= e(__('recovery_request.received_next', ['site' => $siteCode])) ?></p>
      <?php else: ?>
        <p class="n-req-help"><?= e(__('recovery_request.received_next', ['site' => $siteCode])) ?></p>
      <?php endif; ?>
      <?php if ($supportPhone !== '' || $supportEmail !== ''): ?>
        <p class="n-req-help mt-3">
          <?= e(__('recovery_request.received_contact')) ?>
          <?php if ($supportPhone !== ''): ?><strong dir="ltr"><?= e($supportPhone) ?></strong><?php endif; ?>
          <?php if ($supportPhone !== '' && $supportEmail !== ''): ?> · <?php endif; ?>
          <?php if ($supportEmail !== ''): ?><strong dir="ltr"><?= e($supportEmail) ?></strong><?php endif; ?>
        </p>
      <?php endif; ?>
    <?php else: ?>
      <p class="n-req-intro"><?= e(__('recovery_request.intro')) ?></p>
      <div class="n-req-site">
        <span><?= e(__('recovery.site_code_label')) ?></span>
        <code dir="ltr"><?= e($siteCode) ?></code>
      </div>

      <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
      <?php endif; ?>
      <?php if (!$requestsAvailable): ?>
        <div class="alert alert-warning" role="alert"><?= e(__('recovery_request.error.unavailable')) ?></div>
      <?php endif; ?>

      <form method="post" action="/recover/request" autocomplete="off" novalidate>
        <?= CsrfMiddleware::field() ?>
        <div class="n-req-hp" aria-hidden="true">
          <label for="website">Website</label>
          <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="mb-3">
          <label class="form-label" for="identifier"><?= e(__('recovery_request.identifier')) ?></label>
          <input class="form-control" id="identifier" name="identifier" required maxlength="190"
                 value="<?= e($identifier) ?>" dir="ltr" autocomplete="off">
          <div class="form-text"><?= e(__('recovery_request.identifier_help')) ?></div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="requester_name"><?= e(__('recovery_request.requester_name')) ?></label>
          <input class="form-control" id="requester_name" name="requester_name" maxlength="190"
                 value="<?= e($fullName) ?>" autocomplete="off">
        </div>
        <div class="mb-3">
          <label class="form-label" for="contact_note"><?= e(__('recovery_request.contact')) ?></label>
          <input class="form-control" id="contact_note" name="contact_note" maxlength="255"
                 value="<?= e($contact) ?>" autocomplete="off">
          <div class="form-text"><?= e(__('recovery_request.contact_help')) ?></div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="reason"><?= e(__('recovery_request.reason')) ?></label>
          <textarea class="form-control" id="reason" name="reason" rows="3" maxlength="500"><?= e($reason) ?></textarea>
        </div>
        <button type="submit" class="btn btn-primary w-100"><?= e(__('recovery_request.submit')) ?></button>
      </form>
      <p class="n-req-help mt-3"><?= e(__('recovery_request.privacy_note')) ?></p>
    <?php endif; ?>
  </div>

  <div class="n-req-foot">
    <a href="/recover"><?= e(__('recovery_request.back_to_recovery')) ?></a>
    <a href="/login"><?= e(__('recovery_request.back_to_login')) ?></a>
  </div>
</main>
</body>
</html>
