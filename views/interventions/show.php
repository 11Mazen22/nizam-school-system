<?php
/**
 * One support plan: the concern, the target, the dated follow-up log and the
 * closure. Evidence lives in attendance / assessments / behaviour and is never
 * recalculated here.
 *
 * @var array<string,mixed> $plan
 * @var list<array<string,mixed>> $updates
 * @var list<string> $progressOptions
 * @var bool $canManage
 */
use App\Middleware\CsrfMiddleware;

$id = (int) $plan['id'];
$isOpen = in_array((string) $plan['status'], ['open', 'monitoring'], true);
$pageTitle = (string) $plan['full_name'];
$activeNav = 'interventions';
$pageSubtitle = __('interventions.plan_subtitle');
$badge = match ((string) $plan['status']) {
    'open' => 'primary',
    'monitoring' => 'info',
    'achieved' => 'success',
    default => 'secondary',
};
$today = date('Y-m-d');

ob_start(); ?>
<a href="/interventions" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('interventions.title')) ?></span>
</a>
<?php if (hasPermission('students.view')): ?>
  <a href="/students/<?= (int) $plan['student_id'] ?>" class="btn btn-outline-primary d-inline-flex align-items-center gap-2">
    <?= icon('users') ?>
    <span><?= e(__('interventions.student_profile')) ?></span>
  </a>
