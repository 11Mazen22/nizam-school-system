<?php
/**
 * Visitor log: who is in the building now, and the record of who came before.
 *
 * @var list<array<string,mixed>> $visitors
 * @var array{status:string,q:string} $filters
 * @var list<array<string,mixed>> $users
 * @var array{visitors_on_site:int} $summary
 * @var bool $canManage
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('front_office.visitor_log');
$activeNav = 'front-office';
$pageSubtitle = __('front_office.visitors_subtitle');

ob_start(); ?>
<a href="/front-office" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('inbox') ?><span><?= e(__('front_office.back_to_register')) ?></span>
</a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-12 col-lg-7">
    <form method="get" action="/front-office/visitors" class="n-filter-panel p-3 mb-3">
      <div class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
          <label class="form-label" for="v-q"><?= e(__('front_office.search')) ?></label>
          <input class="form-control" id="v-q" name="q" value="<?= e($filters['q']) ?>">
        </div>
        <div class="col-7 col-md-4">
          <label class="form-label" for="v-status"><?= e(__('common.status')) ?></label>
          <select class="form-select" id="v-status" name="status">
            <option value=""><?= e(__('common.all')) ?></option>
            <?php foreach (['on_site', 'checked_out', 'expected', 'cancelled'] as $status): ?>
              <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('front_office.visitor_status.' . $status)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-5 col-md-3 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('common.apply')) ?></button>
        </div>
      </div>
    </form>

    <div class="card card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 mb-0"><?= e(__('front_office.visitor_log')) ?></h2>
        <span class="badge text-bg-info"><?= e(__('front_office.on_site_count', ['count' => (int) $summary['visitors_on_site']])) ?></span>
      </div>

      <?php if ($visitors === []): ?>
        <p class="text-muted mb-0"><?= e(__('front_office.no_visitors')) ?></p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th scope="col"><?= e(__('front_office.visitor')) ?></th>
                <th scope="col"><?= e(__('front_office.purpose')) ?></th>
                <th scope="col"><?= e(__('front_office.host')) ?></th>
                <th scope="col"><?= e(__('front_office.in_out')) ?></th>
                <th scope="col" class="text-end" aria-label="<?= e(__('common.actions')) ?>"></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($visitors as $visitor): ?>
                <tr>
                  <td>
                    <strong><?= e((string) $visitor['full_name']) ?></strong>
                    <div class="small text-muted" dir="ltr"><?= e((string) ($visitor['badge_no'] ?? '')) ?></div>
                  </td>
                  <td><?= e((string) $visitor['purpose']) ?></td>
                  <td><?= e((string) ($visitor['host_name'] ?? '—')) ?></td>
                  <td class="small" dir="ltr">
                    <?= e((string) $visitor['checked_in_at']) ?><br>
                    <?= e((string) ($visitor['checked_out_at'] ?? '—')) ?>
                  </td>
                  <td class="text-end">
                    <?php if ($canManage && $visitor['status'] === 'on_site'): ?>
                      <form method="post" action="/front-office/visitors/<?= (int) $visitor['id'] ?>/checkout">
                        <?= CsrfMiddleware::field() ?>
                        <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('front_office.check_out')) ?></button>
                      </form>
                    <?php else: ?>
                      <span class="badge text-bg-secondary"><?= e(__('front_office.visitor_status.' . $visitor['status'])) ?></span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <?php if ($canManage): ?>
      <form method="post" action="/front-office/visitors" class="card card-body">
        <?= CsrfMiddleware::field() ?>
        <h2 class="h6 mb-3"><?= e(__('front_office.check_in')) ?></h2>

        <label class="form-label" for="full_name"><?= e(__('front_office.visitor')) ?> <span class="text-danger">*</span></label>
        <input class="form-control mb-2" id="full_name" name="full_name" maxlength="150" required>

        <label class="form-label" for="purpose"><?= e(__('front_office.purpose')) ?> <span class="text-danger">*</span></label>
        <input class="form-control mb-2" id="purpose" name="purpose" maxlength="200" required>

        <label class="form-label" for="host_user_id"><?= e(__('front_office.host')) ?></label>
        <select class="form-select mb-2" id="host_user_id" name="host_user_id">
          <option value=""><?= e(__('front_office.no_host')) ?></option>
          <?php foreach ($users as $user): ?>
            <option value="<?= (int) $user['id'] ?>"><?= e((string) $user['full_name']) ?></option>
          <?php endforeach; ?>
        </select>

        <div class="row g-2">
          <div class="col-12 col-md-6">
            <label class="form-label" for="phone"><?= e(__('front_office.phone')) ?></label>
            <input class="form-control mb-2" id="phone" name="phone" maxlength="40" dir="ltr">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="id_document"><?= e(__('front_office.id_document')) ?></label>
            <input class="form-control mb-2" id="id_document" name="id_document" maxlength="60" dir="ltr">
          </div>
        </div>

        <label class="form-label" for="organization"><?= e(__('front_office.organization')) ?></label>
        <input class="form-control mb-2" id="organization" name="organization" maxlength="150">

        <label class="form-label" for="expected_out_at"><?= e(__('front_office.expected_out')) ?></label>
        <input class="form-control mb-2" id="expected_out_at" name="expected_out_at" type="datetime-local" dir="ltr">

        <label class="form-label" for="notes"><?= e(__('front_office.notes')) ?></label>
        <textarea class="form-control mb-3" id="notes" name="notes" rows="2" maxlength="500"></textarea>

        <button type="submit" class="btn btn-primary"><?= icon('check-circle') ?><?= e(__('front_office.check_in')) ?></button>
      </form>
    <?php else: ?>
      <div class="card card-body small text-muted"><?= e(__('front_office.read_only')) ?></div>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
