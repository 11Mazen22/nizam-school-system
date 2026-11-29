<?php
/**
 * One emergency plan: approval, drills and retirement.
 *
 * @var array<string,mixed> $plan
 * @var list<array<string,mixed>> $drills
 * @var list<string> $outcomes
 * @var bool $canManage @var bool $canApprove
 * @var string $today
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = (string) $plan['title'];
$activeNav = 'emergency';
$pageSubtitle = (string) $plan['reference'];
$status = (string) $plan['status'];
$tone = ['draft' => 'secondary', 'approved' => 'success', 'retired' => 'danger'];
$overdue = $status === 'approved' && !empty($plan['next_review_on']) && (string) $plan['next_review_on'] < $today;
$outcomeTone = ['completed' => 'success', 'partial' => 'warning', 'aborted' => 'danger'];

ob_start(); ?>
<a href="/emergency" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('emergency.back')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="card card-body mb-4">
  <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
    <div>
      <h2 class="h4 mb-1"><?= e((string) $plan['title']) ?></h2>
      <div class="small text-muted" dir="ltr"><?= e((string) $plan['reference']) ?> · v<?= (int) $plan['version'] ?></div>
      <div class="small text-muted mt-1">
        <?= e(__('emergency.type.' . $plan['plan_type'])) ?>
        <?php if (!empty($plan['scope'])): ?> · <?= e((string) $plan['scope']) ?><?php endif; ?>
      </div>
    </div>
    <div class="text-end small text-muted">
      <span class="badge text-bg-<?= e($tone[$status] ?? 'secondary') ?>"><?= e(__('emergency.status.' . $status)) ?></span>
      <?php if ($overdue): ?>
        <span class="badge text-bg-danger ms-1"><?= e(__('emergency.overdue')) ?></span>
      <?php endif; ?>
      <div class="mt-2"><?= e(__('emergency.created_by')) ?>: <?= e((string) ($plan['creator_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $plan['created_at']) ?></span></div>
      <?php if (!empty($plan['approved_at'])): ?>
        <div><?= e(__('emergency.approved_by')) ?>: <?= e((string) ($plan['approver_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $plan['approved_at']) ?></span></div>
      <?php endif; ?>
      <?php if (!empty($plan['next_review_on'])): ?>
        <div><?= e(__('emergency.next_review')) ?>: <span dir="ltr" class="<?= $overdue ? 'text-danger fw-semibold' : '' ?>"><?= e((string) $plan['next_review_on']) ?></span></div>
      <?php endif; ?>
      <?php if (!empty($plan['retired_at'])): ?>
        <div><?= e(__('emergency.retired_by')) ?>: <?= e((string) ($plan['retirer_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $plan['retired_at']) ?></span></div>
        <div><?= e(__('emergency.retire_reason')) ?>: <?= e((string) ($plan['retire_reason'] ?? '')) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!empty($plan['summary'])): ?>
    <p class="mt-3 mb-0"><?= nl2br(e((string) $plan['summary'])) ?></p>
  <?php endif; ?>

  <?php if ($status === 'draft' && $canApprove): ?>
    <form method="post" action="/emergency/<?= (int) $plan['id'] ?>/approve" class="mt-3">
      <?= CsrfMiddleware::field() ?>
      <button type="submit" class="btn btn-success d-inline-flex align-items-center gap-2"><?= icon('shield-check') ?><?= e(__('emergency.approve')) ?></button>
      <div class="form-text"><?= e(__('emergency.approve_help')) ?></div>
    </form>
  <?php endif; ?>

  <?php if ($status === 'approved' && $canApprove): ?>
    <details class="mt-3">
      <summary class="btn btn-sm btn-outline-danger"><?= e(__('emergency.retire')) ?></summary>
      <form method="post" action="/emergency/<?= (int) $plan['id'] ?>/retire" class="mt-2">
        <?= CsrfMiddleware::field() ?>
        <label class="form-label small" for="retire-reason"><?= e(__('emergency.retire_reason')) ?></label>
        <textarea class="form-control mb-2" id="retire-reason" name="reason" rows="2" maxlength="500" required></textarea>
        <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('emergency.retire_confirm')) ?></button>
      </form>
    </details>
  <?php endif; ?>
</div>

<div class="card card-body mb-4">
  <h2 class="h6 d-flex align-items-center gap-2"><?= icon('clipboard-list') ?><span><?= e(__('emergency.drill_log')) ?></span></h2>
  <?php if ($drills === []): ?>
    <p class="small text-muted mb-0 mt-2"><?= e(__('emergency.no_drills')) ?></p>
  <?php else: ?>
    <div class="table-responsive mt-2">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('emergency.drilled_on')) ?></th>
            <th><?= e(__('emergency.outcome')) ?></th>
            <th><?= e(__('emergency.participants')) ?></th>
            <th><?= e(__('emergency.duration')) ?></th>
            <th><?= e(__('emergency.findings')) ?></th>
            <th><?= e(__('emergency.recorded_by')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($drills as $drill): ?>
            <tr>
              <td dir="ltr"><?= e((string) $drill['drilled_on']) ?></td>
              <td><span class="badge text-bg-<?= e($outcomeTone[$drill['outcome']] ?? 'secondary') ?>"><?= e(__('emergency.outcome.' . $drill['outcome'])) ?></span></td>
              <td dir="ltr"><?= $drill['participants'] === null ? '—' : (int) $drill['participants'] ?></td>
              <td dir="ltr"><?= $drill['duration_minutes'] === null ? '—' : (int) $drill['duration_minutes'] . ' min' ?></td>
              <td class="small">
                <?= e((string) ($drill['findings'] ?? '—')) ?>
                <?php if (!empty($drill['follow_up'])): ?>
                  <div class="text-muted"><?= e(__('emergency.follow_up')) ?>: <?= e((string) $drill['follow_up']) ?></div>
                <?php endif; ?>
              </td>
              <td class="small"><?= e((string) ($drill['recorder_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $drill['created_at']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if ($status === 'approved' && $canManage): ?>
  <div class="card card-body">
    <h2 class="h6 d-flex align-items-center gap-2"><?= icon('plus') ?><span><?= e(__('emergency.add_drill')) ?></span></h2>
    <form method="post" action="/emergency/<?= (int) $plan['id'] ?>/drills" class="row g-2 mt-1">
      <?= CsrfMiddleware::field() ?>
      <div class="col-12 col-md-3">
        <label class="form-label small" for="drilled_on"><?= e(__('emergency.drilled_on')) ?> <span class="text-danger">*</span></label>
        <input class="form-control" type="date" id="drilled_on" name="drilled_on" dir="ltr" max="<?= e($today) ?>" required>
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label small" for="outcome"><?= e(__('emergency.outcome')) ?> <span class="text-danger">*</span></label>
        <select class="form-select" id="outcome" name="outcome" required>
          <?php foreach ($outcomes as $outcome): ?>
            <option value="<?= e($outcome) ?>"><?= e(__('emergency.outcome.' . $outcome)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small" for="participants"><?= e(__('emergency.participants')) ?></label>
        <input class="form-control" type="number" id="participants" name="participants" min="0" max="100000" dir="ltr">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small" for="duration_minutes"><?= e(__('emergency.duration')) ?></label>
        <input class="form-control" type="number" id="duration_minutes" name="duration_minutes" min="1" max="1440" dir="ltr">
      </div>
      <div class="col-12 col-md-2">
        <label class="form-label small" for="zones"><?= e(__('emergency.zones')) ?></label>
        <input class="form-control" id="zones" name="zones" maxlength="500">
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label small" for="findings"><?= e(__('emergency.findings')) ?></label>
        <textarea class="form-control" id="findings" name="findings" rows="2" maxlength="4000"></textarea>
        <div class="form-text"><?= e(__('emergency.findings_help')) ?></div>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label small" for="follow_up"><?= e(__('emergency.follow_up')) ?></label>
        <textarea class="form-control" id="follow_up" name="follow_up" rows="2" maxlength="2000"></textarea>
      </div>
      <div class="col-12">
        <button type="submit" class="btn btn-primary"><?= e(__('emergency.save_drill')) ?></button>
      </div>
    </form>
  </div>
<?php elseif ($status === 'draft'): ?>
  <div class="alert alert-secondary"><?= e(__('emergency.drill_needs_approval')) ?></div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
