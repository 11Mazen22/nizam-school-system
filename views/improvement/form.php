<?php
/**
 * Create an improvement plan.
 *
 * @var list<array<string,mixed>> $users
 * @var list<array<string,mixed>> $years
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('improvement.new');
$activeNav = 'improvement';
$pageSubtitle = __('improvement.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <form method="post" action="/improvement" class="card card-body">
      <?= CsrfMiddleware::field() ?>
      <div class="mb-3">
        <label class="form-label" for="title"><?= e(__('improvement.plan_title')) ?> <span class="text-danger">*</span></label>
        <input class="form-control" id="title" name="title" maxlength="190" required
               value="<?= e((string) ($_POST['title'] ?? '')) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label" for="summary"><?= e(__('improvement.summary')) ?></label>
        <textarea class="form-control" id="summary" name="summary" rows="4" maxlength="2000"><?= e((string) ($_POST['summary'] ?? '')) ?></textarea>
        <div class="form-text"><?= e(__('improvement.summary_help')) ?></div>
      </div>
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label" for="academic_year_id"><?= e(__('improvement.academic_year')) ?></label>
          <select class="form-select" id="academic_year_id" name="academic_year_id">
            <option value=""><?= e(__('improvement.no_year')) ?></option>
            <?php foreach ($years as $year): ?>
              <option value="<?= (int) $year['id'] ?>" <?= (int) ($_POST['academic_year_id'] ?? 0) === (int) $year['id'] ? 'selected' : '' ?>>
                <?= e((string) $year['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="owner_id"><?= e(__('improvement.owner')) ?></label>
          <select class="form-select" id="owner_id" name="owner_id">
            <option value=""><?= e(__('improvement.no_owner')) ?></option>
            <?php foreach ($users as $user): ?>
              <option value="<?= (int) $user['id'] ?>" <?= (int) ($_POST['owner_id'] ?? 0) === (int) $user['id'] ? 'selected' : '' ?>>
                <?= e((string) $user['full_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><?= e(__('improvement.create')) ?></button>
        <a href="/improvement" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>
  <div class="col-12 col-xl-4">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('improvement.how_title')) ?></span></h2>
      <ol class="small text-muted mb-0 ps-3">
        <li><?= e(__('improvement.how_goal')) ?></li>
        <li><?= e(__('improvement.how_action')) ?></li>
        <li><?= e(__('improvement.how_evidence')) ?></li>
        <li><?= e(__('improvement.how_review')) ?></li>
      </ol>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
