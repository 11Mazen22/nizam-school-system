<?php
/**
 * One access review: the snapshot and a decision per account.
 *
 * @var array<string,mixed> $review
 * @var list<array<string,mixed>> $decisions
 * @var list<string> $decisionsList
 * @var bool $canDecide
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = (string) $review['title'];
$activeNav = 'access-reviews';
$pageSubtitle = (string) $review['reference'];
$pending = count(array_filter($decisions, static fn (array $d): bool => (string) $d['decision'] === 'pending'));
$decidable = array_values(array_filter($decisionsList, static fn (string $d): bool => $d !== 'pending'));

ob_start(); ?>
<a href="/access-reviews" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('access_reviews.back')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$tone = ['pending' => 'secondary', 'keep' => 'success', 'reduce' => 'info', 'suspend' => 'warning', 'offboard' => 'danger'];
?>

<div class="card card-body mb-4">
  <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
    <div>
      <h2 class="h4 mb-1"><?= e((string) $review['title']) ?></h2>
      <div class="small text-muted" dir="ltr"><?= e((string) $review['reference']) ?></div>
    </div>
    <div class="text-end small text-muted">
      <div><?= e(__('access_reviews.scope')) ?>: <?= e(__('access_reviews.scope.' . $review['scope'])) ?></div>
      <div><?= e(__('access_reviews.started_by')) ?>: <?= e((string) ($review['starter_name'] ?? '—')) ?></div>
      <div dir="ltr"><?= e((string) $review['started_at']) ?></div>
      <div class="mt-1">
        <span class="badge text-bg-<?= (string) $review['status'] === 'completed' ? 'success' : 'warning' ?>">
          <?= e(__('access_reviews.status.' . $review['status'])) ?>
        </span>
      </div>
    </div>
  </div>
  <?php if (!empty($review['notes'])): ?>
    <p class="small text-muted mt-3 mb-0"><?= e((string) $review['notes']) ?></p>
  <?php endif; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-md-3">
    <div class="card card-body text-center"><div class="stat-value"><?= count($decisions) ?></div><div class="small text-muted"><?= e(__('access_reviews.accounts')) ?></div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card card-body text-center"><div class="stat-value"><?= $pending ?></div><div class="small text-muted"><?= e(__('access_reviews.kpi_pending')) ?></div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card card-body text-center"><div class="stat-value"><?= count(array_filter($decisions, static fn (array $d): bool => (string) $d['decision'] === 'offboard')) ?></div><div class="small text-muted"><?= e(__('access_reviews.kpi_offboard')) ?></div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card card-body text-center"><div class="stat-value"><?= count(array_filter($decisions, static fn (array $d): bool => (string) $d['decision'] === 'keep')) ?></div><div class="small text-muted"><?= e(__('access_reviews.decision.keep')) ?></div></div>
  </div>
</div>

<?php if ($canDecide): ?>
  <div class="alert <?= $pending > 0 ? 'alert-warning' : 'alert-success' ?> d-flex align-items-center gap-2">
    <?= icon($pending > 0 ? 'clock' : 'check-circle') ?>
    <span><?= e($pending > 0 ? __('access_reviews.pending_notice', ['count' => $pending]) : __('access_reviews.ready_notice')) ?></span>
  </div>
<?php endif; ?>

<div class="table-responsive card">
  <table class="table align-middle mb-0">
    <thead>
      <tr>
        <th><?= e(__('access_reviews.account')) ?></th>
        <th><?= e(__('access_reviews.role')) ?></th>
        <th><?= e(__('access_reviews.permissions')) ?></th>
        <th><?= e(__('access_reviews.last_login')) ?></th>
        <th><?= e(__('access_reviews.mfa')) ?></th>
        <th><?= e(__('access_reviews.decision_label')) ?></th>
        <?php if ($canDecide): ?><th class="text-end"><?= e(__('common.actions')) ?></th><?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($decisions as $row): ?>
        <tr>
          <td>
            <div class="fw-semibold"><?= e((string) $row['full_name']) ?></div>
            <div class="small text-muted" dir="ltr"><?= e((string) $row['username']) ?></div>
            <?php if ((int) $row['never_signed_in'] === 1): ?>
              <span class="badge text-bg-light mt-1"><?= e(__('access_reviews.never_signed_in')) ?></span>
            <?php endif; ?>
            <?php if ((int) $row['is_active'] !== 1): ?>
              <span class="badge text-bg-secondary mt-1"><?= e(__('access_reviews.inactive')) ?></span>
            <?php endif; ?>
          </td>
          <td dir="ltr"><?= e((string) ($row['role_code'] ?? '—')) ?></td>
          <td dir="ltr"><?= (int) $row['permission_count'] ?></td>
          <td dir="ltr"><?= e($row['last_login_at'] === null ? '—' : (string) $row['last_login_at']) ?></td>
          <td>
            <span class="badge text-bg-<?= (int) $row['mfa_enabled'] === 1 ? 'success' : 'secondary' ?>">
              <?= e((int) $row['mfa_enabled'] === 1 ? __('common.yes') : __('common.no')) ?>
            </span>
          </td>
          <td>
            <span class="badge text-bg-<?= e($tone[$row['decision']] ?? 'secondary') ?>"><?= e(__('access_reviews.decision.' . $row['decision'])) ?></span>
            <?php if (!empty($row['reason'])): ?>
              <div class="small text-muted mt-1"><?= e((string) $row['reason']) ?></div>
            <?php endif; ?>
            <?php if (!empty($row['decider_name'])): ?>
              <div class="small text-muted" dir="ltr"><?= e((string) $row['decider_name']) ?> · <?= e(substr((string) $row['decided_at'], 0, 16)) ?></div>
            <?php endif; ?>
          </td>
          <?php if ($canDecide): ?>
            <td class="text-end">
              <details>
                <summary class="btn btn-sm btn-outline-primary d-inline-block"><?= e(__('access_reviews.record_decision')) ?></summary>
                <form method="post" action="/access-reviews/<?= (int) $review['id'] ?>/decisions/<?= (int) $row['user_id'] ?>" class="mt-2 text-start">
                  <?= CsrfMiddleware::field() ?>
                  <label class="form-label small" for="decision-<?= (int) $row['user_id'] ?>"><?= e(__('access_reviews.decision_label')) ?></label>
                  <select class="form-select form-select-sm mb-2" id="decision-<?= (int) $row['user_id'] ?>" name="decision" required>
                    <?php foreach ($decidable as $option): ?>
                      <option value="<?= e($option) ?>" <?= (string) $row['decision'] === $option ? 'selected' : '' ?>><?= e(__('access_reviews.decision.' . $option)) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <label class="form-label small" for="reason-<?= (int) $row['user_id'] ?>"><?= e(__('access_reviews.reason')) ?></label>
                  <input class="form-control form-control-sm mb-2" id="reason-<?= (int) $row['user_id'] ?>" name="reason"
                         maxlength="500" value="<?= e((string) ($row['reason'] ?? '')) ?>">
                  <button type="submit" class="btn btn-sm btn-primary"><?= e(__('common.save')) ?></button>
                </form>
              </details>
            </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if ($canDecide): ?>
  <div class="card card-body mt-4">
    <h2 class="h6"><?= e(__('access_reviews.complete_title')) ?></h2>
    <p class="small text-muted"><?= e(__('access_reviews.complete_help')) ?></p>
    <form method="post" action="/access-reviews/<?= (int) $review['id'] ?>/complete">
      <?= CsrfMiddleware::field() ?>
      <button type="submit" class="btn btn-success" <?= $pending > 0 ? 'disabled' : '' ?>><?= e(__('access_reviews.complete_action')) ?></button>
    </form>
  </div>
<?php else: ?>
  <div class="card card-body mt-4">
    <p class="mb-0 text-success d-flex align-items-center gap-2">
      <?= icon('check-circle') ?>
      <span><?= e(__('access_reviews.completed_notice', ['name' => (string) ($review['completer_name'] ?? '—')])) ?></span>
    </p>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
