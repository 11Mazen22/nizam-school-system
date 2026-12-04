<?php
/**
 * Recovery officer queue.
 *
 * Two people are involved on purpose: the officer who verifies identity, and
 * a different officer who approves. The page shows both, so an approval that
 * skipped verification or doubled up the same person is visible rather than
 * silent. Approval mints a single-use code shown exactly once.
 *
 * @var list<array<string,mixed>> $requests
 * @var array{pending:int,verified:int,issued:int,awaiting:int} $counts
 * @var int    $viewerId
 * @var string|null $issuedCode
 * @var string|null $issuedPrefix
 * @var string|null $issuedUser
 * @var string|null $issuedExpires
 * @var bool   $requestsAvailable
 */
use App\Middleware\CsrfMiddleware;

$issuedCode ??= null;
$issuedPrefix ??= null;
$issuedUser ??= null;
$issuedExpires ??= null;
$requestsAvailable ??= true;
$viewerId ??= (int) ($_SESSION['user_id'] ?? 0);
$counts ??= ['pending' => 0, 'verified' => 0, 'issued' => 0, 'awaiting' => 0];

$pageTitle = __('recovery_request.queue_title');
$activeNav = 'recovery-queue';
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('recovery_request.queue_desc')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<div class="n-grades-stats-mini">
  <div class="n-stat-mini">
    <span class="n-stat-mini-value"><?= (int) $counts['pending'] ?></span>
    <span class="n-stat-mini-label"><?= e(__('recovery_request.stat_pending')) ?></span>
  </div>
  <div class="n-stat-mini">
    <span class="n-stat-mini-value"><?= (int) $counts['verified'] ?></span>
    <span class="n-stat-mini-label"><?= e(__('recovery_request.stat_verified')) ?></span>
  </div>
  <div class="n-stat-mini">
    <span class="n-stat-mini-value"><?= (int) $counts['awaiting'] ?></span>
    <span class="n-stat-mini-label"><?= e(__('recovery_request.stat_awaiting')) ?></span>
  </div>
