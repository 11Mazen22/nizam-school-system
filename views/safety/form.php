<?php
/**
 * Start a safety inspection.
 *
 * @var list<string> $areas
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('safety.new');
$activeNav = 'safety';
$pageSubtitle = __('safety.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';
$value = static fn (string $key, string $default = ''): string => (string) ($_POST[$key] ?? $default);
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <form method="post" action="/safety" class="card card-body">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-3">
        <div class="col-12 col-md-5">
          <label class="form-label" for="area"><?= e(__('safety.area')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="area" name="area" required>
            <?php foreach ($areas as $area): ?>
              <option value="<?= e($area) ?>" <?= $value('area') === $area ? 'selected' : '' ?>><?= e(__('safety.area.' . $area)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="inspected_on"><?= e(__('safety.inspected_on')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" type="date" id="inspected_on" name="inspected_on" dir="ltr" max="<?= e(date('Y-m-d')) ?>" required value="<?= e($value('inspected_on', date('Y-m-d'))) ?>">
        </div>
        <div class="col-12">
          <label class="form-label" for="summary"><?= e(__('safety.summary')) ?></label>
          <textarea class="form-control" id="summary" name="summary" rows="4" maxlength="2000"><?= e($value('summary')) ?></textarea>
        </div>
      </div>
      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= e(__('safety.create')) ?></button>
        <a href="/safety" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>
  <div class="col-12 col-xl-4">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('safety.how_title')) ?></span></h2>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('safety.how_check')) ?></li>
        <li><?= e(__('safety.how_finding')) ?></li>
        <li><?= e(__('safety.how_correct')) ?></li>
        <li><?= e(__('safety.how_close')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
