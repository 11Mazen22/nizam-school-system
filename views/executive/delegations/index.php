<?php
/** @var array $delegations @var array $active @var array $members @var bool $canManage @var array $scopes */
use App\Middleware\CsrfMiddleware;
use App\Services\ExecutiveDelegationService;

$pageTitle = __('executive.delegations.title');
$activeNav = 'executive-delegations';
$pageSubtitle = __('executive.delegations.subtitle');
$statusBadge = static fn (string $status): string => match ($status) {
    'active' => 'success', 'pending' => 'warning', 'revoked' => 'danger', 'expired' => 'secondary', default => 'secondary',
};
$period = static fn (array $row): string => (string) $row['starts_on'] . ' → ' . (string) $row['ends_on'];
require dirname(__DIR__, 2) . '/layout/start.php';
?>

<?php if ($active !== []): ?>
  <section class="card mb-4 n-exec-authority-card" aria-labelledby="active-authority-title">
    <div class="card-header"><?= icon('users') ?><span id="active-authority-title"><?= e(__('executive.delegations.active_authority')) ?></span></div>
    <div class="card-body">
      <p class="small text-muted mb-2"><?= e(__('executive.delegations.authority_note')) ?></p>
      <ul class="list-group list-group-flush">
        <?php foreach ($active as $delegation): ?>
          <li class="list-group-item d-flex flex-wrap gap-2 align-items-center px-0">
            <span class="badge text-bg-success"><?= e(__('executive.delegations.scope.' . $delegation['scope'])) ?></span>
            <span><?= e(__('executive.delegations.acting_for')) ?> <strong><?= e($delegation['delegator_name'] ?? '—') ?></strong></span>
            <span class="small text-muted ms-auto"><?= e(__('executive.delegations.until')) ?> <span dir="ltr"><?= e((string) $delegation['ends_on']) ?></span></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>
<?php endif; ?>