</div>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>
<style>
  /* Bootstrap paints every <code> pink; a reference and an issued recovery
     code are ink, not accent, so they read as data rather than a link. */
  .n-recovery-code { color: var(--n-ink, #172033); }
</style>

<?php if ($issuedCode !== null): ?>
  <div class="card mb-4 border-success">
    <div class="card-body">
      <h2 class="h5 mb-2"><?= e(__('recovery_request.issued_title')) ?></h2>
      <p class="mb-2"><?= e(__('recovery_request.issued_for', ['person' => (string) $issuedUser])) ?></p>
      <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <code class="fs-5 fw-bold n-recovery-code" dir="ltr" style="letter-spacing:.08em"><?= e((string) $issuedCode) ?></code>
        <span class="badge text-bg-light" dir="ltr"><?= e((string) $issuedPrefix) ?></span>
      </div>
      <p class="mb-1 small text-muted"><?= e(__('recovery_request.issued_help', ['expires' => (string) $issuedExpires])) ?></p>
      <p class="mb-0 small text-muted"><?= e(__('recovery_request.issued_once')) ?></p>
    </div>
  </div>
<?php endif; ?>

<?php if (!$requestsAvailable): ?>
  <div class="alert alert-warning"><?= e(__('recovery_request.error.unavailable')) ?></div>
<?php elseif (empty($requests)): ?>
  <div class="card">
    <div class="card-body">
      <div class="n-empty py-4">
        <?= icon('shield-check') ?>
        <p class="mb-1 fw-semibold"><?= e(__('recovery_request.empty_title')) ?></p>
        <p class="text-muted mb-0"><?= e(__('recovery_request.empty_body')) ?></p>
      </div>
    </div>
  </div>
<?php else: ?>
  <div class="card">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th><?= e(__('recovery_request.col_reference')) ?></th>
              <th><?= e(__('recovery_request.col_requester')) ?></th>
              <th><?= e(__('recovery_request.col_account')) ?></th>
              <th><?= e(__('recovery_request.col_status')) ?></th>
              <th><?= e(__('recovery_request.col_officers')) ?></th>
              <th class="text-end"><?= e(__('recovery_request.col_actions')) ?></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($requests as $row): ?>
            <?php
              $status = (string) ($row['effective_status'] ?? $row['status']);
              $statusTone = match ($status) {
                  'pending' => 'warning',
                  'verified' => 'info',
                  'approved' => 'primary',
                  'redeemed' => 'success',
                  'rejected', 'expired' => 'secondary',
                  default => 'secondary',
              };
              $verifiedBy = $row['verified_by'] === null ? null : (int) $row['verified_by'];
              $isVerifier = $verifiedBy !== null && $verifiedBy === $viewerId;
              $username = (string) ($row['username'] ?? '');
              $canVerify = (string) $row['status'] === 'pending';
              $canApprove = (string) $row['status'] === 'verified' && !$isVerifier && $row['user_id'] !== null;
            ?>
            <tr>
              <td><code class="n-recovery-code" dir="ltr"><?= e((string) $row['reference']) ?></code></td>
              <td>
                <div class="fw-semibold"><?= e((string) ($row['requester_name'] ?? '')) ?></div>
                <div class="small text-muted" dir="ltr"><?= e((string) $row['claimed_identifier']) ?></div>
                <?php if (!empty($row['contact_note'])): ?>
                  <div class="small text-muted"><?= e((string) $row['contact_note']) ?></div>
                <?php endif; ?>
                <?php if (!empty($row['reason'])): ?>
                  <div class="small text-muted"><?= e((string) $row['reason']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($username !== ''): ?>
                  <div class="fw-semibold" dir="ltr"><?= e($username) ?></div>
                  <div class="small text-muted"><?= e((string) ($row['full_name'] ?? '')) ?></div>
                <?php else: ?>
                  <span class="text-muted small"><?= e(__('recovery_request.account_unresolved')) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge text-bg-<?= e($statusTone) ?>"><?= e(__('recovery_request.status.' . $status)) ?></span>
                <div class="small text-muted"><?= e((string) $row['requested_at']) ?></div>
              </td>
              <td class="small">
                <div><?= e(__('recovery_request.officer_verified')) ?>:
                  <strong><?= $verifiedBy === null ? '—' : '#' . $verifiedBy ?></strong></div>
                <div><?= e(__('recovery_request.officer_approved')) ?>:
                  <strong><?= $row['approved_by'] === null ? '—' : '#' . (int) $row['approved_by'] ?></strong></div>
              </td>
              <td class="text-end">
                <?php if ($canVerify): ?>
                  <form method="post" action="/recovery-queue/<?= (int) $row['id'] ?>/verify" class="d-inline-block text-start mb-1">
                    <?= CsrfMiddleware::field() ?>
                    <?php if ($username === ''): ?>
                      <input class="form-control form-control-sm mb-1" name="username" dir="ltr"
                             placeholder="<?= e(__('recovery_request.username_placeholder')) ?>" required>
                    <?php endif; ?>
                    <input class="form-control form-control-sm mb-1" name="note" maxlength="500"
                           placeholder="<?= e(__('recovery_request.note_placeholder')) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('recovery_request.action_verify')) ?></button>
                  </form>
                <?php elseif ($canApprove): ?>
                  <form method="post" action="/recovery-queue/<?= (int) $row['id'] ?>/approve" class="d-inline-block mb-1">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-sm btn-primary"><?= e(__('recovery_request.action_approve')) ?></button>
                  </form>
                <?php elseif ($isVerifier && (string) $row['status'] === 'verified'): ?>
                  <div class="small text-muted mb-1"><?= e(__('recovery_request.needs_second_officer')) ?></div>
                <?php endif; ?>

                <?php if (in_array((string) $row['status'], ['pending', 'verified'], true)): ?>
                  <form method="post" action="/recovery-queue/<?= (int) $row['id'] ?>/reject" class="d-inline-block text-start">
                    <?= CsrfMiddleware::field() ?>
                    <input class="form-control form-control-sm mb-1" name="reason" maxlength="500" required
                           placeholder="<?= e(__('recovery_request.reject_placeholder')) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('recovery_request.action_reject')) ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="card mt-4">
  <div class="card-body small text-muted">
    <p class="mb-1"><?= e(__('recovery_request.policy_note')) ?></p>
    <p class="mb-0"><?= e(__('recovery_request.independence_note')) ?></p>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
