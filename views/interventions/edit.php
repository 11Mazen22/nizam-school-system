<?php
/**
 * Correct a support plan's own metadata: what was observed, the target and the
 * review date. The follow-up log is append-only and is not editable here.
 *
 * @var array<string,mixed> $plan
 */
use App\Middleware\CsrfMiddleware;

$id = (int) $plan['id'];
$pageTitle = __('interventions.edit');
$activeNav = 'interventions';
$pageSubtitle = __('interventions.edit_subtitle');

ob_start(); ?>
<a href="/interventions/<?= $id ?>" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e((string) $plan['full_name']) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<form method="post" action="/interventions/<?= $id ?>" class="n-form-panel">
  <?= CsrfMiddleware::field() ?>

  <div class="row g-3">
    <div class="col-12">
      <label class="form-label" for="editConcern"><?= e(__('interventions.concern')) ?></label>
      <textarea id="editConcern" name="concern" class="form-control" rows="4" maxlength="4000" required><?= e((string) $plan['concern']) ?></textarea>
      <div class="form-text"><?= e(__('interventions.concern_hint')) ?></div>
    </div>

    <div class="col-md-6">
      <label class="form-label" for="editTarget"><?= e(__('interventions.target')) ?></label>
      <input type="text" id="editTarget" name="target" class="form-control" maxlength="255"
             value="<?= e((string) $plan['target']) ?>" required>
    </div>

    <div class="col-md-6">
      <label class="form-label" for="editReview"><?= e(__('interventions.review_on')) ?></label>
      <input type="date" id="editReview" name="review_on" class="form-control"
             value="<?= e((string) ($plan['review_on'] ?? '')) ?>">
      <div class="form-text"><?= e(__('interventions.review_hint')) ?></div>
    </div>
  </div>

  <div class="alert alert-info d-flex gap-2 align-items-start mt-4" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('interventions.edit_note')) ?></div>
  </div>

  <div class="d-flex flex-wrap gap-2 mt-3">
    <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('common.save')) ?></button>
    <a href="/interventions/<?= $id ?>" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
  </div>
</form>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
