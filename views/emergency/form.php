<?php
/**
 * Draft an emergency plan.
 *
 * @var list<string> $types
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('emergency.new');
$activeNav = 'emergency';
$pageSubtitle = __('emergency.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';
$value = static fn (string $key, string $default = ''): string => (string) ($_POST[$key] ?? $default);
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <form method="post" action="/emergency" class="card card-body">
      <?= CsrfMiddleware::field() ?>
      <div class="mb-3">
        <label class="form-label" for="title"><?= e(__('emergency.plan_title')) ?> <span class="text-danger">*</span></label>
        <input class="form-control" id="title" name="title" maxlength="190" required value="<?= e($value('title')) ?>">
      </div>
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label" for="plan_type"><?= e(__('emergency.type')) ?> <span class="text-danger">*</span></label>
          <select class="form-select" id="plan_type" name="plan_type" required>
            <?php foreach ($types as $type): ?>
              <option value="<?= e($type) ?>" <?= $value('plan_type') === $type ? 'selected' : '' ?>><?= e(__('emergency.type.' . $type)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="version"><?= e(__('emergency.version')) ?></label>
          <input class="form-control" type="number" id="version" name="version" min="1" max="99" value="<?= e($value('version', '1')) ?>">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="next_review_on"><?= e(__('emergency.next_review')) ?></label>
          <input class="form-control" type="date" id="next_review_on" name="next_review_on" dir="ltr" value="<?= e($value('next_review_on')) ?>">
        </div>
        <div class="col-12">
          <label class="form-label" for="scope"><?= e(__('emergency.scope')) ?></label>
          <input class="form-control" id="scope" name="scope" maxlength="500" value="<?= e($value('scope')) ?>">
          <div class="form-text"><?= e(__('emergency.scope_help')) ?></div>
        </div>
        <div class="col-12">
          <label class="form-label" for="summary"><?= e(__('emergency.summary')) ?></label>
          <textarea class="form-control" id="summary" name="summary" rows="5" maxlength="2000"><?= e($value('summary')) ?></textarea>
          <div class="form-text"><?= e(__('emergency.summary_help')) ?></div>
        </div>
      </div>
      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= e(__('emergency.create')) ?></button>
        <a href="/emergency" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>
  <div class="col-12 col-xl-4">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('emergency.how_title')) ?></span></h2>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('emergency.how_draft')) ?></li>
        <li><?= e(__('emergency.how_approve')) ?></li>
        <li><?= e(__('emergency.how_drill')) ?></li>
        <li><?= e(__('emergency.how_retire')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
