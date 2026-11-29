<?php
/**
 * Billing run: what each fee would charge, and one deliberate press to do it.
 *
 * The preview is the whole point. A school that bills a whole year on one
 * button needs to see the count and the total before it is real -- and needs
 * the second press to be safe, which is why a re-run skips anything already
 * invoiced rather than billing the family twice.
 *
 * @var bool $hasActiveYear
 * @var list<array<string,mixed>> $structures
 * @var array{created:int,skipped:int,students:int,total:string,preview:list<array<string,mixed>>}|null $preview
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('finance.billing_title');
$activeNav = 'finance';
$pageSubtitle = __('finance.billing_subtitle');

ob_start(); ?>
<a href="/finance" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?><span><?= e(__('finance.title')) ?></span>
</a>
<a href="/finance/structures" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('layers') ?><span><?= e(__('finance.fee_structures')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if (!$hasActiveYear || $preview === null): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('classes.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('classes.no_active_year')) ?></p>
  </div>
<?php else: ?>
  <div class="alert alert-info d-flex gap-2 align-items-start" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('finance.billing_note')) ?></div>
  </div>

  <div class="row g-4">
    <div class="col-lg-5">
      <div class="card h-100">
        <div class="card-header fw-semibold"><?= e(__('finance.billing_preview')) ?></div>
        <div class="card-body">
          <ul class="list-unstyled mb-3">
            <li class="d-flex justify-content-between py-1 border-bottom">
              <span><?= e(__('finance.billing_students')) ?></span>
              <strong dir="ltr"><?= (int) $preview['students'] ?></strong>
            </li>
            <li class="d-flex justify-content-between py-1 border-bottom">
              <span><?= e(__('finance.billing_would_create')) ?></span>
              <strong dir="ltr"><?= (int) $preview['created'] ?></strong>
            </li>
            <li class="d-flex justify-content-between py-1 border-bottom">
              <span><?= e(__('finance.billing_already')) ?></span>
              <strong dir="ltr"><?= (int) $preview['skipped'] ?></strong>
            </li>
            <li class="d-flex justify-content-between py-2">
              <span class="fw-semibold"><?= e(__('finance.billing_total')) ?></span>
              <strong class="text-primary fs-5" dir="ltr"><?= e(money($preview['total'])) ?></strong>
            </li>
          </ul>

          <?php if (hasPermission('finance.manage')): ?>
            <form method="post" action="/finance/billing">
              <?= CsrfMiddleware::field() ?>
              <button type="submit" class="btn btn-primary w-100 d-inline-flex align-items-center justify-content-center gap-2"
                      <?= $preview['created'] === 0 ? 'disabled' : '' ?>
                      data-confirm="<?= e(__('finance.billing_confirm', ['count' => (string) $preview['created']])) ?>">
                <?= icon('wallet') ?>
                <span><?= e($preview['created'] === 0 ? __('finance.billing_none') : __('finance.billing_run')) ?></span>
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="col-lg-7">
      <div class="card h-100">
        <div class="card-header fw-semibold"><?= e(__('finance.billing_reach')) ?></div>
        <div class="card-body p-0">
          <?php if ($structures === []): ?>
            <div class="n-empty py-5">
              <p class="text-muted small mb-0"><?= e(__('finance.no_structures_yet')) ?></p>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th><?= e(__('finance.fee_title')) ?></th>
                    <th><?= e(__('finance.scope')) ?></th>
                    <th><?= e(__('finance.amount')) ?></th>
                    <th><?= e(__('finance.billing_reach_col')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($structures as $row): ?>
                    <tr>
                      <td class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $row['name_ar'] : (string) $row['name_en']) ?></td>
                      <td>
                        <span class="badge text-bg-light border"><?= e(__('finance.scope_' . (string) $row['scope'])) ?></span>
                        <?php if ((string) $row['scope'] === 'class'): ?>
                          <div class="small text-muted"><?= e((string) ($row['class_name'] ?? '')) ?></div>
                        <?php elseif ((string) $row['scope'] === 'student'): ?>
                          <div class="small text-muted"><?= e((string) ($row['student_name'] ?? '')) ?></div>
                        <?php endif; ?>
                      </td>
                      <td dir="ltr" class="font-monospace"><?= e(money($row['amount'])) ?></td>
                      <td dir="ltr"><?= (int) $row['reach'] ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <?php if ($preview['preview'] !== []): ?>
    <div class="card mt-4">
      <div class="card-header fw-semibold"><?= e(__('finance.billing_preview_lines')) ?></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0 n-table-stack">
            <thead class="table-light">
              <tr>
                <th><?= e(__('students.full_name')) ?></th>
                <th><?= e(__('finance.fee_title')) ?></th>
                <th><?= e(__('finance.amount')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach (array_slice($preview['preview'], 0, 50) as $line): ?>
                <tr>
                  <td data-label="<?= e(__('students.full_name')) ?>">
                    <span class="small text-muted" dir="ltr"><?= e((string) $line['student_code']) ?></span>
                    <?= e((string) $line['student_name']) ?>
                  </td>
                  <td data-label="<?= e(__('finance.fee_title')) ?>"><?= e((string) $line['title']) ?></td>
                  <td dir="ltr" class="font-monospace" data-label="<?= e(__('finance.amount')) ?>"><?= e(money($line['amount'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if (count($preview['preview']) > 50): ?>
          <div class="card-body small text-muted py-2">
            <?= e(__('finance.billing_preview_more', ['count' => (string) (count($preview['preview']) - 50)])) ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
