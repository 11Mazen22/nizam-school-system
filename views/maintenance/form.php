<?php
/**
 * Report a fault against a registered asset.
 *
 * @var list<array<string,mixed>> $assets
 * @var int $assetId
 * @var list<string> $priorities
 * @var array<string,int> $slaHours
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('maintenance.report');
$activeNav = 'maintenance';
$pageSubtitle = __('maintenance.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-12 col-lg-8">
    <form method="post" action="/maintenance" class="card card-body">
      <?= CsrfMiddleware::field() ?>

      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="asset_id"><?= e(__('maintenance.asset')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="asset_id" name="asset_id" required>
            <option value=""><?= e(__('maintenance.choose_asset')) ?></option>
            <?php foreach ($assets as $asset): ?>
              <option value="<?= (int) $asset['id'] ?>" <?= $assetId === (int) $asset['id'] ? 'selected' : '' ?>>
                <?= e((string) $asset['asset_code']) ?> — <?= e((string) $asset['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php if ($assets === []): ?>
            <div class="form-text text-danger"><?= e(__('maintenance.no_assets')) ?></div>
          <?php endif; ?>
        </div>

        <div class="col-12">
          <label class="form-label" for="problem"><?= e(__('maintenance.problem')) ?> <span class="text-danger">*</span></label>
          <textarea class="form-control" id="problem" name="problem" rows="4" maxlength="500" required
                    placeholder="<?= e(__('maintenance.problem_placeholder')) ?>"><?= e((string) ($_POST['problem'] ?? '')) ?></textarea>
          <div class="form-text"><?= e(__('maintenance.problem_help')) ?></div>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="priority"><?= e(__('maintenance.priority')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="priority" name="priority" required>
            <?php foreach ($priorities as $priority): ?>
              <option value="<?= e($priority) ?>" <?= ($_POST['priority'] ?? 'normal') === $priority ? 'selected' : '' ?>>
                <?= e(__('maintenance.priority.' . $priority)) ?> — <?= e(__('maintenance.sla_hours', ['hours' => (int) $slaHours[$priority]])) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('maintenance.sla_help')) ?></div>
        </div>
      </div>

      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary" <?= $assets === [] ? 'disabled' : '' ?>><?= e(__('maintenance.submit')) ?></button>
        <a href="/maintenance" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>

  <div class="col-12 col-lg-4">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('maintenance.help_title')) ?></span></h2>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('maintenance.help_assign')) ?></li>
        <li><?= e(__('maintenance.help_verify')) ?></li>
        <li><?= e(__('maintenance.help_service')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
