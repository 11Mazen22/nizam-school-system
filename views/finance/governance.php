<?php
/**
 * Finance governance: dated periods, approval limits and pending waivers.
 *
 * @var list<array<string,mixed>> $periods
 * @var list<array<string,mixed>> $limits
 * @var list<array<string,mixed>> $users
 * @var list<array<string,mixed>> $pending
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('finance.gov.title');
$activeNav = 'finance';
$pageSubtitle = __('finance.gov.subtitle');
require dirname(__DIR__) . '/layout/start.php';
$periodTone = ['open' => 'success', 'closed' => 'secondary'];
?>

<div class="row g-4">
  <div class="col-12 col-xl-7">
    <section class="card" id="periods">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('lock') ?><?= e(__('finance.gov.periods')) ?></div>
      <div class="card-body">
        <?php if ($periods === []): ?>
          <p class="small text-muted"><?= e(__('finance.gov.no_periods')) ?></p>
        <?php else: ?>
          <div class="table-responsive mb-3">
            <table class="table align-middle mb-0">
              <thead>
                <tr>
                  <th><?= e(__('finance.gov.period_label')) ?></th>
                  <th><?= e(__('finance.gov.dates')) ?></th>
                  <th><?= e(__('common.status')) ?></th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($periods as $period): ?>
                  <tr>
                    <td><?= e((string) $period['label']) ?></td>
                    <td dir="ltr" class="small"><?= e((string) $period['starts_on']) ?> → <?= e((string) $period['ends_on']) ?></td>
                    <td><span class="badge text-bg-<?= e($periodTone[$period['status']] ?? 'secondary') ?>"><?= e(__('finance.gov.status.' . $period['status'])) ?></span></td>
                    <td>
                      <?php if ($period['status'] === 'open' && hasPermission('finance.approve')): ?>
                        <form method="post" action="/finance/periods/<?= (int) $period['id'] ?>/close" class="d-flex gap-1">
                          <?= CsrfMiddleware::field() ?>
                          <input class="form-control form-control-sm" name="reason" maxlength="500" required placeholder="<?= e(__('finance.gov.close_reason')) ?>">
                          <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('finance.gov.close')) ?></button>
                        </form>
                      <?php elseif ($period['status'] === 'closed'): ?>
                        <span class="small text-muted"><?= e((string) ($period['closed_by_name'] ?? '')) ?></span>
                        <?php if (!empty($period['close_reason'])): ?>
                          <div class="small text-muted"><?= e((string) $period['close_reason']) ?></div>
                        <?php endif; ?>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <form method="post" action="/finance/periods" class="row g-2 align-items-end">
          <?= CsrfMiddleware::field() ?>
          <div class="col-12 col-md-4">
            <label class="form-label small" for="period_label"><?= e(__('finance.gov.period_label')) ?></label>
            <input class="form-control" id="period_label" name="label" maxlength="120" required>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small" for="period_starts"><?= e(__('finance.gov.starts_on')) ?></label>
            <input class="form-control" type="date" id="period_starts" name="starts_on" dir="ltr" required>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small" for="period_ends"><?= e(__('finance.gov.ends_on')) ?></label>
            <input class="form-control" type="date" id="period_ends" name="ends_on" dir="ltr" required>
          </div>
          <div class="col-12 col-md-2">
            <button type="submit" class="btn btn-primary w-100"><?= e(__('finance.gov.open_period')) ?></button>
          </div>
        </form>
      </div>
    </section>

    <section class="card mt-4" id="waivers">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('percent') ?><?= e(__('finance.gov.pending_waivers')) ?></div>
      <div class="card-body">
        <?php if ($pending === []): ?>
          <p class="small text-muted mb-0"><?= e(__('finance.gov.no_pending')) ?></p>
        <?php else: ?>
          <?php foreach ($pending as $waiver): ?>
            <div class="border rounded p-3 mb-3">
              <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                <strong dir="ltr"><?= e((string) $waiver['invoice_number']) ?> · <?= money($waiver['amount']) ?></strong>
                <span class="small text-muted"><?= e((string) $waiver['student_name']) ?> (<?= e((string) $waiver['student_code']) ?>)</span>
              </div>
              <p class="small mb-2"><?= e((string) $waiver['reason']) ?></p>
              <p class="small text-muted mb-2"><?= e(__('finance.gov.requested_by')) ?>: <?= e((string) ($waiver['requester_name'] ?? '—')) ?></p>
              <div class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                  <form method="post" action="/finance/waivers/<?= (int) $waiver['id'] ?>/approve" class="d-flex gap-1">
                    <?= CsrfMiddleware::field() ?>
                    <input class="form-control form-control-sm" name="note" maxlength="500" placeholder="<?= e(__('finance.gov.note')) ?>">
                    <button type="submit" class="btn btn-sm btn-success"><?= e(__('finance.gov.approve')) ?></button>
                  </form>
                </div>
                <div class="col-12 col-md-5">
                  <form method="post" action="/finance/waivers/<?= (int) $waiver['id'] ?>/reject" class="d-flex gap-1">
                    <?= CsrfMiddleware::field() ?>
                    <input class="form-control form-control-sm" name="note" maxlength="500" required placeholder="<?= e(__('finance.gov.rejection_reason')) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('finance.gov.reject')) ?></button>
                  </form>
                </div>
                <div class="col-12 col-md-2">
                  <a class="btn btn-sm btn-outline-secondary w-100" href="/finance/invoices/<?= (int) $waiver['invoice_id'] ?>"><?= e(__('finance.gov.open_invoice')) ?></a>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-5">
    <section class="card" id="limits">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('award') ?><?= e(__('finance.gov.limits')) ?></div>
      <div class="card-body">
        <p class="small text-muted"><?= e(__('finance.gov.limits_help')) ?></p>
        <?php if ($limits === []): ?>
          <p class="small text-warning"><?= e(__('finance.gov.no_limits')) ?></p>
        <?php else: ?>
          <div class="table-responsive mb-3">
            <table class="table align-middle mb-0">
              <thead>
                <tr>
                  <th><?= e(__('finance.gov.approver')) ?></th>
                  <th><?= e(__('finance.gov.max_amount')) ?></th>
                  <th><?= e(__('finance.gov.set_by')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($limits as $limit): ?>
                  <tr>
                    <td><?= e((string) $limit['user_name']) ?><div class="small text-muted" dir="ltr"><?= e((string) $limit['username']) ?></div></td>
                    <td dir="ltr" class="font-monospace"><?= money($limit['max_amount']) ?></td>
                    <td class="small"><?= e((string) ($limit['set_by_name'] ?? '—')) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <form method="post" action="/finance/limits" class="row g-2 align-items-end">
          <?= CsrfMiddleware::field() ?>
          <div class="col-12">
            <label class="form-label small" for="limit_user"><?= e(__('finance.gov.approver')) ?></label>
            <select class="form-select" id="limit_user" name="user_id" required>
              <?php foreach ($users as $user): ?>
                <option value="<?= (int) $user['id'] ?>"><?= e((string) $user['full_name']) ?> (<?= e((string) $user['username']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-8">
            <label class="form-label small" for="max_amount"><?= e(__('finance.gov.max_amount')) ?></label>
            <input class="form-control" type="number" step="0.01" min="0" id="max_amount" name="max_amount" dir="ltr" required>
          </div>
          <div class="col-4">
            <button type="submit" class="btn btn-primary w-100"><?= e(__('common.save')) ?></button>
          </div>
        </form>
      </div>
    </section>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
