<?php
/**
 * Plan a trip or activity.
 *
 * @var string $defaultStart
 * @var string $defaultEnd
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('trips.new');
$activeNav = 'trips';
$pageSubtitle = __('trips.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';
$value = static fn (string $key, string $default = ''): string => (string) ($_POST[$key] ?? $default);
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <form method="post" action="/trips" class="card card-body">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="title"><?= e(__('trips.title_field')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="title" name="title" maxlength="190" required value="<?= e($value('title')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="destination"><?= e(__('trips.destination')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="destination" name="destination" maxlength="190" required value="<?= e($value('destination')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="cost_per_student"><?= e(__('trips.cost')) ?></label>
          <input class="form-control" type="number" step="0.01" min="0" max="1000000" id="cost_per_student" name="cost_per_student" dir="ltr" value="<?= e($value('cost_per_student')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="starts_at"><?= e(__('trips.starts_at')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" type="datetime-local" id="starts_at" name="starts_at" dir="ltr" required value="<?= e($value('starts_at', $defaultStart)) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="ends_at"><?= e(__('trips.ends_at')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" type="datetime-local" id="ends_at" name="ends_at" dir="ltr" required value="<?= e($value('ends_at', $defaultEnd)) ?>">
        </div>
        <div class="col-12">
          <label class="form-label" for="purpose"><?= e(__('trips.purpose')) ?></label>
          <textarea class="form-control" id="purpose" name="purpose" rows="4" maxlength="4000"><?= e($value('purpose')) ?></textarea>
        </div>
      </div>
      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= e(__('trips.create')) ?></button>
        <a href="/trips" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>
  <div class="col-12 col-xl-4">
    <div class="card card-body h-100">
      <div class="d-flex align-items-center gap-2 mb-2"><?= icon('info-circle') ?><strong><?= e(__('trips.form_help_title')) ?></strong></div>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('trips.form_help_1')) ?></li>
        <li><?= e(__('trips.form_help_2')) ?></li>
        <li><?= e(__('trips.form_help_3')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
