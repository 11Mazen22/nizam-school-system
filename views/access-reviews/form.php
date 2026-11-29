<?php
/**
 * Start an access review.
 *
 * @var list<string> $scopes
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('access_reviews.new');
$activeNav = 'access-reviews';
$pageSubtitle = __('access_reviews.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <form method="post" action="/access-reviews" class="card card-body">
      <?= CsrfMiddleware::field() ?>
      <div class="mb-3">
        <label class="form-label" for="title"><?= e(__('access_reviews.review_title')) ?> <span class="text-danger">*</span></label>
        <input class="form-control" id="title" name="title" maxlength="190" required
               value="<?= e((string) ($_POST['title'] ?? '')) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label" for="scope"><?= e(__('access_reviews.scope')) ?> <span class="text-danger">*</span></label>
        <select class="form-select" id="scope" name="scope" required>
          <?php foreach ($scopes as $scope): ?>
            <option value="<?= e($scope) ?>" <?= (string) ($_POST['scope'] ?? 'all') === $scope ? 'selected' : '' ?>>
              <?= e(__('access_reviews.scope.' . $scope)) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="form-text"><?= e(__('access_reviews.scope_help')) ?></div>
      </div>
      <div class="mb-3">
        <label class="form-label" for="notes"><?= e(__('access_reviews.notes')) ?></label>
        <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="500"><?= e((string) ($_POST['notes'] ?? '')) ?></textarea>
      </div>
      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary"><?= e(__('access_reviews.start')) ?></button>
        <a href="/access-reviews" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>
  <div class="col-12 col-xl-4">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('access_reviews.help_title')) ?></span></h2>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('access_reviews.help_snapshot')) ?></li>
        <li><?= e(__('access_reviews.help_reason')) ?></li>
        <li><?= e(__('access_reviews.help_complete')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
