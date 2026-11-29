<?php
/**
 * Open an offboarding case.
 *
 * @var list<array<string,mixed>> $users
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('offboarding.new');
$activeNav = 'offboarding';
$pageSubtitle = __('offboarding.form_subtitle');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <form method="post" action="/offboarding" class="card card-body">
      <?= CsrfMiddleware::field() ?>
      <div class="mb-3">
        <label class="form-label" for="user_id"><?= e(__('offboarding.person')) ?> <span class="text-danger">*</span></label>
        <select class="form-select" id="user_id" name="user_id" required>
          <option value=""><?= e(__('offboarding.choose_person')) ?></option>
          <?php foreach ($users as $user): ?>
            <option value="<?= (int) $user['id'] ?>" <?= (int) ($_POST['user_id'] ?? 0) === (int) $user['id'] ? 'selected' : '' ?>>
              <?= e((string) $user['full_name']) ?> (<?= e((string) $user['username']) ?>) — <?= e((string) $user['role_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label" for="last_working_day"><?= e(__('offboarding.last_working_day')) ?></label>
        <input class="form-control" type="date" id="last_working_day" name="last_working_day" dir="ltr"
               value="<?= e((string) ($_POST['last_working_day'] ?? '')) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label" for="reason"><?= e(__('offboarding.reason')) ?> <span class="text-danger">*</span></label>
        <textarea class="form-control" id="reason" name="reason" rows="3" maxlength="500" required><?= e((string) ($_POST['reason'] ?? '')) ?></textarea>
      </div>
      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary"><?= e(__('offboarding.open')) ?></button>
        <a href="/offboarding" class="btn btn-outline-secondary"><?= e(__('common.cancel')) ?></a>
      </div>
    </form>
  </div>
  <div class="col-12 col-xl-4">
    <div class="card card-body h-100">
      <h2 class="h6 d-flex align-items-center gap-2"><?= icon('info-circle') ?><span><?= e(__('offboarding.help_title')) ?></span></h2>
      <ul class="small text-muted mb-0 ps-3">
        <li><?= e(__('offboarding.help_checklist')) ?></li>
        <li><?= e(__('offboarding.help_revoke')) ?></li>
        <li><?= e(__('offboarding.help_cancel')) ?></li>
      </ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
