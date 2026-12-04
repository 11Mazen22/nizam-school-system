<?php
/**
 * A freshly generated recovery-code set, shown exactly once.
 *
 * @var list<string> $codes
 * @var string $generatedAt
 * @var string $backUrl
 * @var string $backLabel
 */
$pageTitle = __('security.codes_title');
$activeNav = 'security';
$pageScripts = ['/assets/js/recovery-card.js'];
require dirname(__DIR__) . '/layout/start.php';
?>
<div class="n-page-shell">
  <?php $username = (string) ($_SESSION['username'] ?? ''); require dirname(__DIR__) . '/partials/recovery-codes.php'; ?>

  <div class="d-flex flex-wrap gap-2 mt-4 no-print">
    <a href="<?= e($backUrl) ?>" class="btn btn-outline-secondary"><?= e($backLabel) ?></a>
  </div>
</div>
<?php require dirname(__DIR__) . '/layout/end.php'; ?>
