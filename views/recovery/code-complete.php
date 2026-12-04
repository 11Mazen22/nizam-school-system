<?php
/**
 * Password reset with a recovery code completed; show the replacement set.
 *
 * @var string $username
 * @var list<string> $codes
 */
use App\Repositories\SchoolRepository;

$school = (new SchoolRepository())->full();
$schoolName = $school === null ? __('app.name') : (currentLocale() === 'ar' ? $school['name_ar'] : $school['name']);
?>
<!DOCTYPE html>
<html lang="<?= e(currentLocale()) ?>" dir="<?= e(currentDirection()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e(__('recovery.code.done_title')) ?> - <?= e($schoolName) ?></title>
<?php if (currentDirection() === 'rtl'): ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.rtl.min.css">
<?php else: ?>
  <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.min.css">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/theme.css')) ?>">
<link rel="stylesheet" href="<?= e(assetUrl('/assets/css/components.css')) ?>">
</head>
<body class="bg-light">
<main style="width:min(760px,100%);margin:0 auto;padding:2rem 1rem 3rem">
  <div class="alert alert-success">
    <?= e(__('recovery.code.done_intro', ['username' => $username])) ?>
  </div>

  <?php if ($codes !== []): ?>
    <?php $generatedAt = date('Y-m-d H:i'); require dirname(__DIR__) . '/partials/recovery-codes.php'; ?>
  <?php endif; ?>

  <div class="text-center mt-4">
    <a href="/login" class="btn btn-primary btn-lg"><?= e(__('recovery.code.back_login')) ?></a>
  </div>
</main>
<script src="/assets/vendor/jquery/jquery.min.js"></script>
<script src="/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(assetUrl('/assets/js/app.js')) ?>"></script>
<script src="<?= e(assetUrl('/assets/js/recovery-card.js')) ?>"></script>
</body>
</html>
