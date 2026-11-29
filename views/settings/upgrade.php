<?php
/**
 * Upgrade safety (REQ-24.3 / REQ-R.4).
 *
 * @var list<string> $pending
 * @var list<string> $applied
 * @var ?string $current
 * @var int $totalFiles
 * @var bool $requiresBackup
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('upgrade.title');
$activeNav = 'settings';
$pageSubtitle = __('upgrade.subtitle');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="n-settings-card">
  <div class="n-settings-card-head">
    <h2><?= e(__('upgrade.schema_title')) ?></h2>
    <p><?= e(__('upgrade.schema_subtitle')) ?></p>
  </div>
  <div class="n-settings-card-body">
    <dl class="row small mb-4">
      <dt class="col-sm-4"><?= e(__('upgrade.current')) ?></dt>
      <dd class="col-sm-8 font-monospace" dir="ltr"><?= e($current ?? __('upgrade.not_installed')) ?></dd>
      <dt class="col-sm-4"><?= e(__('upgrade.applied_count')) ?></dt>
      <dd class="col-sm-8"><?= e((string) count($applied)) ?> / <?= e((string) $totalFiles) ?></dd>
      <dt class="col-sm-4"><?= e(__('upgrade.pending_count')) ?></dt>
      <dd class="col-sm-8"><?= e((string) count($pending)) ?></dd>
    </dl>

    <?php if ($pending === []): ?>
      <div class="alert alert-success mb-0"><?= e(__('upgrade.up_to_date')) ?></div>
    <?php else: ?>
      <div class="alert alert-warning small"><?= e(__('upgrade.backup_notice')) ?></div>
      <ol class="small font-monospace" dir="ltr">
        <?php foreach ($pending as $migration): ?>
          <li><?= e($migration) ?></li>
        <?php endforeach; ?>
      </ol>
      <form method="post" action="/settings/upgrade/apply">
        <?= CsrfMiddleware::field() ?>
        <button type="submit" class="btn btn-primary">
          <?= icon('shield-check') ?> <?= e(__('upgrade.apply')) ?>
        </button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