<?php if ($canManage): ?>
<details class="card mb-4" id="new-delegation">
  <summary class="card-header" style="cursor:pointer"><?= icon('plus') ?><span><?= e(__('executive.delegations.create')) ?></span></summary>
  <div class="card-body">
    <p class="small text-muted"><?= e(__('executive.delegations.scope_hint')) ?></p>
    <form method="post" action="/executive/delegations" class="row g-3">
      <?= CsrfMiddleware::field() ?>
      <div class="col-lg-6">
        <label class="form-label" for="delegator"><?= e(__('executive.delegations.delegator')) ?></label>
        <select class="form-select" id="delegator" name="delegator_membership_id" required>
          <option value=""><?= e(__('executive.select')) ?></option>
          <?php foreach ($members as $member): ?><option value="<?= (int) $member['id'] ?>"><?= e($member['person_name']) ?> — <?= e(currentLocale() === 'ar' ? $member['position_name_ar'] : $member['position_name_en']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-lg-6">
        <label class="form-label" for="delegate"><?= e(__('executive.delegations.delegate')) ?></label>
        <select class="form-select" id="delegate" name="delegate_membership_id" required>
          <option value=""><?= e(__('executive.select')) ?></option>
          <?php foreach ($members as $member): ?><option value="<?= (int) $member['id'] ?>"><?= e($member['person_name']) ?> — <?= e(currentLocale() === 'ar' ? $member['position_name_ar'] : $member['position_name_en']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-lg-4">
        <label class="form-label" for="scope"><?= e(__('executive.delegations.scope')) ?></label>
        <select class="form-select" id="scope" name="scope">
          <?php foreach ($scopes as $scope): ?><option value="<?= e($scope) ?>"><?= e(__('executive.delegations.scope.' . $scope)) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-lg-4">
        <label class="form-label" for="starts-on"><?= e(__('executive.delegations.starts_on')) ?></label>
        <input class="form-control" id="starts-on" name="starts_on" type="date" required value="<?= e(date('Y-m-d')) ?>">
      </div>
      <div class="col-lg-4">
        <label class="form-label" for="ends-on"><?= e(__('executive.delegations.ends_on')) ?></label>
        <input class="form-control" id="ends-on" name="ends_on" type="date" required value="<?= e(date('Y-m-d', strtotime('+30 days'))) ?>">
      </div>
      <div class="col-12">
        <label class="form-label" for="reason"><?= e(__('executive.delegations.reason')) ?></label>
        <textarea class="form-control" id="reason" name="reason" rows="2" maxlength="2000" placeholder="<?= e(__('executive.delegations.reason_hint')) ?>"></textarea>
      </div>
      <div class="col-12 d-flex justify-content-end">
        <button class="btn btn-primary" type="submit"><?= icon('check') ?><?= e(__('executive.delegations.create')) ?></button>
      </div>
    </form>
  </div>
</details>
<?php endif; ?>

<?php if ($delegations === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('users', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('executive.delegations.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('executive.delegations.empty_description')) ?></p>
  </div>
<?php else: ?>
  <div class="n-data-panel">
    <div class="table-responsive">
      <table class="table table-hover align-middle n-table-stack mb-0">
        <thead><tr>
          <th><?= e(__('executive.delegations.delegator')) ?></th>
          <th><?= e(__('executive.delegations.delegate')) ?></th>
          <th><?= e(__('executive.delegations.scope')) ?></th>
          <th><?= e(__('executive.delegations.period')) ?></th>
          <th><?= e(__('executive.status')) ?></th>
          <th class="text-end"><?= e(__('common.actions')) ?></th>
        </tr></thead>
        <tbody>
          <?php foreach ($delegations as $delegation): ?>
            <tr>
              <td data-label="<?= e(__('executive.delegations.delegator')) ?>"><strong><?= e($delegation['delegator_name'] ?? '—') ?></strong><div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) ($delegation['delegator_position_ar'] ?? '') : (string) ($delegation['delegator_position_en'] ?? '')) ?></div></td>
              <td data-label="<?= e(__('executive.delegations.delegate')) ?>"><strong><?= e($delegation['delegate_name'] ?? '—') ?></strong><div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) ($delegation['delegate_position_ar'] ?? '') : (string) ($delegation['delegate_position_en'] ?? '')) ?></div></td>
              <td data-label="<?= e(__('executive.delegations.scope')) ?>"><span class="badge text-bg-light"><?= e(__('executive.delegations.scope.' . $delegation['scope'])) ?></span></td>
              <td data-label="<?= e(__('executive.delegations.period')) ?>"><span dir="ltr"><?= e($period($delegation)) ?></span></td>
              <td data-label="<?= e(__('executive.status')) ?>">
                <span class="badge text-bg-<?= e($statusBadge($delegation['status'])) ?>"><?= e(__('executive.delegations.status.' . $delegation['status'])) ?></span>
                <?php if ($delegation['approved_at'] !== null): ?><div class="small text-muted"><?= e(__('executive.delegations.approved_by')) ?> <?= e($delegation['approver_name'] ?? '—') ?></div><?php endif; ?>
              </td>
              <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                <?php if ($canManage && in_array($delegation['status'], ['pending', 'active'], true)): ?>
                  <details class="d-inline-block text-start">
                    <summary class="btn btn-sm btn-outline-danger"><?= e(__('executive.delegations.revoke')) ?></summary>
                    <form method="post" action="/executive/delegations/<?= (int) $delegation['id'] ?>/revoke" class="mt-2 p-2 border rounded" style="min-width: 240px" data-confirm="<?= e(__('executive.delegations.confirm_revoke')) ?>">
                      <?= CsrfMiddleware::field() ?>
                      <label class="form-label small" for="revoke-<?= (int) $delegation['id'] ?>"><?= e(__('executive.delegations.revoke_reason')) ?></label>
                      <input class="form-control form-control-sm mb-2" id="revoke-<?= (int) $delegation['id'] ?>" name="reason" required maxlength="1000">
                      <button class="btn btn-sm btn-danger w-100" type="submit"><?= e(__('executive.delegations.revoke')) ?></button>
                    </form>
                  </details>
                <?php elseif ($delegation['revoked_at'] !== null): ?>
                  <span class="small text-muted" title="<?= e($delegation['revocation_reason'] ?? '') ?>"><?= e(__('executive.delegations.revoked_at')) ?> <span dir="ltr"><?= e((string) $delegation['revoked_at']) ?></span></span>
                <?php else: ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
