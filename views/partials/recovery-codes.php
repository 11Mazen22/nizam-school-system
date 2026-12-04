<?php
/**
 * The one and only view of a fresh recovery-code set.
 *
 * @var list<string> $codes
 * @var string $username
 * @var string $generatedAt
 */
?>
<div class="card border-0 shadow-sm" id="recovery-codes">
  <div class="card-body p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
      <div>
        <h2 class="h4 mb-1"><?= e(__('security.codes_title')) ?></h2>
        <p class="text-muted mb-0"><?= e(__('security.codes_intro', ['count' => count($codes)])) ?></p>
      </div>
      <div class="d-flex gap-2 no-print">
        <button type="button" class="btn btn-outline-secondary" data-print-temp>
          <?= icon('printer', 'n-icon-sm') ?>
          <span><?= e(__('security.print')) ?></span>
        </button>
        <button type="button" class="btn btn-outline-secondary" data-copy-text="<?= e(implode("\n", $codes)) ?>" data-copy-label="<?= e(__('security.copy_all')) ?>" data-copied-label="<?= e(__('app.copied')) ?>">
          <?= icon('copy', 'n-icon-sm') ?>
          <span><?= e(__('security.copy_all')) ?></span>
        </button>
      </div>
    </div>

    <div class="mb-3 small text-muted">
      <?= e(__('security.codes_for', ['username' => $username, 'date' => $generatedAt])) ?>
    </div>

    <div class="row g-2" dir="ltr">
      <?php foreach ($codes as $code): ?>
        <div class="col-12 col-sm-6">
          <div class="border rounded px-3 py-2 font-monospace text-center" style="letter-spacing:.08em;color:var(--n-ink)"><?= e($code) ?></div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="alert alert-warning mt-3 mb-0 small">
      <?= e(__('security.codes_warning')) ?>
    </div>
  </div>
</div>
