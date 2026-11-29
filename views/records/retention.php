<?php
/**
 * Retention policy, legal hold and disposal.
 *
 * @var list<array<string,mixed>> $policies
 * @var list<array<string,mixed>> $holds
 * @var list<array<string,mixed>> $dispositions
 * @var list<string> $domains
 * @var list<string> $units
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('records.retention.title');
$pageSubtitle = __('records.retention.subtitle');
$activeNav = 'records-retention';
require dirname(__DIR__) . '/layout/start.php';

$domainLabel = static fn (string $domain): string => __('records.retention.domain.' . $domain);
$unitLabel = static fn (string $unit): string => __('records.retention.unit.' . $unit);
$statusTone = ['active' => 'success', 'retired' => 'secondary', 'released' => 'secondary', 'pending' => 'warning', 'completed' => 'success', 'rejected' => 'danger'];
?>

<div class="alert alert-light border d-flex gap-2 align-items-start">
  <?= icon('shield') ?>
  <div class="small">
    <strong><?= e(__('records.retention.scope_title')) ?></strong>
    <?= e(__('records.retention.scope_help')) ?>
  </div>
</div>

<div class="row g-4">
  <div class="col-12 col-xl-7">
    <section class="card" id="policies">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('clock') ?><?= e(__('records.retention.policies')) ?></div>
      <div class="card-body">
        <?php if ($policies === []): ?>
          <p class="small text-muted"><?= e(__('records.retention.no_policies')) ?></p>
        <?php else: ?>
          <div class="table-responsive mb-3">
            <table class="table align-middle mb-0">
              <thead>
                <tr>
                  <th><?= e(__('records.retention.records')) ?></th>
                  <th><?= e(__('records.retention.retention')) ?></th>
                  <th><?= e(__('records.retention.basis')) ?></th>
                  <th><?= e(__('common.status')) ?></th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($policies as $policy): ?>
                  <tr>
                    <td>
                      <strong><?= e((string) $policy['label']) ?></strong>
                      <div class="small text-muted"><?= e($domainLabel((string) $policy['domain'])) ?></div>
                    </td>
                    <td class="text-nowrap"><?= e((string) $policy['retention_value'] . ' ' . $unitLabel((string) $policy['retention_unit'])) ?></td>
                    <td class="small"><?= e((string) $policy['basis']) ?></td>
                    <td><span class="badge text-bg-<?= e($statusTone[(string) $policy['status']] ?? 'secondary') ?>"><?= e(__('records.retention.status.' . $policy['status'])) ?></span></td>
                    <td>
                      <?php if ($policy['status'] === 'active'): ?>
                        <form method="post" action="/records/retention/policies/<?= (int) $policy['id'] ?>/dispositions" class="mb-2">
                          <?= CsrfMiddleware::field() ?>
                          <button type="submit" class="btn btn-sm btn-outline-primary w-100"><?= e(__('records.retention.prepare')) ?></button>
                        </form>
                        <form method="post" action="/records/retention/policies/<?= (int) $policy['id'] ?>/retire" class="d-flex gap-1">
                          <?= CsrfMiddleware::field() ?>
                          <input class="form-control form-control-sm" name="reason" maxlength="500" required placeholder="<?= e(__('records.retention.retire_reason')) ?>">
                          <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('records.retention.retire')) ?></button>
                        </form>
                      <?php else: ?>
                        <span class="small text-muted"><?= e((string) ($policy['retire_reason'] ?? '')) ?></span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <form method="post" action="/records/retention/policies" class="row g-2 align-items-end">
          <?= CsrfMiddleware::field() ?>
          <div class="col-12 col-md-6">
            <label class="form-label small" for="policy_domain"><?= e(__('records.retention.records')) ?></label>
            <select class="form-select" id="policy_domain" name="domain" required>
              <?php foreach ($domains as $domain): ?>
                <option value="<?= e($domain) ?>"><?= e($domainLabel($domain)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label small" for="policy_label"><?= e(__('records.retention.policy_label')) ?></label>
            <input class="form-control" id="policy_label" name="label" maxlength="120" required>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small" for="policy_value"><?= e(__('records.retention.retention')) ?></label>
            <input class="form-control" type="number" min="1" max="6000" id="policy_value" name="retention_value" dir="ltr" required>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small" for="policy_unit"><?= e(__('records.retention.unit')) ?></label>
            <select class="form-select" id="policy_unit" name="retention_unit" required>
              <?php foreach ($units as $unit): ?>
                <option value="<?= e($unit) ?>"><?= e($unitLabel($unit)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label small" for="policy_basis"><?= e(__('records.retention.basis')) ?></label>
            <input class="form-control" id="policy_basis" name="basis" maxlength="500" required>
          </div>
          <div class="col-12 col-md-2">
            <button type="submit" class="btn btn-primary w-100"><?= e(__('common.save')) ?></button>
          </div>
          <div class="col-12">
            <p class="small text-muted mb-0"><?= e(__('records.retention.basis_help')) ?></p>
          </div>
        </form>
      </div>
    </section>

    <section class="card mt-4" id="disposals">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('trash') ?><?= e(__('records.retention.disposals')) ?></div>
      <div class="card-body">
        <?php if ($dispositions === []): ?>
          <p class="small text-muted mb-0"><?= e(__('records.retention.no_disposals')) ?></p>
        <?php else: ?>
          <?php foreach ($dispositions as $disposition): ?>
            <div class="border rounded p-3 mb-3">
              <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                <strong><?= e((string) $disposition['policy_label']) ?></strong>
                <span class="badge text-bg-<?= e($statusTone[(string) $disposition['status']] ?? 'secondary') ?>"><?= e(__('records.retention.status.' . $disposition['status'])) ?></span>
              </div>
              <div class="row g-2 small text-muted">
                <div class="col-12 col-md-4"><?= e(__('records.retention.cutoff')) ?>: <span dir="ltr"><?= e((string) $disposition['cutoff_date']) ?></span></div>
                <div class="col-6 col-md-4"><?= e(__('records.retention.eligible')) ?>: <?= (int) $disposition['eligible_count'] ?></div>
                <div class="col-6 col-md-4"><?= e(__('records.retention.disposed')) ?>: <?= $disposition['disposed_count'] === null ? '—' : (int) $disposition['disposed_count'] ?></div>
                <div class="col-12 col-md-6"><?= e(__('records.retention.requested_by')) ?>: <?= e((string) ($disposition['requester_name'] ?? '—')) ?></div>
                <div class="col-12 col-md-6"><?= e(__('records.retention.decided_by')) ?>: <?= e((string) ($disposition['decider_name'] ?? '—')) ?></div>
              </div>
              <?php if (!empty($disposition['decision_note'])): ?>
                <p class="small mb-2 mt-2"><?= e((string) $disposition['decision_note']) ?></p>
              <?php endif; ?>
              <?php if ($disposition['status'] === 'pending' && hasPermission('records.approve')): ?>
                <div class="row g-2 align-items-end mt-1">
                  <div class="col-12 col-md-6">
                    <form method="post" action="/records/dispositions/<?= (int) $disposition['id'] ?>/approve" class="d-flex gap-1">
                      <?= CsrfMiddleware::field() ?>
                      <input class="form-control form-control-sm" name="note" maxlength="500" placeholder="<?= e(__('records.retention.decision_note')) ?>">
                      <button type="submit" class="btn btn-sm btn-success text-nowrap"><?= e(__('records.retention.approve')) ?></button>
                    </form>
                  </div>
                  <div class="col-12 col-md-6">
                    <form method="post" action="/records/dispositions/<?= (int) $disposition['id'] ?>/reject" class="d-flex gap-1">
                      <?= CsrfMiddleware::field() ?>
                      <input class="form-control form-control-sm" name="note" maxlength="500" required placeholder="<?= e(__('records.retention.rejection_reason')) ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap"><?= e(__('records.retention.reject')) ?></button>
                    </form>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-5">
    <section class="card" id="holds">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('lock') ?><?= e(__('records.retention.holds')) ?></div>
      <div class="card-body">
        <?php if ($holds === []): ?>
          <p class="small text-muted"><?= e(__('records.retention.no_holds')) ?></p>
        <?php else: ?>
          <?php foreach ($holds as $hold): ?>
            <div class="border rounded p-3 mb-3">
              <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                <strong><?= $hold['domain'] === null ? e(__('records.retention.all_records')) : e($domainLabel((string) $hold['domain'])) ?></strong>
                <span class="badge text-bg-<?= e($statusTone[(string) $hold['status']] ?? 'secondary') ?>"><?= e(__('records.retention.status.' . $hold['status'])) ?></span>
              </div>
              <p class="small mb-1"><?= e((string) $hold['reason']) ?></p>
              <?php if (!empty($hold['authority_reference'])): ?>
                <p class="small text-muted mb-1"><?= e(__('records.retention.authority')) ?>: <?= e((string) $hold['authority_reference']) ?></p>
              <?php endif; ?>
              <p class="small text-muted mb-2"><?= e(__('records.retention.placed_by')) ?>: <?= e((string) ($hold['placed_by_name'] ?? '—')) ?></p>
              <?php if ($hold['status'] === 'active'): ?>
                <form method="post" action="/records/retention/holds/<?= (int) $hold['id'] ?>/release" class="d-flex gap-1">
                  <?= CsrfMiddleware::field() ?>
                  <input class="form-control form-control-sm" name="reason" maxlength="500" required placeholder="<?= e(__('records.retention.release_reason')) ?>">
                  <button type="submit" class="btn btn-sm btn-outline-secondary text-nowrap"><?= e(__('records.retention.release')) ?></button>
                </form>
              <?php else: ?>
                <p class="small text-muted mb-0"><?= e((string) ($hold['release_reason'] ?? '')) ?></p>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>

        <form method="post" action="/records/retention/holds" class="row g-2 align-items-end">
          <?= CsrfMiddleware::field() ?>
          <div class="col-12">
            <label class="form-label small" for="hold_domain"><?= e(__('records.retention.records')) ?></label>
            <select class="form-select" id="hold_domain" name="domain">
              <option value=""><?= e(__('records.retention.all_records')) ?></option>
              <?php foreach ($domains as $domain): ?>
                <option value="<?= e($domain) ?>"><?= e($domainLabel($domain)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small" for="hold_reason"><?= e(__('records.retention.hold_reason')) ?></label>
            <input class="form-control" id="hold_reason" name="reason" maxlength="500" required>
          </div>
          <div class="col-12">
            <label class="form-label small" for="hold_authority"><?= e(__('records.retention.authority')) ?></label>
            <input class="form-control" id="hold_authority" name="authority_reference" maxlength="200">
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-outline-danger w-100"><?= e(__('records.retention.place_hold')) ?></button>
          </div>
        </form>
      </div>
    </section>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
