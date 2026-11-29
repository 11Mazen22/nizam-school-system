<?php
/**
 * The replacement Recovery Card, shown exactly once after a successful reset.
 *
 * This is an independent printable document, not the application shell: what
 * the manager sees on screen is exactly what the printer produces, and the
 * key is never written into the URL, a log, or persistent storage.
 *
 * @var string $username
 * @var string $fullName
 * @var string $newKey
 * @var string $keyPrefix
 * @var string $siteCode
 * @var string $supportPhone
 * @var string $supportEmail
 * @var string $recoverUrl
 * @var string $backUrl
 * @var string $backLabel
 */
use App\Repositories\SchoolRepository;

$backUrl ??= '/login';
$backLabel ??= __('recovery.go_to_login');

$school = (new SchoolRepository())->full();
$schoolName = $school === null
    ? __('app.name')
    : (currentLocale() === 'ar' ? $school['name_ar'] : $school['name']);
$logoUrl = !empty($school['logo_path']) ? '/logo' : '/assets/img/hadaba-logo.png';
$issuedOn = date('Y-m-d');
$supportLine = trim($supportPhone . ' ' . $supportEmail);
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e(__('recovery.card_document_title')) ?> - <?= e($schoolName) ?></title>
<?php if (currentDirection() === 'rtl'): ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.rtl.min.css">
<?php else: ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.min.css">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/fonts.css')) ?>">
<style>
  :root { --ink: #0f172a; --muted: #64748b; --line: #cbd5e1; --brand: #6d28d9; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #eef2f7; color: var(--ink); font-family: "Segoe UI", Tahoma, Arial, sans-serif; }
  .rc-toolbar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; gap: .5rem; justify-content: center; padding: .75rem; background: rgba(255,255,255,.95); border-bottom: 1px solid var(--line); }
  .rc-sheet { width: min(210mm, 100%); margin: 1rem auto 3rem; background: #fff; padding: 14mm 14mm 12mm; box-shadow: 0 18px 50px rgba(15,23,42,.12); }
  .rc-head { display: flex; align-items: center; gap: .75rem; border-bottom: 2px solid var(--ink); padding-bottom: .6rem; }
  .rc-head img { width: 52px; height: 52px; object-fit: contain; }
  .rc-school { font-weight: 800; font-size: 1.05rem; line-height: 1.25; }
  .rc-doc-type { font-size: .8rem; color: var(--muted); }
  .rc-title { text-align: center; font-size: 1.45rem; font-weight: 800; margin: 1rem 0 .2rem; }
  .rc-sub { text-align: center; color: var(--muted); margin-bottom: 1rem; }
  .rc-card { border: 2px solid var(--ink); border-radius: 14px; padding: 1.1rem 1.25rem; }
  .rc-row { display: grid; grid-template-columns: 38mm 1fr; gap: .5rem; padding: .4rem 0; border-bottom: 1px dashed var(--line); }
  .rc-row:last-child { border-bottom: 0; }
  .rc-label { color: var(--muted); font-size: .8rem; text-transform: uppercase; letter-spacing: .04em; }
  .rc-value { font-weight: 700; word-break: break-word; }
  .rc-key { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 1.15rem; letter-spacing: .07em; direction: ltr; unicode-bidi: isolate; }
  .rc-instructions { margin-top: 1rem; font-size: .9rem; color: #334155; }
  .rc-instructions ol { margin: .35rem 0 0; padding-inline-start: 1.2rem; }
  .rc-warning { margin-top: 1rem; border: 1px solid #fecaca; background: #fef2f2; color: #991b1b; border-radius: 10px; padding: .7rem .9rem; font-size: .85rem; }
  .rc-foot { display: flex; justify-content: space-between; gap: 1rem; margin-top: 1rem; font-size: .75rem; color: var(--muted); }
  .rc-note { margin-top: 1.25rem; text-align: center; font-size: .8rem; color: var(--muted); }
  @media (max-width: 575.98px) {
    .rc-sheet { padding: 8mm; }
    .rc-row { grid-template-columns: 1fr; gap: .1rem; }
    .rc-key { font-size: .95rem; }
  }
  @media print {
    body { background: #fff; }
    .rc-toolbar, .rc-note, .no-print { display: none !important; }
    .rc-sheet { width: auto; margin: 0; padding: 0; box-shadow: none; }
    @page { size: A4; margin: 14mm; }
  }
</style>
</head>
<body>
  <div class="rc-toolbar no-print">
    <button type="button" class="btn btn-primary" data-print-card>
      <?= e(__('recovery.print_card')) ?>
    </button>
    <a href="<?= e($backUrl) ?>" class="btn btn-outline-secondary"><?= e($backLabel) ?></a>
  </div>

  <main class="rc-sheet">
    <header class="rc-head">
      <img src="<?= e($logoUrl) ?>" alt="">
      <div>
        <div class="rc-school"><?= e($schoolName) ?></div>
        <div class="rc-doc-type"><?= e(__('recovery.card_document_type')) ?></div>
      </div>
    </header>

    <h1 class="rc-title"><?= e(__('recovery.card_document_title')) ?></h1>
    <p class="rc-sub"><?= e(__('recovery.card_document_sub')) ?></p>

    <section class="rc-card" aria-label="<?= e(__('recovery.card_document_title')) ?>">
      <div class="rc-row">
        <span class="rc-label"><?= e(__('recovery.card_username')) ?></span>
        <span class="rc-value" dir="ltr"><?= e($username) ?></span>
      </div>
      <div class="rc-row">
        <span class="rc-label"><?= e(__('recovery.card_holder')) ?></span>
        <span class="rc-value"><?= e($fullName) ?></span>
      </div>
      <div class="rc-row">
        <span class="rc-label"><?= e(__('recovery.card_key')) ?></span>
        <span class="rc-value rc-key"><?= e($newKey) ?></span>
      </div>
      <div class="rc-row">
        <span class="rc-label"><?= e(__('recovery.card_site')) ?></span>
        <span class="rc-value" dir="ltr"><?= e($siteCode) ?></span>
      </div>
      <div class="rc-row">
        <span class="rc-label"><?= e(__('recovery.card_recover_url')) ?></span>
        <span class="rc-value" dir="ltr"><?= e($recoverUrl) ?></span>
      </div>
      <div class="rc-row">
        <span class="rc-label"><?= e(__('recovery.card_issued')) ?></span>
        <span class="rc-value" dir="ltr"><?= e($issuedOn) ?></span>
      </div>
      <?php if ($supportLine !== ''): ?>
        <div class="rc-row">
          <span class="rc-label"><?= e(__('recovery.card_support')) ?></span>
          <span class="rc-value" dir="auto"><?= e($supportLine) ?></span>
        </div>
      <?php endif; ?>
    </section>

    <div class="rc-instructions">
      <strong><?= e(__('recovery.card_instructions_title')) ?></strong>
      <ol>
        <li><?= e(__('recovery.card_instruction_1')) ?></li>
        <li><?= e(__('recovery.card_instruction_2')) ?></li>
        <li><?= e(__('recovery.card_instruction_3')) ?></li>
      </ol>
    </div>

    <div class="rc-warning"><?= e(__('recovery.card_warning')) ?></div>

    <div class="rc-foot">
      <span><?= e(__('recovery.card_reference', ['prefix' => $keyPrefix])) ?></span>
      <span><?= e(__('recovery.card_page_note')) ?></span>
    </div>
  </main>

  <p class="rc-note no-print"><?= e(__('recovery.card_shown_once')) ?></p>

  <script src="<?= e(assetUrl('/assets/js/recovery-card.js')) ?>"></script>
</body>
</html>