<?php endif; ?>
<?php if ($canManage && $isOpen): ?>
  <a href="/interventions/<?= $id ?>/edit" class="btn btn-ghost d-inline-flex align-items-center gap-2">
    <?= icon('edit') ?>
    <span><?= e(__('interventions.edit')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <span class="badge text-bg-<?= $badge ?>"><?= e(__('interventions.status_' . (string) $plan['status'])) ?></span>
  <span class="badge text-bg-light border"><?= e(__('interventions.reason_' . (string) $plan['reason'])) ?></span>
  <?php if (!empty($plan['class_name'])): ?>
    <span class="badge text-bg-light border"><?= e((string) $plan['class_name']) ?></span>
  <?php endif; ?>
  <?php if (!empty($plan['subject_en'])): ?>
    <span class="badge text-bg-light border"><?= e(currentLocale() === 'ar' ? (string) $plan['subject_ar'] : (string) $plan['subject_en']) ?></span>
  <?php endif; ?>
  <span class="badge text-bg-light border"><?= e(__('interventions.started_on')) ?>: <span dir="ltr"><?= e((string) $plan['started_on']) ?></span></span>
  <?php if ($plan['review_on'] !== null): ?>
    <span class="badge text-bg-<?= $plan['review_overdue'] ? 'warning' : 'light border' ?>"><?= e(__('interventions.review_on')) ?>: <span dir="ltr"><?= e((string) $plan['review_on']) ?></span></span>
  <?php endif; ?>
  <span class="badge text-bg-light border"><?= e(__('interventions.days_open')) ?>: <span dir="ltr"><?= (int) $plan['days_open'] ?></span></span>
  <?php if (!empty($plan['owner_name'])): ?>
    <span class="badge text-bg-light border"><?= e(__('interventions.owner')) ?>: <?= e((string) $plan['owner_name']) ?></span>
  <?php endif; ?>
</div>

<?php if ($plan['review_overdue']): ?>
  <div class="alert alert-warning d-flex gap-2 align-items-start" role="status">
    <?= icon('alert-triangle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('interventions.overdue_hint')) ?></div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-lg-4">
    <div class="card h-100"><div class="card-body">
      <div class="small text-muted mb-1"><?= e(__('interventions.concern')) ?></div>
      <div><?= nl2br(e((string) $plan['concern'])) ?></div>
    </div></div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100"><div class="card-body">
      <div class="small text-muted mb-1"><?= e(__('interventions.baseline')) ?></div>
      <div><?= $plan['baseline'] === null || (string) $plan['baseline'] === '' ? '—' : e((string) $plan['baseline']) ?></div>
    </div></div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100"><div class="card-body">
      <div class="small text-muted mb-1"><?= e(__('interventions.target')) ?></div>
      <div class="fw-semibold"><?= e((string) $plan['target']) ?></div>
    </div></div>
  </div>
</div>

<?php if (!$isOpen && $plan['outcome'] !== null): ?>
  <div class="card mb-3">
    <div class="card-header">
      <?= icon('check-circle') ?>
      <span><?= e(__('interventions.outcome')) ?></span>
      <?php if ($plan['closed_on'] !== null): ?>
        <span class="badge text-bg-light border ms-auto" dir="ltr"><?= e((string) $plan['closed_on']) ?></span>
      <?php endif; ?>
    </div>
    <div class="card-body"><?= nl2br(e((string) $plan['outcome'])) ?></div>
  </div>
<?php endif; ?>

<div class="card mb-3">
  <div class="card-header"><?= icon('list') ?><span><?= e(__('interventions.follow_up_log')) ?></span></div>
  <?php if ($updates === []): ?>
    <div class="card-body"><p class="text-muted small mb-0"><?= e(__('interventions.no_updates')) ?></p></div>
  <?php else: ?>
    <div class="card-body">
      <ul class="list-unstyled mb-0">
        <?php foreach ($updates as $update): ?>
          <?php
            $tone = match ((string) $update['progress']) {
                'improved' => 'success',
                'concern' => 'warning',
                'no_change' => 'secondary',
                default => 'info',
            };
          ?>
          <li class="py-2 border-bottom">
            <div class="d-flex flex-wrap gap-2 align-items-center">
              <span dir="ltr" class="small text-muted"><?= e((string) $update['recorded_on']) ?></span>
              <span class="badge text-bg-<?= $tone ?>"><?= e(__('interventions.progress_' . (string) $update['progress'])) ?></span>
              <?php if (!empty($update['recorded_by_name'])): ?>
                <span class="small text-muted"><?= e((string) $update['recorded_by_name']) ?></span>
              <?php endif; ?>
            </div>
            <div class="mt-1"><?= nl2br(e((string) $update['note'])) ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
</div>

<?php if ($canManage && $isOpen): ?>
  <div class="row g-3">
    <div class="col-lg-7">
      <div class="card h-100">
        <div class="card-header"><?= icon('plus') ?><span><?= e(__('interventions.add_follow_up')) ?></span></div>
        <div class="card-body">
          <form method="post" action="/interventions/<?= $id ?>/updates">
            <?= CsrfMiddleware::field() ?>
            <div class="mb-2">
              <label class="form-label" for="updateNote"><?= e(__('interventions.note')) ?></label>
              <textarea id="updateNote" name="note" class="form-control" rows="3" maxlength="2000" required></textarea>
            </div>
            <div class="row g-2">
              <div class="col-sm-6">
                <label class="form-label" for="updateProgress"><?= e(__('interventions.progress')) ?></label>
                <select id="updateProgress" name="progress" class="form-select">
                  <?php foreach ($progressOptions as $progress): ?>
                    <option value="<?= e($progress) ?>"><?= e(__('interventions.progress_' . $progress)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-sm-6">
                <label class="form-label" for="updateDate"><?= e(__('interventions.recorded_on')) ?></label>
                <input type="date" id="updateDate" name="recorded_on" class="form-control" value="<?= e($today) ?>" required>
              </div>
            </div>
            <button type="submit" class="btn btn-primary mt-3"><?= icon('check') ?><?= e(__('interventions.save_follow_up')) ?></button>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card h-100">
        <div class="card-header"><?= icon('lock') ?><span><?= e(__('interventions.close_plan')) ?></span></div>
        <div class="card-body">
          <form method="post" action="/interventions/<?= $id ?>/close">
            <?= CsrfMiddleware::field() ?>
            <div class="mb-2">
              <label class="form-label" for="closeOutcome"><?= e(__('interventions.outcome')) ?></label>
              <textarea id="closeOutcome" name="outcome" class="form-control" rows="3" maxlength="4000" required></textarea>
            </div>
            <div class="row g-2">
              <div class="col-sm-6">
                <label class="form-label" for="closeResult"><?= e(__('interventions.result')) ?></label>
                <select id="closeResult" name="result" class="form-select">
                  <option value="achieved"><?= e(__('interventions.status_achieved')) ?></option>
                  <option value="closed" selected><?= e(__('interventions.status_closed')) ?></option>
                </select>
              </div>
              <div class="col-sm-6">
                <label class="form-label" for="closeDate"><?= e(__('interventions.closed_on')) ?></label>
                <input type="date" id="closeDate" name="closed_on" class="form-control" value="<?= e($today) ?>" required>
              </div>
            </div>
            <button type="submit" class="btn btn-outline-dark mt-3"><?= icon('lock') ?><?= e(__('interventions.close_plan')) ?></button>
          </form>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
